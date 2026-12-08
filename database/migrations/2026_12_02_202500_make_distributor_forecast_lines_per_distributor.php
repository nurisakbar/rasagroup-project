<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ubah forecast distributor dari per-subdist (outlet_id) menjadi langsung per distributor × produk × bulan.
 * Baris lama dengan (forecast_id, product_id) sama digabungkan (dijumlahkan) sebelum unique index baru dibuat.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Gabungkan baris lama yang memiliki (forecast_id, product_id) sama agar tidak melanggar unique index baru.
        $duplicates = DB::table('distributor_forecast_lines')
            ->select('forecast_id', 'product_id')
            ->groupBy('forecast_id', 'product_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $dup) {
            $rows = DB::table('distributor_forecast_lines')
                ->where('forecast_id', $dup->forecast_id)
                ->where('product_id', $dup->product_id)
                ->orderBy('created_at')
                ->get();

            $keep = $rows->first();
            $sums = [];
            for ($m = 1; $m <= 12; $m++) {
                $col = 'qty_' . $m;
                $sums[$col] = $rows->sum($col);
            }

            DB::table('distributor_forecast_lines')
                ->where('id', $keep->id)
                ->update($sums);

            $deleteIds = $rows->slice(1)->pluck('id')->all();
            if ($deleteIds) {
                DB::table('distributor_forecast_lines')->whereIn('id', $deleteIds)->delete();
            }
        }

        Schema::table('distributor_forecast_lines', function (Blueprint $table) {
            // Tambah unique index baru terlebih dahulu agar FK forecast_id tetap memiliki backing index di MySQL.
            $table->unique(['forecast_id', 'product_id'], 'distributor_forecast_lines_forecast_product_unique');
            $table->dropForeign(['outlet_id']);
            $table->dropUnique('distributor_forecast_lines_unique');
            $table->uuid('outlet_id')->nullable()->change();
        });

        DB::table('distributor_forecast_lines')->update(['outlet_id' => null]);

        Schema::table('distributor_forecast_revisions', function (Blueprint $table) {
            $table->uuid('outlet_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('distributor_forecast_revisions', function (Blueprint $table) {
            $table->uuid('outlet_id')->nullable(false)->change();
        });

        Schema::table('distributor_forecast_lines', function (Blueprint $table) {
            $table->unique(['forecast_id', 'outlet_id', 'product_id'], 'distributor_forecast_lines_unique');
            $table->dropUnique('distributor_forecast_lines_forecast_product_unique');
            $table->foreign('outlet_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
};
