<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Aturan diskon MOQ dinamis per tipe customer (reseller, subdist, outlet_distributor, outlet_hub).
 */
class MoqDiscountRule extends Model
{
    public const TYPE_RESELLER = 'reseller';

    public const TYPE_SUBDIST = 'subdist';

    public const TYPE_OUTLET_DISTRIBUTOR = 'outlet_distributor';

    public const TYPE_OUTLET_HUB = 'outlet_hub';

    public const CACHE_KEY = 'moq_discount_rules.active.v1';

    /** @var array<string, array{label: string, description: string}> */
    public const CUSTOMER_TYPES = [
        self::TYPE_RESELLER => [
            'label' => 'Reseller',
            'description' => 'User bertanda Reseller. Berlaku otomatis tanpa kode sales (umumnya MOQ 0 karton).',
        ],
        self::TYPE_SUBDIST => [
            'label' => 'Subdist',
            'description' => 'User role Subdist (non-reseller). Berlaku otomatis tanpa kode sales sesuai batas minimal karton per grup.',
        ],
        self::TYPE_OUTLET_DISTRIBUTOR => [
            'label' => 'Outlet dari Distributor',
            'description' => 'Outlet / Ecom yang berbelanja menggunakan kode sales milik Distributor.',
        ],
        self::TYPE_OUTLET_HUB => [
            'label' => 'Outlet Hub',
            'description' => 'Outlet / Ecom yang berbelanja menggunakan kode sales Rasa / Hub.',
        ],
    ];

    protected $fillable = [
        'customer_type',
        'min_cartons',
        'dripp_syrup_sauce_percent',
        'dripp_others_percent',
        'multibev_syrup_percent',
        'multibev_others_percent',
        'is_active',
    ];

    protected $casts = [
        'min_cartons' => 'integer',
        'dripp_syrup_sauce_percent' => 'float',
        'dripp_others_percent' => 'float',
        'multibev_syrup_percent' => 'float',
        'multibev_others_percent' => 'float',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => self::clearCache());
        static::deleted(fn () => self::clearCache());
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Ambil semua aturan aktif dikelompokkan per customer_type, terurut dari min_cartons terkecil.
     * Fallback ke nilai bawaan bila tabel belum dimigrasi.
     *
     * @return array<string, list<array{min_cartons: int, dripp_syrup_sauce_percent: float, dripp_others_percent: float, multibev_syrup_percent: float, multibev_others_percent: float}>>
     */
    public static function activeGroupedByType(): array
    {
        try {
            if (! Schema::hasTable('moq_discount_rules')) {
                return self::fallbackDefaults();
            }

            return Cache::remember(self::CACHE_KEY, now()->addHours(6), function () {
                $grouped = [];
                foreach (array_keys(self::CUSTOMER_TYPES) as $type) {
                    $grouped[$type] = [];
                }

                $rows = self::query()
                    ->where('is_active', true)
                    ->orderBy('customer_type')
                    ->orderBy('min_cartons')
                    ->get();

                foreach ($rows as $row) {
                    $grouped[$row->customer_type][] = [
                        'min_cartons' => (int) $row->min_cartons,
                        'dripp_syrup_sauce_percent' => (float) $row->dripp_syrup_sauce_percent,
                        'dripp_others_percent' => (float) $row->dripp_others_percent,
                        'multibev_syrup_percent' => (float) $row->multibev_syrup_percent,
                        'multibev_others_percent' => (float) $row->multibev_others_percent,
                    ];
                }

                return $grouped;
            });
        } catch (\Throwable) {
            return self::fallbackDefaults();
        }
    }

    /**
     * Ambil tier tertinggi yang memenuhi min_cartons <= $cartons untuk tipe customer tertentu.
     *
     * @return array{min_cartons: int, dripp_syrup_sauce_percent: float, dripp_others_percent: float, multibev_syrup_percent: float, multibev_others_percent: float}|null
     */
    public static function matchTier(string $customerType, int $cartons): ?array
    {
        $rules = self::activeGroupedByType()[$customerType] ?? [];
        $matched = null;
        foreach ($rules as $rule) {
            if ($cartons >= $rule['min_cartons']) {
                $matched = $rule;
            }
        }

        return $matched;
    }

    /**
     * Ambil tier pertama (MOQ terendah) untuk tipe customer tertentu.
     *
     * @return array{min_cartons: int, dripp_syrup_sauce_percent: float, dripp_others_percent: float, multibev_syrup_percent: float, multibev_others_percent: float}|null
     */
    public static function lowestTier(string $customerType): ?array
    {
        $rules = self::activeGroupedByType()[$customerType] ?? [];

        return $rules[0] ?? null;
    }

    /**
     * Ambil semua baris (aktif & nonaktif) dikelompokkan per customer_type untuk tampilan admin.
     *
     * @return array<string, Collection<int, self>>
     */
    public static function allGroupedForAdmin(): array
    {
        $rows = self::query()
            ->orderBy('customer_type')
            ->orderBy('min_cartons')
            ->get()
            ->groupBy('customer_type');

        $result = [];
        foreach (array_keys(self::CUSTOMER_TYPES) as $type) {
            $result[$type] = $rows->get($type, collect())->values();
        }

        return $result;
    }

    /**
     * Fallback bawaan bila tabel belum dimigrasi.
     *
     * @return array<string, list<array{min_cartons: int, dripp_syrup_sauce_percent: float, dripp_others_percent: float, multibev_syrup_percent: float, multibev_others_percent: float}>>
     */
    public static function fallbackDefaults(): array
    {
        $outletTiers = [
            ['min_cartons' => 1, 'dripp_syrup_sauce_percent' => 2.5, 'dripp_others_percent' => 2.0, 'multibev_syrup_percent' => 2.5, 'multibev_others_percent' => 2.0],
            ['min_cartons' => 3, 'dripp_syrup_sauce_percent' => 5.0, 'dripp_others_percent' => 4.0, 'multibev_syrup_percent' => 5.0, 'multibev_others_percent' => 4.0],
            ['min_cartons' => 9, 'dripp_syrup_sauce_percent' => 7.5, 'dripp_others_percent' => 5.0, 'multibev_syrup_percent' => 7.5, 'multibev_others_percent' => 5.0],
            ['min_cartons' => 19, 'dripp_syrup_sauce_percent' => 10.0, 'dripp_others_percent' => 6.0, 'multibev_syrup_percent' => 10.0, 'multibev_others_percent' => 6.0],
        ];

        return [
            self::TYPE_RESELLER => [
                ['min_cartons' => 0, 'dripp_syrup_sauce_percent' => 15.0, 'dripp_others_percent' => 8.0, 'multibev_syrup_percent' => 10.0, 'multibev_others_percent' => 7.0],
            ],
            self::TYPE_SUBDIST => [
                ['min_cartons' => 51, 'dripp_syrup_sauce_percent' => 15.0, 'dripp_others_percent' => 8.0, 'multibev_syrup_percent' => 10.0, 'multibev_others_percent' => 7.0],
            ],
            self::TYPE_OUTLET_DISTRIBUTOR => $outletTiers,
            self::TYPE_OUTLET_HUB => $outletTiers,
        ];
    }
}
