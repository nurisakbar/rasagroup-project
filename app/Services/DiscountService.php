<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\MoqDiscountRule;
use App\Models\Product;
use App\Models\User;

/**
 * Strata diskon untuk outlet, subdist, & reseller:
 *
 * | Tipe customer | MOQ (total karton) | DRiPP Syrup & Sauce | DRiPP Pulp, Powder, Cocoa, Accesoris | Multibev Syrup | Multibev Powder & Creamer |
 * |---------------|--------------------|---------------------|--------------------------------------|----------------|---------------------------|
 * | Reseller      | Tanpa MOQ          | 15%                 | 8%                                   | 10%            | 7%                        |
 * | Subdist       | > 50 karton        | 15%                 | 8%                                   | 10%            | 7%                        |
 * | Outlet        | 1-2 karton         | 2.5%                | 2%                                   | 2.5%           | 2%                        |
 * | Outlet        | 3-8 karton         | 5%                  | 4%                                   | 5%             | 4%                        |
 * | Outlet        | 9-18 karton        | 7.5%                | 5%                                   | 7.5%           | 5%                        |
 * | Outlet        | 19-30 karton       | 10%                 | 6%                                   | 10%            | 6%                        |
 * | Outlet        | > 30 karton        | 10%                 | 6% (tier tertinggi)                  | 10%            | 6% (tier tertinggi)       |
 *
 * Reseller (flag `is_reseller = true`) langsung mendapat diskon sesuai brand & kategori tanpa syarat MOQ
 * dan tanpa kode sales. Subdist (role `subdist` non-reseller) tetap memakai syarat > 50 karton per grup
 * tanpa kode sales. Outlet dan ecom hanya mendapat diskon bila menginput kode sales yang terdaftar.
 */
class DiscountService
{
    /**
     * Kategori grup 1 (Syrup & Sauce)
     */
    private const GROUP_SYRUP_SAUCE = ['Syrup', 'SAUCE'];

    /**
     * Kategori grup 2 (Pulp, Powder, Cocoa, Creamer, Accessories) sesuai tabel referensi diskon.
     * Kategori lain di luar tabel (mis. Puree, Tea, Topping, Paste) tidak mendapat diskon MOQ.
     */
    private const GROUP_OTHERS = ['PULP', 'POWDER', 'COCOA', 'CREAMER', 'ACCESSORIES', 'ACCESORIS', 'AKSESORIS'];

    /**
     * Isi karton bila produk tidak punya data satuan besar.
     */
    private const DEFAULT_UNITS_PER_CARTON = 6;

    /**
     * Menentukan grup kategori untuk sebuah produk.
     * Mengembalikan 'syrup_sauce', 'others', atau null jika tidak masuk kriteria.
     */
    public function getProductCategoryGroup(Product $product): ?string
    {
        $categoryName = $product->category ? $product->category->name : '';
        $isSyrupSauce = in_array(strtoupper($categoryName), array_map('strtoupper', self::GROUP_SYRUP_SAUCE));
        $isOthers = in_array(strtoupper($categoryName), array_map('strtoupper', self::GROUP_OTHERS));

        if ($isSyrupSauce) return 'syrup_sauce';
        if ($isOthers) return 'others';

        return null;
    }

    /**
     * Total karton (dibulatkan ke bawah) per grup produk.
     *
     * @param \Illuminate\Support\Collection<int, Cart> $carts
     * @return array{syrup_sauce: int, others: int}
     */
    public function cartonsPerGroup($carts): array
    {
        $cartons = ['syrup_sauce' => 0.0, 'others' => 0.0];
        foreach ($carts as $cartItem) {
            $product = $cartItem->product;
            $group = $product ? $this->getProductCategoryGroup($product) : null;
            if (! $group) {
                continue;
            }

            $perCarton = $product->hasDualUnitOrdering()
                ? max(1, (int) $product->units_per_large)
                : self::DEFAULT_UNITS_PER_CARTON;
            $cartons[$group] += (int) $cartItem->quantity / $perCarton;
        }

        // Toleransi pembulatan float (mis. 6 × 1/6).
        return array_map(fn (float $value) => (int) floor($value + 1e-9), $cartons);
    }

