<?php

namespace Tests\Unit;

use App\Services\ZohoService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ZohoPhysicalStockTest extends TestCase
{
    #[Test]
    public function memakai_stok_fisik_bukan_stok_akuntansi(): void
    {
        $loc = ['location_available_for_sale_stock' => 0, 'location_actual_available_for_sale_stock' => 40];
        $this->assertSame(40.0, ZohoService::physicalAvailableStock($loc));
    }

    #[Test]
    public function jatuh_ke_stok_akuntansi_bila_field_fisik_tidak_ada(): void
    {
        $this->assertSame(7.0, ZohoService::physicalAvailableStock(['location_available_for_sale_stock' => 7]));
        $this->assertSame(0.0, ZohoService::physicalAvailableStock([]));
    }
}
