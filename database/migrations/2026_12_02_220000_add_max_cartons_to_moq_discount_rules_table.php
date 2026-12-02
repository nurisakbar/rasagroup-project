<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menambahkan kolom `max_cartons` (nullable) agar admin bisa mengatur rentang Min & Max karton secara eksplisit.
 * Nilai NULL berarti tanpa batas atas (berlaku untuk >= min_cartons).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('moq_discount_rules', function (Blueprint $table) {
            $table->unsignedInteger('max_cartons')->nullable()->after('min_cartons');
        });

        // Isi otomatis max_cartons untuk data yang sudah ada berdasarkan min_cartons tier berikutnya (tier terakhir tetap NULL).
        $types = DB::table('moq_discount_rules')->distinct()->pluck('customer_type');
        foreach ($types as $type) {
            $rows = DB::table('moq_discount_rules')
                ->where('customer_type', $type)
                ->orderBy('min_cartons')
                ->get();

            foreach ($rows as $index => $row) {
                $next = $rows[$index + 1] ?? null;
                $max = $next ? max((int) $row->min_cartons, (int) $next->min_cartons - 1) : null;

                DB::table('moq_discount_rules')
                    ->where('id', $row->id)
                    ->update(['max_cartons' => $max]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('moq_discount_rules', function (Blueprint $table) {
            $table->dropColumn('max_cartons');
        });
    }
};
