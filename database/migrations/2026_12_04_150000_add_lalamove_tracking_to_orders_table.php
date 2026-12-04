<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'lalamove_tracking')) {
                // Riwayat event webhook Lalamove, status per stop (POD), driver, dan riwayat order id (return trip).
                $table->json('lalamove_tracking')->nullable()->after('ekspedisiku_booking_last_error');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'lalamove_tracking')) {
                $table->dropColumn('lalamove_tracking');
            }
        });
    }
};
