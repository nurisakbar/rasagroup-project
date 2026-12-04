<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Memisahkan aturan diskon `subdist` menjadi dua tipe terpisah:
 * - `subdist_hub` (Subdist Hub)
 * - `subdist_distributor` (Subdist Distributor)
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $existingSubdist = DB::table('moq_discount_rules')
            ->where('customer_type', 'subdist')
            ->get();

        $templates = $existingSubdist->isNotEmpty()
            ? $existingSubdist->map(fn ($row) => [
                'min_cartons' => (int) $row->min_cartons,
                'dripp_syrup_sauce_percent' => (float) $row->dripp_syrup_sauce_percent,
                'dripp_others_percent' => (float) $row->dripp_others_percent,
                'multibev_syrup_percent' => (float) $row->multibev_syrup_percent,
                'multibev_others_percent' => (float) $row->multibev_others_percent,
                'is_active' => (bool) $row->is_active,
            ])->all()
            : [[
                'min_cartons' => 51,
                'dripp_syrup_sauce_percent' => 15.00,
                'dripp_others_percent' => 8.00,
                'multibev_syrup_percent' => 10.00,
                'multibev_others_percent' => 7.00,
                'is_active' => true,
            ]];

        foreach (['subdist_hub', 'subdist_distributor'] as $targetType) {
            foreach ($templates as $tpl) {
                $exists = DB::table('moq_discount_rules')
                    ->where('customer_type', $targetType)
                    ->where('min_cartons', $tpl['min_cartons'])
                    ->exists();

                if (! $exists) {
                    DB::table('moq_discount_rules')->insert(array_merge($tpl, [
                        'customer_type' => $targetType,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]));
                }
            }
        }

        DB::table('moq_discount_rules')->where('customer_type', 'subdist')->delete();
    }

    public function down(): void
    {
        $now = now();
        $hubRows = DB::table('moq_discount_rules')->where('customer_type', 'subdist_hub')->get();

        foreach ($hubRows as $row) {
            $exists = DB::table('moq_discount_rules')
                ->where('customer_type', 'subdist')
                ->where('min_cartons', $row->min_cartons)
                ->exists();

            if (! $exists) {
                DB::table('moq_discount_rules')->insert([
                    'customer_type' => 'subdist',
                    'min_cartons' => (int) $row->min_cartons,
                    'dripp_syrup_sauce_percent' => (float) $row->dripp_syrup_sauce_percent,
                    'dripp_others_percent' => (float) $row->dripp_others_percent,
                    'multibev_syrup_percent' => (float) $row->multibev_syrup_percent,
                    'multibev_others_percent' => (float) $row->multibev_others_percent,
                    'is_active' => (bool) $row->is_active,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        DB::table('moq_discount_rules')->whereIn('customer_type', ['subdist_hub', 'subdist_distributor'])->delete();
    }
};
