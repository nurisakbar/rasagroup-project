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
    public function batch_ditulis_ke_invoice_lewat_update_tanpa_mengubah_field_baris(): void
    {
        config(['services.zoho.org_id' => 'org1', 'services.zoho.enabled' => true]);
        Cache::put('zoho_access_token', 'tok', 60);
        Http::fake(function ($request) {
            if ($request->method() === 'GET') {
                return Http::response(['invoice' => ['customer_id' => 'C1', 'line_items' => [
                    ['line_item_id' => 'IL1', 'item_id' => 'I1', 'quantity' => 3, 'rate' => 100, 'discount' => 0, 'tax_id' => 'T1', 'location_id' => 'LOC'],
                ]]]);
            }

            return Http::response(['code' => 0, 'message' => 'ok']);
        });

        $order = new \App\Models\Order(['order_number' => 'W1']);
        $order->setRelation('items', collect([$this->item([['lot_serial' => 'X', 'qty' => 3, 'zoho_batch_id' => 'ZB1']])]));
        $m = new \ReflectionMethod(ZohoService::class, 'attachBatchesToInvoice');
        $m->setAccessible(true);
        $m->invoke(new ZohoService(), $order, 'INV1', $this->so(), 'LOC');

        Http::assertSent(function ($request) {
            if ($request->method() !== 'PUT') {
                return false;
            }
            $line = $request['line_items'][0] ?? [];

            return str_contains($request->url(), '/inventory/v1/invoices/INV1')
                && ($line['line_item_id'] ?? null) === 'IL1'
                && ($line['rate'] ?? null) === 100
                && ($line['tax_id'] ?? null) === 'T1'
                && ($line['batches'][0]['batch_id'] ?? null) === 'ZB1';
        });
    }
}
