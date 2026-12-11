<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $columns = [
        'zoho_salesorder_number', 'zoho_invoice_number', 'zoho_payment_number',
        'zoho_package_number', 'zoho_shipment_number',
    ];

    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            foreach ($this->columns as $col) {
                $table->string($col)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn($this->columns);
        });
    }
};
