<?php

namespace App\Jobs;

use App\Models\DistributorForecast;
use App\Models\DistributorForecastRevision;
use App\Services\WmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Kirim forecast satu distributor (satu tahun) ke WMS. Dijadwalkan setiap forecast berubah;
 * perubahan beruntun digabung karena job membaca kondisi terbaru saat dijalankan.
 */
class SendForecastToWmsJob implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public int $uniqueFor = 120;

    public function __construct(public string $forecastId)
    {
    }

    public function uniqueId(): string
    {
        return $this->forecastId;
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(WmsService $wms): void
    {
        $forecast = DistributorForecast::with(['distributor', 'lines.product'])->find($this->forecastId);
        if (! $forecast) {
            return;
        }

        $shipTo = trim((string) ($forecast->distributor?->qad_customer_code ?? ''));
        if ($shipTo === '') {
            $this->mark($forecast, 'failed', 'Kode customer QAD distributor belum diisi.');

            return;
        }

        $payloads = self::payloadsFor($forecast, $shipTo);
        if (! $payloads) {
            $this->mark($forecast, 'success', null);

            return;
        }

        $rejected = [];
        foreach ($payloads as $payload) {
            // WMS menolak seluruh request bila ada baris tidak valid: buang baris itu lalu kirim sisanya.
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $result = $wms->postCommercialForecast($payload);
                if ($result['ok'] || ! $result['invalid']) {
                    break;
                }
                foreach ($result['invalid'] as $bad) {
                    $rejected[] = ($bad['item_code'] ?? '?').' '.($bad['year'] ?? '').'-'.($bad['month'] ?? '').': '.($bad['reason'] ?? 'ditolak');
                }
                $payload['lines'] = self::withoutInvalid($payload['lines'], $result['invalid']);
                if (! self::hasQty($payload['lines'])) {
                    $result = ['ok' => true, 'error' => null, 'invalid' => []];
                    break;
                }
            }

            if (! $result['ok']) {
                $this->mark($forecast, 'failed', $result['error']);
                $this->fail(new \RuntimeException((string) $result['error']));

                return;
            }
        }

        $this->mark($forecast, $rejected ? 'partial' : 'success', $rejected ? 'Ditolak WMS: '.implode('; ', array_unique($rejected)) : null);
    }

    /**
     * Payload yang dikirim ke WMS untuk satu forecast (satu request per kuartal).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function payloadsFor(DistributorForecast $forecast, string $shipTo): array
    {
        // Bulan yang pernah berisi angka dan kini nol tetap dikirim (qty 0) agar WMS ikut turun.
        $touched = DistributorForecastRevision::where('forecast_id', $forecast->id)
            ->get(['product_id', 'month'])
            ->groupBy('product_id')
            ->map(fn ($rows) => $rows->pluck('month')->map(fn ($m) => (int) $m)->unique()->values()->all())
            ->all();

        $rows = [];
        foreach ($forecast->lines as $line) {
            $code = trim((string) ($line->product?->code ?? ''));
            if ($code === '') {
                continue;
            }
            $qty = [];
            foreach (range(1, 12) as $m) {
                $qty[$m] = $line->qty($m);
            }
            $rows[] = ['code' => $code, 'qty' => $qty, 'touched' => $touched[$line->product_id] ?? []];
        }
        // Baris yang sudah dihapus: seluruh bulan tersentuh dikirim sebagai 0.
        $existing = $forecast->lines->pluck('product_id')->all();
        foreach ($touched as $productId => $months) {
            if (in_array($productId, $existing, true)) {
                continue;
            }
            $code = trim((string) (\App\Models\Product::withoutGlobalScopes()->whereKey($productId)->value('code') ?? ''));
            if ($code !== '') {
                $rows[] = ['code' => $code, 'qty' => array_fill(1, 12, 0), 'touched' => $months];
            }
        }

        return self::buildPayloads($shipTo, (int) $forecast->year, $rows);
    }

    public function failed(\Throwable $e): void
    {
        $forecast = DistributorForecast::find($this->forecastId);
        if ($forecast) {
            $this->mark($forecast, 'failed', $e->getMessage());
        }
    }

    private function mark(DistributorForecast $forecast, string $status, ?string $error): void
    {
        $forecast->forceFill([
            'wms_status' => $status,
            'wms_error' => $error ? mb_substr($error, 0, 1000) : null,
            'wms_sent_at' => in_array($status, ['success', 'partial'], true) ? now() : $forecast->wms_sent_at,
        ])->save();

        if ($status !== 'success') {
            Log::warning('Forecast ke WMS gagal', ['forecast_id' => $forecast->id, 'error' => $error]);
        }
    }

    /**
     * Susun payload per kuartal (cycle_code FC-{tahun}-Q{n}). Baris dikirim bila qty > 0 atau bulan pernah diubah.
     *
     * @param  array<int, array{code: string, qty: array<int, int>, touched: array<int, int>}>  $rows
     * @return array<int, array{cycle_code: string, ship_to_code: string, lines: array<int, array<string, mixed>>}>
     */
    public static function buildPayloads(string $shipToCode, int $year, array $rows): array
    {
        $byQuarter = [];
        foreach ($rows as $row) {
            foreach (range(1, 12) as $month) {
                $qty = (int) ($row['qty'][$month] ?? 0);
                if ($qty <= 0 && ! in_array($month, $row['touched'] ?? [], true)) {
                    continue;
                }
                $quarter = (int) ceil($month / 3);
                $byQuarter[$quarter][] = ['item_code' => $row['code'], 'year' => $year, 'month' => $month, 'qty' => $qty];
            }
        }
        ksort($byQuarter);

        $payloads = [];
        foreach ($byQuarter as $quarter => $lines) {
            // WMS menolak request yang seluruh qty-nya 0 (nothing_to_submit).
            if (! self::hasQty($lines)) {
                continue;
            }
            $payloads[] = ['cycle_code' => "FC-{$year}-Q{$quarter}", 'ship_to_code' => $shipToCode, 'lines' => $lines];
        }

        return $payloads;
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    public static function hasQty(array $lines): bool
    {
        foreach ($lines as $line) {
            if ((int) ($line['qty'] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @param  array<int, array<string, mixed>>  $invalid  baris galat WMS (item_code, year, month)
     * @return array<int, array<string, mixed>>
     */
    public static function withoutInvalid(array $lines, array $invalid): array
    {
        $keys = [];
        foreach ($invalid as $bad) {
            $keys[($bad['item_code'] ?? '').'|'.($bad['year'] ?? '').'|'.($bad['month'] ?? '')] = true;
        }

        return array_values(array_filter($lines, fn ($l) => ! isset($keys[$l['item_code'].'|'.$l['year'].'|'.$l['month']])));
    }
}
