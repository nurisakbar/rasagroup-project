<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Models\Warehouse;
use App\Services\ZohoService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ZohoBatchesForProductsTest extends TestCase
{
    #[Test]
    public function sumber_batch_mengikuti_stock_source_hub(): void
    {
        $this->assertSame('zoho', (new Warehouse(['stock_source' => 'zoho']))->batchSource());
        $this->assertSame('wms', (new Warehouse(['stock_source' => 'qad']))->batchSource());
        $this->assertSame('wms', (new Warehouse())->batchSource());
    }

    #[Test]
    public function batch_zoho_dipetakan_ke_bentuk_batch_wms_dan_difilter_masa_berlaku(): void
    {
        config(['services.zoho.org_id' => 'org1', 'services.zoho.enabled' => true]);
        Cache::put('zoho_access_token', 'tok', 60);
        $soon = now()->addDays(10)->toDateString();
        $far = now()->addMonths(12)->toDateString();
        Http::fake(['*/items/batches*' => Http::response(['batches' => [
            ['batch_number' => 'DEKAT', 'expiry_date' => $soon, 'associated_locations' => [['location_id' => 'L1', 'balance_quantity' => 4]]],
            ['batch_id' => 'B-JAUH', 'batch_number' => 'JAUH', 'expiry_date' => $far, 'associated_locations' => [['location_id' => 'L1', 'balance_quantity' => 6]]],
        ]])]);

        $p = new Product(['code' => 'abc-1', 'zoho_item_id' => 'Z1']);

        $out = (new ZohoService())->batchesForProducts('L1', [$p], 6);

        $this->assertSame([['lot_serial' => 'JAUH', 'qty' => 6.0, 'expired' => $far, 'batch_id' => 'B-JAUH']], $out['ABC-1']);
    }
}
