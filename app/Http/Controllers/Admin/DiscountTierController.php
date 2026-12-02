<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MoqDiscountRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pengaturan diskon dinamis untuk Reseller, Subdist, Outlet dari Distributor, dan Outlet Hub.
 */
class DiscountTierController extends Controller
{
    public function index(): View
    {
        return view('admin.discount_tiers.index', [
            'customerTypes' => MoqDiscountRule::CUSTOMER_TYPES,
            'rulesByType' => MoqDiscountRule::allGroupedForAdmin(),
        ]);
    }

    /** Tambah satu tier baru untuk tipe customer tertentu. */
    public function store(Request $request): RedirectResponse
    {
        $validTypes = array_keys(MoqDiscountRule::CUSTOMER_TYPES);

        $validated = $request->validate([
            'customer_type' => ['required', Rule::in($validTypes)],
            'min_cartons' => [
                'required', 'integer', 'min:0', 'max:999999',
                Rule::unique('moq_discount_rules', 'min_cartons')
                    ->where(fn ($q) => $q->where('customer_type', $request->input('customer_type'))),
            ],
            'dripp_syrup_sauce_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'dripp_others_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'multibev_syrup_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'multibev_others_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'min_cartons.unique' => 'Tier dengan minimal karton tersebut sudah ada untuk tipe customer ini.',
        ]);

        MoqDiscountRule::create([
            'customer_type' => $validated['customer_type'],
            'min_cartons' => (int) $validated['min_cartons'],
            'dripp_syrup_sauce_percent' => (float) $validated['dripp_syrup_sauce_percent'],
            'dripp_others_percent' => (float) $validated['dripp_others_percent'],
            'multibev_syrup_percent' => (float) $validated['multibev_syrup_percent'],
            'multibev_others_percent' => (float) $validated['multibev_others_percent'],
            'is_active' => $request->boolean('is_active', true),
        ]);

        $label = MoqDiscountRule::CUSTOMER_TYPES[$validated['customer_type']]['label'];

        return redirect()->route('admin.discount-tiers.index')
            ->with('success', "Tier diskon untuk {$label} berhasil ditambahkan.");
    }

    /** Simpan perubahan semua baris dalam satu tipe customer sekaligus. */
    public function bulkUpdate(Request $request): RedirectResponse
    {
        $validTypes = array_keys(MoqDiscountRule::CUSTOMER_TYPES);

        $validated = $request->validate([
            'customer_type' => ['required', Rule::in($validTypes)],
            'rules' => ['required', 'array', 'min:1'],
            'rules.*.min_cartons' => ['required', 'integer', 'min:0', 'max:999999'],
            'rules.*.dripp_syrup_sauce_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'rules.*.dripp_others_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'rules.*.multibev_syrup_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'rules.*.multibev_others_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'rules.*.is_active' => ['nullable'],
        ]);

        $customerType = $validated['customer_type'];
        $minCartonsList = array_map(fn ($r) => (int) $r['min_cartons'], $validated['rules']);
        if (count($minCartonsList) !== count(array_unique($minCartonsList))) {
            return back()
                ->withInput()
                ->with('error', 'Minimal karton tidak boleh duplikat dalam satu tipe customer.');
        }

        $existing = MoqDiscountRule::where('customer_type', $customerType)->get()->keyBy('id');

        DB::transaction(function () use ($validated, $existing) {
            // Hindari bentrok unique constraint sementara jika user menukar nilai min_cartons antar baris.
            foreach ($validated['rules'] as $id => $row) {
                if (! isset($existing[$id])) {
                    continue;
                }
                $existing[$id]->update([
                    'min_cartons' => 1000000 + (int) $id,
                ]);
            }

            foreach ($validated['rules'] as $id => $row) {
                if (! isset($existing[$id])) {
                    continue;
                }
                $existing[$id]->update([
                    'min_cartons' => (int) $row['min_cartons'],
                    'dripp_syrup_sauce_percent' => (float) $row['dripp_syrup_sauce_percent'],
                    'dripp_others_percent' => (float) $row['dripp_others_percent'],
                    'multibev_syrup_percent' => (float) $row['multibev_syrup_percent'],
                    'multibev_others_percent' => (float) $row['multibev_others_percent'],
                    'is_active' => ! empty($row['is_active']),
                ]);
            }
        });

        MoqDiscountRule::clearCache();
        $label = MoqDiscountRule::CUSTOMER_TYPES[$customerType]['label'];

        return redirect()->route('admin.discount-tiers.index')
            ->with('success', "Pengaturan diskon {$label} berhasil disimpan.");
    }

    /** Update satu baris tier (endpoint resource). */
    public function update(Request $request, MoqDiscountRule $discountTier): RedirectResponse
    {
        $validated = $request->validate([
            'min_cartons' => [
                'required', 'integer', 'min:0', 'max:999999',
                Rule::unique('moq_discount_rules', 'min_cartons')
                    ->where(fn ($q) => $q->where('customer_type', $discountTier->customer_type))
                    ->ignore($discountTier->id),
            ],
            'dripp_syrup_sauce_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'dripp_others_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'multibev_syrup_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'multibev_others_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $discountTier->update([
            'min_cartons' => (int) $validated['min_cartons'],
            'dripp_syrup_sauce_percent' => (float) $validated['dripp_syrup_sauce_percent'],
            'dripp_others_percent' => (float) $validated['dripp_others_percent'],
            'multibev_syrup_percent' => (float) $validated['multibev_syrup_percent'],
            'multibev_others_percent' => (float) $validated['multibev_others_percent'],
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('admin.discount-tiers.index')
            ->with('success', 'Tier diskon berhasil diperbarui.');
    }

    public function destroy(MoqDiscountRule $discountTier): RedirectResponse
    {
        $label = MoqDiscountRule::CUSTOMER_TYPES[$discountTier->customer_type]['label'] ?? $discountTier->customer_type;
        $discountTier->delete();

        return redirect()->route('admin.discount-tiers.index')
            ->with('success', "Tier diskon untuk {$label} berhasil dihapus.");
    }
}
