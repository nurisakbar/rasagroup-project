<?php

use App\Models\MoqDiscountRule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Strata diskon outlet (hub & distributor) disesuaikan dengan tabel resmi:
 *
 * | MOQ         | DRiPP Syrup&Sauce | DRiPP lainnya | Multibev Syrup | Multibev Powder&Creamer |
 * | 3-5 karton  | 2.5%              | 2%            | 4%             | 2%                      |
 * | 6-10 karton | 5%                | 4%            | 5%             | 4%                      |
 * | 11-20       | 7.5%              | 5%            | 6%             | 5%                      |
 * | 21+         | 10%               | 6%            | 7%             | 6%                      |
 *
 * Di bawah 3 karton tidak ada diskon. Tingkat 21+ dibiarkan tanpa batas atas.
 * Aturan subdist/reseller tidak diubah.
 */
return new class extends Migration
{
    private const TYPES = ['outlet_hub', 'outlet_distributor'];

    /** [min, max, drippSyrupSauce, drippOthers, multibevSyrup, multibevOthers] */
    private const NEW_TIERS = [
        [3, 5, 2.5, 2, 4, 2],
        [6, 10, 5, 4, 5, 4],
        [11, 20, 7.5, 5, 6, 5],
        [21, null, 10, 6, 7, 6],
    ];

    private const OLD_TIERS = [
        [1, 2, 2.5, 2, 2.5, 2],
        [3, 8, 5, 4, 5, 4],
        [9, 18, 7.5, 5, 7.5, 5],
        [19, null, 10, 6, 10, 6],
    ];

    public function up(): void
    {
        $this->replace(self::NEW_TIERS);
    }

    public function down(): void
    {
        $this->replace(self::OLD_TIERS);
    }

    private function replace(array $tiers): void
    {
        $now = now();

        foreach (self::TYPES as $type) {
            DB::table('moq_discount_rules')->where('customer_type', $type)->delete();

            foreach ($tiers as [$min, $max, $ds, $do, $ms, $mo]) {
                DB::table('moq_discount_rules')->insert([
                    'customer_type' => $type,
                    'min_cartons' => $min,
                    'max_cartons' => $max,
                    'dripp_syrup_sauce_percent' => $ds,
                    'dripp_others_percent' => $do,
                    'multibev_syrup_percent' => $ms,
                    'multibev_others_percent' => $mo,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        MoqDiscountRule::clearCache();
    }
};
