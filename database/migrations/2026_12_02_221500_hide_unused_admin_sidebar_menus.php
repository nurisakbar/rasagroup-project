<?php

use App\Support\AdminAccess\AdminAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menyembunyikan menu Armada Pengiriman, Penarikan Poin, dan Input Transaksi dari sidebar panel admin.
 */
return new class extends Migration
{
    private const KEYS = ['armadas', 'point_withdrawals', 'manual_orders'];

    public function up(): void
    {
        if (Schema::hasTable('admin_modules')) {
            DB::table('admin_modules')
                ->whereIn('key', self::KEYS)
                ->update(['show_in_menu' => false, 'updated_at' => now()]);
        }

        AdminAccess::flush();
    }

    public function down(): void
    {
        if (Schema::hasTable('admin_modules')) {
            DB::table('admin_modules')
                ->whereIn('key', self::KEYS)
                ->update(['show_in_menu' => true, 'updated_at' => now()]);
        }

        AdminAccess::flush();
    }
};