    /**
     * Apakah produk termasuk brand Multibev.
     */
    public function isMultibev(?Product $product): bool
    {
        if (! $product) {
            return false;
        }

        $brandName = trim((string) ($product->brand?->name ?? ''));
        if ($brandName !== '') {
            return str_contains(strtoupper($brandName), 'MULTIBEV');
        }

        return str_contains(strtoupper((string) ($product->name ?? '')), 'MULTIBEV');
    }

    /**
     * Persen diskon sebuah grup berdasarkan tipe customer, jumlah karton grup tersebut, brand produk, dan kode sales.
     * Aturan dibaca secara dinamis dari tabel `moq_discount_rules` (diatur lewat menu Admin > Potongan Harga).
     */
    public function tierPercentage(User $user, string $group, int $cartons, ?Product $product = null, ?string $salesCode = null): float
    {
        $customerType = $this->resolveCustomerType($user, $salesCode);
        $rule = MoqDiscountRule::matchTier($customerType, $cartons);
        if (! $rule) {
            return 0.0;
        }

        return $this->percentageFromRule($rule, $group, $this->isMultibev($product));
    }

    /**
     * Tentukan tipe customer untuk lookup aturan diskon dinamis:
     * - reseller: user bertanda is_reseller = true
     * - subdist_distributor: user role subdist (non-reseller) dengan kode sales milik Distributor
     * - subdist_hub: user role subdist (non-reseller) di jalur Hub / Sales Rasa
     * - outlet_distributor: outlet / ecom dengan kode sales milik Distributor
     * - outlet_hub: outlet / ecom dengan kode sales Rasa / Hub
     */
    public function resolveCustomerType(User $user, ?string $salesCode = null): string
    {
        if ($user->isReseller()) {
            return MoqDiscountRule::TYPE_RESELLER;
        }

        $code = trim((string) ($salesCode ?? $user->sales_code ?? ''));
        $isDistributorChannel = $code !== '' && User::isDistributorSalesCode($code);

        if ($user->isSubdist()) {
            return $isDistributorChannel
                ? MoqDiscountRule::TYPE_SUBDIST_DISTRIBUTOR
                : MoqDiscountRule::TYPE_SUBDIST_HUB;
        }

        return $isDistributorChannel
            ? MoqDiscountRule::TYPE_OUTLET_DISTRIBUTOR
            : MoqDiscountRule::TYPE_OUTLET_HUB;
    }

    /**
     * @param  array{min_cartons: int, dripp_syrup_sauce_percent: float, dripp_others_percent: float, multibev_syrup_percent: float, multibev_others_percent: float}  $rule
     */
    private function percentageFromRule(array $rule, string $group, bool $isMultibev): float
    {
        $isSyrupSauce = $group === 'syrup_sauce';

        if ($isMultibev) {
            return $isSyrupSauce ? $rule['multibev_syrup_percent'] : $rule['multibev_others_percent'];
        }

        return $isSyrupSauce ? $rule['dripp_syrup_sauce_percent'] : $rule['dripp_others_percent'];
    }

    /** Batas karton tier subdist default (fallback bila belum ada di DB). */
    public const SUBDIST_MIN_CARTONS_EXCLUSIVE = 50;

    /**
     * Info untuk subdist (non-reseller): grup yang belum mencapai tier subdist dan kekurangan kartonnya.
     * Reseller tidak butuh MOQ sehingga tidak menampilkan hint.
     *
     * @param \Illuminate\Support\Collection<int, Cart> $carts
     * @return list<array{group_name: string, cartons: int, cartons_needed: int, percentage: float}>
     */
    public function subdistHints($carts, User $user): array
    {
        if (! $user->isSubdist() || $user->isReseller()) {
            return [];
        }

        $subdistType = $this->resolveCustomerType($user);
        $lowestRule = MoqDiscountRule::lowestTier($subdistType);
        if (! $lowestRule || $lowestRule['min_cartons'] <= 0) {
            return [];
        }

        $minCartons = $lowestRule['min_cartons'];
        $hints = [];
        foreach ($this->cartonsPerGroup($carts) as $group => $cartons) {
            if ($cartons <= 0 || $cartons >= $minCartons) {
                continue;
            }
            $hints[] = [
                'group_name' => $group === 'syrup_sauce' ? 'Syrup & Sauce' : 'Powder, Pulp & Lainnya',
                'cartons' => $cartons,
                'cartons_needed' => $minCartons - $cartons,
                'percentage' => $this->percentageFromRule($lowestRule, $group, false),
            ];
        }

        return $hints;
    }

