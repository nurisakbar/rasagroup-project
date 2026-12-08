<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\WarehouseStock;
use App\Services\ZohoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Setelah order masuk Zoho: tarik ulang stok Zoho, hanya untuk produk di order tsb,
 * pada Lokasi Zoho Inventory gudang pengirim.
 */
class SyncOrderZohoStockJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $backoff = [30, 120, 300];

    public function __construct(public string $orderId)
    {
    }

    public function handle(ZohoService $zoho): void
    {
        $order = Order::with(['items.product', 'sourceWarehouse'])->find($this->orderId);
        $locationId = (string) ($order?->sourceWarehouse?->zoho_inventory_location_id ?? '');

        if (! ZohoService::isConfigured() || $locationId === '') {
            return;
        }

        // zoho_item_id sudah terisi saat Sales Order dibuat.
        $products = $order->items->pluck('product')->filter(fn ($p) => filled($p?->zoho_item_id))->unique('id');
        if ($products->isEmpty()) {
            return;
        }

        $stock = $zoho->getLocationStockByItemId($locationId, $products->pluck('zoho_item_id')->all());

        $reserved = WarehouseStock::reservedNotInZoho((string) $order->source_warehouse_id);

        foreach ($products as $product) {
            if (! array_key_exists($product->zoho_item_id, $stock)) {
                continue;
            }

            $qty = $stock[$product->zoho_item_id] - ($reserved[$product->id] ?? 0);

            // toBase(): updated_at tidak berubah, urutan daftar stok tetap.
            WarehouseStock::where('warehouse_id', $order->source_warehouse_id)
                ->where('product_id', $product->id)
                ->toBase()
                ->update(['zoho_stock' => $qty, 'zoho_synced_at' => now()]);

            Log::info("Zoho: stok {$product->code} diperbarui menjadi {$qty} (order {$order->order_number}).");
        }
    }
}
