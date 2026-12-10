<?php

namespace Tests\Unit;

use App\Models\OrderItem;
use App\Services\ZohoService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ZohoPackageBatchLinesTest extends TestCase
{
    private function item(array $allocated): OrderItem
    {
        return new OrderItem(['allocated_batches' => $allocated]);
    }

    private function so(): array
    {
        return [['line_item_id' => 'L1', 'item_id' => 'I1', 'quantity' => 3]];
    }

    #[Test]
    public function memakai_zoho_batch_id_yang_tersimpan(): void
    {
        $item = $this->item([['lot_serial' => 'X', 'qty' => 2, 'zoho_batch_id' => 'ZB1'], ['lot_serial' => 'Y', 'qty' => 1, 'zoho_batch_id' => 'ZB2']]);

        $lines = (new ZohoService())->buildPackageLines([$item], $this->so(), 'LOC');

        $this->assertSame([[
            'so_line_item_id' => 'L1',
            'quantity' => 3.0,
            'batches' => [['batch_id' => 'ZB1', 'out_quantity' => 2.0], ['batch_id' => 'ZB2', 'out_quantity' => 1.0]],
        ]], $lines);
    }

    #[Test]
    public function mencari_batch_id_lewat_nomor_batch_bila_belum_tersimpan(): void
    {
        config(['services.zoho.org_id' => 'org1', 'services.zoho.enabled' => true]);
        Cache::put('zoho_access_token', 'tok', 60);
        Http::fake(['*/items/batches*' => Http::response(['batches' => [
            ['batch_id' => 'ZB9', 'batch_number' => 'A08DVL 151026', 'expiry_date' => '2027-10-15', 'associated_locations' => [['location_id' => 'LOC', 'balance_quantity' => 5]]],
        ]])]);

        $lines = (new ZohoService())->buildPackageLines(
            [$this->item([['lot_serial' => 'A08DVL 151026', 'qty' => 3]])],
            $this->so(),
            'LOC'
        );

        $this->assertSame('ZB9', $lines[0]['batches'][0]['batch_id']);
    }

    #[Test]
    public function null_bila_batch_tidak_lengkap_atau_jumlah_tidak_sama(): void
    {
        $svc = new ZohoService();

        $this->assertNull($svc->buildPackageLines([$this->item([])], $this->so(), 'LOC'));
        $this->assertNull($svc->buildPackageLines([$this->item([['lot_serial' => 'X', 'qty' => 2, 'zoho_batch_id' => 'ZB1']])], $this->so(), 'LOC'));
    }

    #[Test]
    public function permintaan_package_membawa_salesorder_id_dan_organization_id(): void
    {
        config(['services.zoho.org_id' => 'org1', 'services.zoho.enabled' => true]);
        Cache::put('zoho_access_token', 'tok', 60);
        Http::fake(['*/packages*' => Http::response(['code' => 1002, 'message' => 'x'], 400)]);

        $order = new \App\Models\Order(['order_number' => 'W1']);
        $order->setRelation('items', collect([$this->item([['lot_serial' => 'X', 'qty' => 3, 'zoho_batch_id' => 'ZB1']])]));

        $m = new \ReflectionMethod(ZohoService::class, 'createPackageWithBatches');
        $m->setAccessible(true);
        $m->invoke(new ZohoService(), $order, 'SO123', $this->so(), 'LOC');

        Http::assertSent(function ($request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);

            return str_contains($request->url(), '/inventory/v1/packages')
                && ($q['salesorder_id'] ?? null) === 'SO123'
                && ($q['organization_id'] ?? null) === 'org1';
        });
    }

    #[Test]
    public function baris_untuk_invoice_memuat_batch_in_id_dari_nomor_batch(): void
    {
        config(['services.zoho.org_id' => 'org1', 'services.zoho.enabled' => true]);
        Cache::put('zoho_access_token', 'tok', 60);
        Http::fake(['*/items/batches*' => Http::response(['batches' => [
            ['batch_id' => 'ZB9', 'batch_in_id' => 'IN9', 'batch_number' => 'A08', 'expiry_date' => '2027-10-15', 'associated_locations' => [['location_id' => 'LOC', 'balance_quantity' => 5]]],
        ]])]);

        $lines = (new ZohoService())->buildPackageLines(
            [$this->item([['lot_serial' => 'A08', 'qty' => 3, 'zoho_batch_id' => 'ZB9']])],
            $this->so(),
            'LOC',
            true
        );

        $this->assertSame([['batch_id' => 'ZB9', 'out_quantity' => 3.0, 'batch_in_id' => 'IN9']], $lines[0]['batches']);
        $this->assertNull((new ZohoService())->buildPackageLines(
            [$this->item([['lot_serial' => 'TIDAK-ADA', 'qty' => 3, 'zoho_batch_id' => 'ZB9']])],
            $this->so(),
            'LOC',
            true
        ));
    }

    #[Test]
    public function permintaan_shipment_membawa_package_ids_dan_salesorder_id(): void
    {
        config(['services.zoho.org_id' => 'org1', 'services.zoho.enabled' => true]);
        Cache::put('zoho_access_token', 'tok', 60);
        Http::fake(['*/shipmentorders*' => Http::response(['shipmentorder' => ['shipment_id' => 'SH1']])]);

        $order = new \App\Models\Order(['order_number' => 'W1']);

        $m = new \ReflectionMethod(ZohoService::class, 'createShipmentForPackage');
        $m->setAccessible(true);
        $m->invoke(new ZohoService(), $order, 'SO123', 'PKG9');

        Http::assertSent(function ($request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);

            return str_contains($request->url(), '/inventory/v1/shipmentorders')
                && ($q['salesorder_id'] ?? null) === 'SO123'
                && ($q['package_ids'] ?? null) === 'PKG9'
                && ($q['organization_id'] ?? null) === 'org1';
        });
    }

    #[Test]
    public function nomor_dokumen_diambil_dari_zoho(): void
    {
        config(['services.zoho.org_id' => 'org1', 'services.zoho.enabled' => true]);
        Cache::put('zoho_access_token', 'tok', 60);
        Http::fake([
            '*/salesorders/OK*' => Http::response(['salesorder' => ['salesorder_number' => 'SO/2026/12/00678']]),
            '*/salesorders/HILANG*' => Http::response(['code' => 1002], 404),
        ]);

        $z = new ZohoService();
        $this->assertSame('SO/2026/12/00678', $z->fetchDocumentNumber('books/v3/salesorders', 'OK', 'salesorder', 'salesorder_number'));
        $this->assertNull($z->fetchDocumentNumber('books/v3/salesorders', 'HILANG', 'salesorder', 'salesorder_number'));
    }

    #[Test]
    public function salesperson_diambil_dari_mapping_data_sales(): void
    {
        $order = new \App\Models\Order(['order_number' => 'W1']);
        $order->setRelation('sales', new \App\Models\User(['name' => 'Tumiran', 'zoho_salesperson_id' => 'SP1']));
        $this->assertSame('SP1', (new ZohoService())->resolveSalespersonId($order));

        $belum = new \App\Models\Order(['order_number' => 'W2']);
        $belum->setRelation('sales', new \App\Models\User(['name' => 'Tanpa Mapping']));
        $this->assertNull((new ZohoService())->resolveSalespersonId($belum));

        $tanpa = new \App\Models\Order(['order_number' => 'W3']);
        $tanpa->setRelation('sales', null);
        $this->assertNull((new ZohoService())->resolveSalespersonId($tanpa));
    }

    #[Test]
    public function daftar_salesperson_zoho_dipetakan_dan_diurutkan(): void
    {
        config(['services.zoho.org_id' => 'org1', 'services.zoho.enabled' => true]);
        Cache::put('zoho_access_token', 'tok', 60);
        Cache::forget('zoho_salespersons');
        Http::fake(['*/salespersons*' => Http::response(['data' => [
            ['salesperson_id' => '2', 'salesperson_name' => 'Zed'],
            ['salesperson_id' => '1', 'salesperson_name' => 'andi '],
        ]])]);

        $this->assertSame([['id' => '1', 'name' => 'andi'], ['id' => '2', 'name' => 'Zed']], (new ZohoService())->listSalespersons(true));
    }
}
