<?php

namespace Tests\Unit;

use App\Models\Warehouse;
use App\Services\FaspayConfig;
use Tests\TestCase;

class FaspayCompanyByStockSourceTest extends TestCase
{
    public function test_company_follows_warehouse_stock_source(): void
    {
        $this->assertSame('rdi', FaspayConfig::companyForWarehouse(new Warehouse(['stock_source' => 'zoho'])));
        $this->assertSame('mcr', FaspayConfig::companyForWarehouse(new Warehouse(['stock_source' => 'qad'])));
        $this->assertSame('mcr', FaspayConfig::companyForWarehouse(new Warehouse()));
        $this->assertSame('mcr', FaspayConfig::companyForWarehouse(null));
    }

    public function test_company_ignores_default_company_setting(): void
    {
        config(['services.faspay.default' => 'rdi']);

        $this->assertSame('mcr', FaspayConfig::companyForWarehouse(new Warehouse(['stock_source' => 'qad'])));
    }

    public function test_va_without_prefix_is_not_available(): void
    {
        config(['services.faspay.companies.rdi.va_prefixes' => ['faspay_bca_va' => '', 'faspay_bsi_va' => '12601021']]);

        $this->assertSame(
            ['faspay_bca_va' => false, 'faspay_bsi_va' => true, 'faspay_qris' => true],
            FaspayConfig::filterChannels(['faspay_bca_va' => true, 'faspay_bsi_va' => true, 'faspay_qris' => true], 'rdi')
        );
    }

    public function test_default_prefixes_match_faspay_production_list(): void
    {
        $this->assertSame('735161', FaspayConfig::getVaPrefix('faspay_permata_va', 'rdi'));
        $this->assertSame('88558010', FaspayConfig::getVaPrefix('faspay_mandiri_va', 'rdi'));
        $this->assertSame('222550', FaspayConfig::getVaPrefix('faspay_cimb_va', 'rdi'));
        $this->assertSame('735136', FaspayConfig::getVaPrefix('faspay_permata_va', 'mcr'));
        $this->assertSame('88558038', FaspayConfig::getVaPrefix('faspay_mandiri_va', 'mcr'));
        $this->assertFalse(FaspayConfig::isChannelAvailable('faspay_bri_va', 'mcr'));
        $this->assertFalse(FaspayConfig::isChannelAvailable('faspay_bni_va', 'rdi'));
    }
}
