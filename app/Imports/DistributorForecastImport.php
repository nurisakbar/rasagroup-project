<?php

namespace App\Imports;

use App\Models\DistributorForecast;
use App\Models\Product;
use App\Services\DistributorForecastService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Upload forecast distributor dari Excel (format template: Item Number, Description, Brand, January..December).
 *
 * - Produk dicocokkan lewat Item Number (kode produk).
 * - Baris yang berisi angka ditambahkan/diperbarui; baris tanpa angka dilewati; baris lain di forecast tidak dihapus.
 * - Bulan terkunci diabaikan. Satu baris salah membatalkan seluruh file.
 */
class DistributorForecastImport implements ToCollection, WithHeadingRow
{
    /** @var list<string> */
    public array $errors = [];

    public int $saved = 0;

    public int $changedCells = 0;

    public int $ignoredLocked = 0;

    public function __construct(private DistributorForecast $forecast, private ?string $actorId)
    {
    }

    public function collection(Collection $rows): void
    {
        $service = app(DistributorForecastService::class);
        $products = Product::withoutGlobalScopes()->whereNotNull('code')->get(['id', 'code', 'alternate_codes'])
            ->keyBy(fn ($p) => strtoupper(trim($p->code)));

        $pending = [];
        $seen = [];
        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $itemNumber = strtoupper(trim((string) ($row['item_number'] ?? '')));
            $quantities = [];
            $hasQty = false;
            foreach (DistributorForecast::MONTHS as $month => $name) {
                $raw = $row[strtolower($name)] ?? null;
                if ($raw === null || trim((string) $raw) === '') {
                    continue;
                }
                $value = is_numeric($raw) ? (float) $raw : (float) preg_replace('/[^\d]/', '', (string) $raw);
                if ($value < 0 || floor($value) != $value) {
                    $this->errors[] = "Baris {$line}: jumlah {$name} harus bilangan bulat tidak negatif.";
                    continue 2;
                }
                $quantities[$month] = (int) $value;
                $hasQty = true;
            }

            // Baris tanpa angka dilewati (tidak membuat baris forecast kosong). Isi 0 bila ingin mencatat nol.
            if (! $hasQty) {
                continue;
            }

            $product = $products[$itemNumber] ?? null;
            if (! $product) {
                $this->errors[] = "Baris {$line}: Item Number \"{$itemNumber}\" tidak dikenal.";
                continue;
            }

            $key = (string) $product->id;
            if (isset($seen[$key])) {
                $this->errors[] = "Baris {$line}: Item Number \"{$itemNumber}\" sama dengan baris {$seen[$key]}.";
                continue;
            }
            $seen[$key] = $line;
            $pending[] = [$product, $quantities];
        }

        if ($this->errors) {
            return;
        }

        DB::transaction(function () use ($pending, $service) {
            foreach ($pending as [$product, $quantities]) {
                $result = $service->saveLine($this->forecast, $product, $quantities, $this->actorId, 'excel');
                $this->saved++;
                $this->changedCells += $result['changed'];
                $this->ignoredLocked += count($result['ignored_locked']);
            }
        });
    }
}
