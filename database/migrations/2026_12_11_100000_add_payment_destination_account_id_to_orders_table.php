<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Rekening distributor yang dipilih pembeli saat checkout (metode distributor_transfer).
            $table->string('payment_destination_account_id', 36)->nullable()->after('payment_destination_account');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('payment_destination_account_id');
        });
    }
};
