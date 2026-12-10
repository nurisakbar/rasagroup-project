<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('distributor_forecasts', function (Blueprint $table) {
            $table->timestamp('wms_sent_at')->nullable();
            $table->string('wms_status', 10)->nullable();
            $table->text('wms_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('distributor_forecasts', function (Blueprint $table) {
            $table->dropColumn(['wms_sent_at', 'wms_status', 'wms_error']);
        });
    }
};