    /**
     * Persen diskon untuk setiap baris keranjang (dikunci per id baris keranjang).
     *
     * @param \Illuminate\Support\Collection<int, Cart> $carts
     * @return array<string, float>
     */
    public function linePercentages($carts, User $user, ?string $salesCode = null): array
    {
        return $this->calculateCartDiscount($carts, $user, $salesCode)['line_percentages'];
    }

    /**
     * Diskon MOQ berlaku untuk pembelian dengan kode sales yang diinput dan terdaftar, atau untuk
     * subdist / reseller (tidak perlu kode sales).
     */
    public function isEligible(?string $salesCode, ?User $user = null): bool
    {
        return ($user && $user->usesSubdistTier()) || User::isKnownSalesCode($salesCode);
    }

    /**
     * Menghitung diskon berjenjang untuk seluruh isi keranjang.
     * Mengembalikan rincian diskon per grup, total diskon, karton per grup, dan persen per baris.
     * Tanpa kode sales yang valid (untuk non-subdist/non-reseller) semua persen 0.
     *
     * @param \Illuminate\Support\Collection<int, Cart> $carts
     * @param User $user
     * @param string|null $salesCode  kode sales yang diinput pembeli saat checkout
     * @return array
     */
    public function calculateCartDiscount($carts, User $user, ?string $salesCode = null): array
    {
        $eligible = $this->isEligible($salesCode, $user);
        $cartons = $this->cartonsPerGroup($carts);

        $buckets = [];
        $lines = [];
        foreach ($carts as $cartItem) {
            $product = $cartItem->product;
            $group = $product ? $this->getProductCategoryGroup($product) : null;
            $percentage = ($eligible && $group)
                ? $this->tierPercentage($user, $group, (int) ($cartons[$group] ?? 0), $product, $salesCode)
                : 0.0;

            $lines[(string) $cartItem->id] = $percentage;

            if (! $group || $percentage <= 0) {
                continue;
            }

            $lineSubtotal = $user->getProductPrice($product) * (int) $cartItem->quantity;
            if ($lineSubtotal <= 0) {
                continue;
            }

            $label = $this->discountGroupLabel($group, $product, $user);
            $bucketKey = $label . '|' . $percentage;
            if (! isset($buckets[$bucketKey])) {
                $buckets[$bucketKey] = [
                    'group_name' => $label,
                    'percentage' => $percentage,
                    'subtotal' => 0.0,
                ];
            }
            $buckets[$bucketKey]['subtotal'] += $lineSubtotal;
        }

        $discountDetails = [];
        $totalDiscountAmount = 0.0;
        foreach ($buckets as $bucket) {
            $discountAmount = ($bucket['subtotal'] * $bucket['percentage']) / 100;
            $totalDiscountAmount += $discountAmount;
            $discountDetails[] = [
                'group_name' => $bucket['group_name'],
                'percentage' => $bucket['percentage'],
                'discount_amount' => $discountAmount,
            ];
        }

        return [
            'discount_details' => $discountDetails,
            'total_discount_amount' => $totalDiscountAmount,
            'cartons_per_group' => $cartons,
            'line_percentages' => $lines,
        ];
    }

    private function discountGroupLabel(string $group, ?Product $product, User $user): string
    {
        if ($this->isMultibev($product)) {
            return $group === 'syrup_sauce' ? 'Multibev Syrup' : 'Multibev Powder & Creamer';
        }

        return $group === 'syrup_sauce' ? 'Syrup & Sauce' : 'Powder, Pulp & Lainnya';
    }
}
