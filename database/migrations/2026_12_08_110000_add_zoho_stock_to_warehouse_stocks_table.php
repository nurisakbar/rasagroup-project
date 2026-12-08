<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_stocks', function (Blueprint $table) {
            $table->decimal('zoho_stock', 15, 2)->nullable()->after('stock');
            $table->timestamp('zoho_synced_at')->nullable()->after('zoho_stock');
        });
    }

    public function down(): void
    {
        Schema::table('warehouse_stocks', function (Blueprint $table) {
            $table->dropColumn(['zoho_stock', 'zoho_synced_at']);
        });
    }
};
