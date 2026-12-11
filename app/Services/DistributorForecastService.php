<?php

namespace App\Services;

use App\Models\DistributorForecast;
use App\Models\DistributorForecastLine;
use App\Models\DistributorForecastRevision;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Forecast kebutuhan langsung distributor per produk × bulan.
 *
 * - Diinput langsung oleh distributor untuk kebutuhannya sendiri per bulan (bukan per subdist).
 * - Satuan kecil (botol/pcs).
 * - Bulan berjalan dan sebelumnya dikunci: nilai yang dikirim untuk bulan terkunci diabaikan.
 * - Setiap perubahan angka dicatat di distributor_forecast_revisions.
 */
class DistributorForecastService
{
    public function forecastFor(User $distributor, int $year): DistributorForecast
    {
        return DistributorForecast::firstOrCreate(['distributor_id' => $distributor->id, 'year' => $year]);
    }

    /** Kode pelanggan untuk kolom Bill-To: kode customer QAD distributor, atau email bila belum ada. */
    public static function billTo(User $distributor): string
    {
        return $distributor->qad_customer_code ?: (string) $distributor->email;
    }

    /** Nama sales Rasa yang menangani distributor (kolom NewSalesName). */
    public static function salesName(User $distributor): string
    {
        if (! $distributor->sales_code) {
            return '';
        }

        return (string) (User::where('role', User::ROLE_SALES)->where('sales_code', $distributor->sales_code)->value('name') ?? $distributor->sales_code);
    }

    /**
     * Simpan jumlah per bulan untuk satu produk pada forecast distributor. Bulan terkunci tidak diubah.
     *
     * @param  array<int, int|null>  $quantities  bulan (1-12) => jumlah; bulan yang tidak dikirim tidak diubah
     * @return array{line: DistributorForecastLine, changed: int, ignored_locked: list<int>}
     */
    public function saveLine(DistributorForecast $forecast, Product $product, array $quantities, ?string $actorId, string $source): array
    {
        $result = DB::transaction(function () use ($forecast, $product, $quantities, $actorId, $source) {
            $line = DistributorForecastLine::firstOrNew([
                'forecast_id' => $forecast->id,
                'product_id' => $product->id,
            ]);

            $changed = 0;
            $ignored = [];
            $revisions = [];
            foreach ($quantities as $month => $qty) {
                $month = (int) $month;
                if ($month < 1 || $month > 12 || $qty === null) {
                    continue;
                }
                $qty = max(0, (int) $qty);
                $old = (int) ($line->{'qty_' . $month} ?? 0);
                if ($qty === $old) {
                    continue;
                }
                if ($forecast->monthLocked($month)) {
                    $ignored[] = $month;
                    continue;
                }

                $line->{'qty_' . $month} = $qty;
                $changed++;
                $revisions[] = [
                    'forecast_id' => $forecast->id,
                    'outlet_id' => null,
                    'product_id' => $product->id,
                    'month' => $month,
                    'old_qty' => $old,
                    'new_qty' => $qty,
                    'changed_by' => $actorId,
                    'source' => $source,
                    'created_at' => now(),
                ];
            }

            if (! $line->exists || $changed > 0) {
                $line->save();
            }
            if ($revisions) {
                DistributorForecastRevision::insert($revisions);
            }

            return ['line' => $line, 'changed' => $changed, 'ignored_locked' => $ignored];
        });
        if ($result['changed'] > 0 || $result['line']->wasRecentlyCreated) {
            \App\Jobs\SendForecastToWmsJob::dispatch((string) $forecast->id)->delay(now()->addSeconds(20));
        }

        return $result;
    }

    /** Baris boleh dihapus bila bulan terkunci tidak berisi angka (riwayat yang sudah berjalan tetap tersimpan). */
    public function canDelete(DistributorForecastLine $line): bool
    {
        foreach (range(1, 12) as $month) {
            if ($line->forecast->monthLocked($month) && $line->qty($month) > 0) {
                return false;
            }
        }

        return true;
    }

    public function deleteLine(DistributorForecastLine $line, ?string $actorId): void
    {
        DB::transaction(function () use ($line, $actorId) {
            $revisions = [];
            foreach (range(1, 12) as $month) {
                if ($line->qty($month) > 0) {
                    $revisions[] = [
                        'forecast_id' => $line->forecast_id,
                        'outlet_id' => null,
                        'product_id' => $line->product_id,
                        'month' => $month,
                        'old_qty' => $line->qty($month),
                        'new_qty' => 0,
                        'changed_by' => $actorId,
                        'source' => 'web',
                        'created_at' => now(),
                    ];
                }
            }
            if ($revisions) {
                DistributorForecastRevision::insert($revisions);
            }
            $line->delete();
        });

        \App\Jobs\SendForecastToWmsJob::dispatch((string) $line->forecast_id)->delay(now()->addSeconds(20));
    }

    /**
     * Baris template Excel: semua produk master aktif (kode, nama, merek sudah terisi),
     * jumlah per bulan kosong kecuali yang sudah ada di forecast. Produk non-aktif yang sudah punya
     * baris forecast tetap ikut agar angkanya tidak hilang dari file.
     *
     * @return Collection<int, array<int, mixed>>
     */
    public function templateRows(DistributorForecast $forecast): Collection
    {
        $lines = $forecast->lines()->get()
            ->keyBy(fn (DistributorForecastLine $line) => (string) $line->product_id);

        $products = Product::withoutGlobalScopes()->with('brand:id,name')
            ->whereNotNull('code')
            ->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $lines->keys()))
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'brand_id']);

        return $products->map(function (Product $product) use ($lines) {
            $line = $lines->get((string) $product->id);

            return array_merge(
                [$product->code, $product->name, $product->brand->name ?? ''],
                array_map(fn ($m) => $line ? $line->qty($m) : null, range(1, 12))
            );
        })->values();
    }

    /** Judul kolom template yang diunduh distributor. */
    public static function templateHeadings(): array
    {
        return array_merge(['Item Number', 'Description', 'Brand'], array_values(DistributorForecast::MONTHS));
    }

    /** Judul kolom laporan admin (di luar kolom Distributor & Total). */
    public static function headings(): array
    {
        return array_merge(['Bill-To', 'NewSalesName', 'Item Number', 'Description', 'Brand'], array_values(DistributorForecast::MONTHS));
    }
}
