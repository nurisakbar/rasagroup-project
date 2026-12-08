<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DistributorForecastLine;
use App\Support\Wib;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * API baca-saja laporan forecast distributor (sama dengan Admin > Laporan Forecast Distributor).
 */
class DistributorForecastApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'distributor_id' => ['nullable', 'string', 'max:36'],
            'distributor_code' => ['nullable', 'string', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,500'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Parameter tidak valid.', 'errors' => $validator->errors()], 422);
        }

        $filters = $validator->validated();
        $year = (int) ($filters['year'] ?? now(Wib::TZ)->year);
        $distributorId = $filters['distributor_id'] ?? null;
        $distributorCode = $filters['distributor_code'] ?? null;

        $query = DistributorForecastLine::query()
            ->whereHas('forecast', fn ($q) => $q
                ->where('year', $year)
                ->when($distributorId, fn ($q) => $q->where('distributor_id', $distributorId))
                ->when($distributorCode, fn ($q) => $q->whereHas('distributor', fn ($d) => $d->where('distributor_sales_code', $distributorCode))));

        $totals = (clone $query)
            ->selectRaw(implode(', ', array_map(fn ($m) => "COALESCE(SUM(qty_{$m}),0) as m{$m}", range(1, 12))))
            ->toBase()->first();
        $monthTotals = [];
        foreach (range(1, 12) as $m) {
            $monthTotals[$m] = (int) $totals->{"m{$m}"};
        }

        $lines = $query
            ->with(['forecast.distributor:id,name,email,qad_customer_code,distributor_sales_code', 'product:id,code,name,brand_id', 'product.brand:id,name'])
            ->orderBy('forecast_id')
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 100));

        return response()->json([
            'year' => $year,
            'totals' => [
                'months' => $this->months(fn ($m) => $monthTotals[$m]),
                'total' => array_sum($monthTotals),
            ],
            'data' => $lines->getCollection()->map(fn (DistributorForecastLine $line) => [
                'distributor' => [
                    'id' => $line->forecast->distributor_id,
                    'code' => $line->forecast->distributor?->distributor_sales_code,
                    'qad_customer_code' => $line->forecast->distributor?->qad_customer_code,
                    'name' => $line->forecast->distributor?->name,
                ],
                'product' => [
                    'id' => $line->product_id,
                    'item_number' => $line->product?->code,
                    'description' => $line->product?->name,
                    'brand' => $line->product?->brand?->name,
                ],
                'months' => $this->months(fn ($m) => $line->qty($m)),
                'total' => $line->total(),
                'updated_at' => $line->updated_at?->toIso8601String(),
            ])->values(),
            'meta' => [
                'current_page' => $lines->currentPage(),
                'per_page' => $lines->perPage(),
                'total_rows' => $lines->total(),
                'last_page' => $lines->lastPage(),
            ],
        ]);
    }

    /** Kunci "01".."12" agar selalu menjadi objek JSON, bukan array. */
    private function months(callable $value): object
    {
        $months = [];
        foreach (range(1, 12) as $m) {
            $months[sprintf('m%02d', $m)] = $value($m);
        }

        return (object) $months;
    }
}
