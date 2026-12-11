<?php

namespace App\Http\Controllers\Buyer;

use App\Exports\DistributorForecastExport;
use App\Http\Controllers\Controller;
use App\Imports\DistributorForecastImport;
use App\Models\DistributorForecast;
use App\Models\DistributorForecastLine;
use App\Models\Product;
use App\Models\User;
use App\Services\DistributorForecastService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Forecast kebutuhan langsung distributor per produk × bulan (satuan botol/pcs).
 */
class DistributorForecastController extends Controller
{
    public function __construct(private DistributorForecastService $service)
    {
    }

    public function index(Request $request): View
    {
        $distributor = $this->distributor();
        $year = $this->year($request);
        $forecast = $this->service->forecastFor($distributor, $year);

        $lines = $forecast->lines()->with(['product:id,code,name,brand_id,unit', 'product.brand:id,name'])->get()
            ->sortBy(fn ($line) => strtolower($line->product->code ?? ''))
            ->values();

        $addedProductIds = $lines->pluck('product_id')->all();
        $products = Product::where('status', 'active')->whereNotNull('code')
            ->whereNotIn('id', $addedProductIds)->orderBy('code')->get(['id', 'code', 'name']);
        // Riwayat perubahan angka forecast tahun ini (terbaru lebih dulu).
        $revisionRows = \App\Models\DistributorForecastRevision::where('forecast_id', $forecast->id)
            ->orderByDesc('created_at')->orderByDesc('id')->limit(300)->get();
        $revisionProducts = Product::withoutGlobalScopes()->whereIn('id', $revisionRows->pluck('product_id')->unique())->get(['id', 'code', 'name'])->keyBy('id');
        $revisionUsers = User::whereIn('id', $revisionRows->pluck('changed_by')->filter()->unique())->pluck('name', 'id');
        $revisionTotal = \App\Models\DistributorForecastRevision::where('forecast_id', $forecast->id)->count();

        $totals = collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => $lines->sum(fn ($line) => $line->qty($m))]);

        return view('buyer.forecast.index', [
            'forecast' => $forecast,
            'year' => $year,
            'years' => DistributorForecast::selectableYears(),
            'lines' => $lines,
            'grandUnits' => $lines->sum(fn ($line) => $line->total()),
            'products' => $products,
            'totals' => $totals,
            'salesName' => DistributorForecastService::salesName($distributor),
            'service' => $this->service,
            'revisionRows' => $revisionRows,
            'revisionProducts' => $revisionProducts,
            'revisionUsers' => $revisionUsers,
            'revisionTotal' => $revisionTotal,
            'wmsCurls' => $this->wmsCurls($forecast),
        ]);
    }

    /** Tambah satu atau beberapa produk ke forecast distributor (baris dibuat kosong bila belum ada). */
    public function store(Request $request): RedirectResponse
    {
        $distributor = $this->distributor();
        $year = $this->year($request);

        $validated = $request->validate([
            'product_id' => ['nullable', 'required_without:product_ids', Rule::exists('products', 'id')],
            'product_ids' => ['nullable', 'required_without:product_id', 'array', 'max:200'],
            'product_ids.*' => [Rule::exists('products', 'id')],
            'qty' => ['nullable', 'array'],
            'qty.*' => ['nullable', 'integer', 'min:0', 'max:99999999'],
        ], [
            'product_id.required_without' => 'Pilih minimal satu produk.',
            'product_ids.required_without' => 'Pilih minimal satu produk.',
        ]);

        $productIds = collect($validated['product_ids'] ?? [])
            ->when(! empty($validated['product_id']), fn ($c) => $c->push($validated['product_id']))
            ->unique()
            ->values();
        $forecast = $this->service->forecastFor($distributor, $year);

        $ignored = [];
        foreach ($productIds as $productId) {
            $result = $this->service->saveLine(
                $forecast,
                Product::withoutGlobalScopes()->findOrFail($productId),
                $validated['qty'] ?? [],
                Auth::id(),
                'web'
            );
            $ignored = array_merge($ignored, $result['ignored_locked']);
        }

        $count = $productIds->count();

        return $this->toIndex($year)
            ->with('success', ($count > 1 ? "{$count} produk ditambahkan" : 'Produk ditambahkan') . " ke forecast {$year}. Isi jumlah per bulan lalu simpan." . $this->lockedNote($ignored));
    }

    /** Simpan semua angka di tabel sekaligus. */
    public function update(Request $request): RedirectResponse
    {
        $distributor = $this->distributor();
        $year = $this->year($request);
        $forecast = $this->service->forecastFor($distributor, $year);

        $validated = $request->validate([
            'lines' => ['nullable', 'array'],
            'lines.*' => ['array'],
            'lines.*.*' => ['nullable', 'integer', 'min:0', 'max:99999999'],
        ]);

        $lines = $forecast->lines()->with('product')->get()->keyBy(fn ($line) => (string) $line->id);
        $changed = 0;
        $ignored = [];
        foreach ($validated['lines'] ?? [] as $lineId => $quantities) {
            $line = $lines[(string) $lineId] ?? null;
            if (! $line || ! $line->product) {
                continue;
            }
            $result = $this->service->saveLine($forecast, $line->product, $quantities, Auth::id(), 'web');
            $changed += $result['changed'];
            $ignored = array_merge($ignored, $result['ignored_locked']);
        }

        return $this->toIndex($year)
            ->with('success', $changed > 0 ? "Forecast disimpan ({$changed} angka berubah)." . $this->lockedNote($ignored) : 'Tidak ada perubahan.');
    }

    /** Perintah curl yang setara dengan pengiriman ke WMS (sementara memuat API key asli untuk uji). */
    private function wmsCurls(DistributorForecast $forecast): array
    {
        $shipTo = trim((string) ($forecast->distributor?->qad_customer_code ?? ''));
        if ($shipTo === '') {
            return [];
        }

        $url = rtrim((string) config('services.wms.api_url'), '/') . '/forecasts/commercial';
        $forecast->loadMissing(['distributor', 'lines.product']);

        return collect(\App\Jobs\SendForecastToWmsJob::payloadsFor($forecast, $shipTo))
            ->map(fn ($payload) => "# {$payload['cycle_code']}\n" . "curl -X POST '{$url}' \\\n"
                . "  -H 'x-api-key: " . config('services.wms.api_key') . "' \\\n"
                . "  -H 'Content-Type: application/json' \\\n"
                . "  -d '" . json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "'")
            ->all();
    }

    /** Kirim ulang forecast tahun ini ke WMS (mis. setelah gagal karena cycle/ship-to). */
    public function resendToWms(Request $request): RedirectResponse
    {
        $year = $this->year($request);
        $forecast = $this->service->forecastFor($this->distributor(), $year);

        \App\Jobs\SendForecastToWmsJob::dispatch((string) $forecast->id);

        return $this->toIndex($year)->with('success', "Forecast {$year} dijadwalkan dikirim ke WMS. Muat ulang halaman beberapa saat lagi untuk melihat statusnya.");
    }

    public function destroy(Request $request, DistributorForecastLine $line): RedirectResponse
    {
        $distributor = $this->distributor();
        abort_unless((string) $line->forecast->distributor_id === (string) $distributor->id, 404);

        if (! $this->service->canDelete($line)) {
            return back()->with('error', 'Baris ini tidak bisa dihapus karena berisi angka di bulan yang sudah berjalan.');
        }

        $year = $line->forecast->year;
        $this->service->deleteLine($line, Auth::id());

        return $this->toIndex($year)->with('success', 'Produk dihapus dari forecast.');
    }

    /** Unduh template berisi semua produk master aktif untuk tahun terpilih. */
    public function export(Request $request)
    {
        $distributor = $this->distributor();
        $year = $this->year($request);
        $forecast = $this->service->forecastFor($distributor, $year);

        $code = $distributor->distributor_sales_code ?: $distributor->id;

        return Excel::download(
            new DistributorForecastExport($forecast),
            "forecast_{$code}_{$year}.xlsx"
        );
    }

    public function import(Request $request): RedirectResponse
    {
        $distributor = $this->distributor();
        $year = $this->year($request);
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120']]);

        $forecast = $this->service->forecastFor($distributor, $year);
        $import = new DistributorForecastImport($forecast, Auth::id());
        Excel::import($import, $request->file('file'));

        if ($import->errors) {
            return $this->toIndex($year)
                ->with('error', 'Upload dibatalkan, tidak ada data yang disimpan. Perbaiki lalu upload ulang.')
                ->with('import_errors', array_slice($import->errors, 0, 50));
        }

        $note = $import->ignoredLocked > 0 ? " {$import->ignoredLocked} angka di bulan yang sudah berjalan diabaikan." : '';

        return $this->toIndex($year)
            ->with('success', "Upload berhasil: {$import->saved} baris diproses, {$import->changedCells} angka berubah.{$note}");
    }

    private function toIndex(int $year): RedirectResponse
    {
        return redirect()->route('buyer.forecast.index', ['year' => $year]);
    }

    private function distributor(): User
    {
        $user = Auth::user();
        abort_unless($user && $user->isDistributor(), 403);

        return $user;
    }

    private function year(Request $request): int
    {
        $years = DistributorForecast::selectableYears();
        $year = (int) $request->input('year', $years[0]);

        return in_array($year, $years, true) ? $year : $years[0];
    }

    private function lockedNote(array $months): string
    {
        $months = array_unique($months);

        return $months
            ? ' Bulan ' . implode(', ', array_map(fn ($m) => DistributorForecast::MONTH_LABELS[$m], $months)) . ' sudah berjalan sehingga tidak diubah.'
            : '';
    }
}
