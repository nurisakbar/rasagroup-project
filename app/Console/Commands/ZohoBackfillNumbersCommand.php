<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\ZohoService;
use Illuminate\Console\Command;

class ZohoBackfillNumbersCommand extends Command
{
    protected $signature = 'zoho:backfill-numbers {--limit=200 : Maksimal order diproses}';

    protected $description = 'Isi nomor dokumen Zoho (SO, invoice, payment, package, shipment) untuk order yang baru punya ID';

    /** kolom ID => [kolom nomor, jalur API, kunci objek, kunci nomor] */
    private const MAP = [
        'zoho_salesorder_id' => ['zoho_salesorder_number', 'books/v3/salesorders', 'salesorder', 'salesorder_number'],
        'zoho_invoice_id' => ['zoho_invoice_number', 'books/v3/invoices', 'invoice', 'invoice_number'],
        'zoho_payment_id' => ['zoho_payment_number', 'books/v3/customerpayments', 'payment', 'payment_number'],
        'zoho_package_id' => ['zoho_package_number', 'inventory/v1/packages', 'package', 'package_number'],
        'zoho_shipment_id' => ['zoho_shipment_number', 'inventory/v1/shipmentorders', 'shipmentorder', 'shipment_number'],
    ];

    public function handle(ZohoService $zoho): int
    {
        $orders = Order::query()
            ->where(function ($q) {
                foreach (self::MAP as $idCol => [$numCol]) {
                    $q->orWhere(fn ($w) => $w->whereNotNull($idCol)->whereNull($numCol));
                }
            })
            ->limit((int) $this->option('limit'))
            ->get();

        $filled = 0;
        foreach ($orders as $order) {
            $update = [];
            foreach (self::MAP as $idCol => [$numCol, $path, $objKey, $numKey]) {
                if (! $order->{$idCol} || $order->{$numCol}) {
                    continue;
                }
                $number = $zoho->fetchDocumentNumber($path, (string) $order->{$idCol}, $objKey, $numKey);
                if ($number) {
                    $update[$numCol] = $number;
                }
            }
            if ($update) {
                $order->update($update);
                $filled++;
                $this->line("{$order->order_number}: ".json_encode($update));
            }
        }

        $this->info("Selesai. {$filled} dari {$orders->count()} order diperbarui.");

        return self::SUCCESS;
    }
}
