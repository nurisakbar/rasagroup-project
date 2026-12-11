<?php

namespace Tests\Unit;

use App\Services\ZohoService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ZohoItemBatchesTest extends TestCase
{
    #[Test]
    public function batch_diambil_per_lokasi_dan_batch_kosong_dibuang(): void
    {
        config(['services.zoho.org_id' => 'org1', 'services.zoho.enabled' => true]);
        Cache::put('zoho_access_token', 'tok', 60);
        Http::fake(['*/items/batches*' => Http::response(['batches' => [
            ['batch_id' => 'B-A1', 'batch_in_id' => 'IN-A1', 'batch_number' => 'A1', 'expiry_date' => '2026-12-31', 'associated_locations' => [
                ['location_id' => 'L1', 'balance_quantity' => 3], ['location_id' => 'L2', 'balance_quantity' => 9]]],
            ['batch_number' => 'B2', 'expiry_date' => '', 'associated_locations' => [['location_id' => 'L2', 'balance_quantity' => 5]]],
            ['batch_number' => 'C3', 'expiry_date' => '2027-01-01', 'associated_locations' => [['location_id' => 'L1', 'balance_quantity' => 0]]],
        ]])]);

        $out = (new ZohoService())->getItemBatchesAtLocation('item1', 'L1');

        $this->assertSame([['batch_id' => 'B-A1', 'batch_in_id' => 'IN-A1', 'batch_number' => 'A1', 'expiry_date' => '2026-12-31', 'qty' => 3.0]], $out);
    }

    #[Test]
    public function gagal_api_mengembalikan_kosong(): void
    {
        config(['services.zoho.org_id' => 'org1', 'services.zoho.enabled' => true]);
        Cache::put('zoho_access_token', 'tok', 60);
        Http::fake(['*' => Http::response([], 500)]);

        $this->assertSame([], (new ZohoService())->getItemBatchesAtLocation('item1', 'L1'));
    }
}
