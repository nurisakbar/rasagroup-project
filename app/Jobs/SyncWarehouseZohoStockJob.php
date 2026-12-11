<?php

namespace App\Jobs;

use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\ZohoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Tarik stok (fisik) dan batch Zoho satu hub di background; progres dibaca halaman lewat cache.
 */
class SyncWarehouseZohoStockJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 1500;

    public function __construct(public string $warehouseId)
    {
    }

    public static function progressKey(string $warehouseId): string
    {
        return 'zoho_stock_sync:'.$warehouseId;
    }

    /** @return array{status: string, percent: int, message: string, updated_at: int} */
    public static function progress(string $warehouseId): array
    {
        $p = Cache::get(self::progressKey($warehouseId))
            ?? ['status' => 'idle', 'percent' => 0, 'message' => '', 'updated_at' => 0];

        // Tanpa kabar > 10 menit: proses dianggap macet (worker mati), agar layar tidak menunggu selamanya.
        if (in_array($p['status'], ['queued', 'running'], true) && (time() - $p['updated_at']) >= 600) {
            $p['status'] = 'failed';
            $p['message'] = 'Proses penarikan stok Zoho tidak merespons. Silakan coba lagi.';
        }

        return $p;
    }

    public static function setProgress(string $warehouseId, string $status, int $percent, string $message): void
    {
        Cache::put(self::progressKey($warehouseId), [
            'status' => $status,
            'percent' => max(0, min(100, $percent)),
            'message' => $message,
            'updated_at' => time(),
        ], now()->addHours(6));
    }

    /** Sedang berjalan (dan belum basi: tanpa kabar > 10 menit dianggap macet). */
    public static function isRunning(string $warehouseId): bool
    {
        $p = self::progress($warehouseId);

        return in_array($p['status'], ['queued', 'running'], true) && (time() - $p['updated_at']) < 600;
    }

    public function handle(ZohoService $zoho): void
    {
        $id = $this->warehouseId;
        $warehouse = Warehouse::find($id);
        if (! $warehouse || ! $warehouse->zoho_inventory_location_id) {
            self::setProgress($id, 'failed', 0, 'Lokasi Zoho Inventory pada hub ini belum dipilih.');

            return;
        }

        try {
            self::setProgress($id, 'running', 1, 'Menyiapkan daftar produk hub');
            $stocks = WarehouseStock::with('product:id,code')->where('warehouse_id', $id)->get();

            $batches = [];
            $zohoStock = $zoho->getLocationStockBySku(
                (string) $warehouse->zoho_inventory_location_id,
                $stocks->pluck('product.code')->filter()->all(),
                $batches,
                fn (int $pct, string $msg) => self::setProgress($id, 'running', $pct, $msg)
            );

            self::setProgress($id, 'running', 96, 'Menyimpan stok dan batch');
            $reserved = WarehouseStock::reservedNotInZoho($id);
            $now = now();
            $matched = 0;
            foreach ($stocks as $stock) {
                $sku = strtoupper(trim((string) $stock->product?->code));
                $qty = $zohoStock[$sku] ?? null;
                $matched += $qty === null ? 0 : 1;
                $qty = $qty === null ? null : $qty - ($reserved[$stock->product_id] ?? 0);
                // toBase(): updated_at tidak berubah, urutan daftar stok tetap.
                WarehouseStock::whereKey($stock->id)->toBase()->update([
                    'zoho_stock' => $qty,
                    'zoho_synced_at' => $now,
                    'zoho_batches' => isset($batches[$sku]) ? json_encode($batches[$sku]) : null,
                ]);
            }

            self::setProgress($id, 'done', 100, "Selesai: {$matched} produk cocok, ".($stocks->count() - $matched).' tidak ditemukan di Zoho.');
        } catch (\Throwable $e) {
            Log::error('Warehouse Zoho stock sync failed', ['warehouse_id' => $id, 'error' => $e->getMessage()]);
            self::setProgress($id, 'failed', 0, 'Gagal menarik stok dari Zoho Inventory.');
        }
    }

    public function failed(\Throwable $e): void
    {
        // Antrean database melepas job yang sedang berjalan > retry_after (90 dtk) sehingga worker lain
        // mencobanya lagi dan gagal "attempted too many times", padahal proses pertama masih jalan.
        // Jangan menandai gagal selama proses aslinya masih melapor progres.
        $p = self::progress($this->warehouseId);
        if ($p['status'] === 'running' && (time() - $p['updated_at']) < 120) {
            Log::warning('Zoho stock sync: percobaan ulang antrean diabaikan, proses asli masih berjalan', ['warehouse_id' => $this->warehouseId]);

            return;
        }

        Log::error('Warehouse Zoho stock sync job failed', ['warehouse_id' => $this->warehouseId, 'error' => $e->getMessage()]);
        self::setProgress($this->warehouseId, 'failed', 0, 'Proses penarikan stok Zoho berhenti: '.$e->getMessage());
    }
}
