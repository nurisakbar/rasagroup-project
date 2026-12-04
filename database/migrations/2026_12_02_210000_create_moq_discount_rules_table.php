<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel aturan diskon dinamis berdasarkan tipe customer (Reseller, Subdist, Outlet Distributor, Outlet Hub),
 * minimal karton (MOQ), dan persentase diskon per brand & grup kategori.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moq_discount_rules', function (Blueprint $table) {
            $table->id();
            $table->string('customer_type', 32); // reseller, subdist, outlet_distributor, outlet_hub
            $table->unsignedInteger('min_cartons')->default(0);
            $table->decimal('dripp_syrup_sauce_percent', 5, 2)->default(0);
            $table->decimal('dripp_others_percent', 5, 2)->default(0);
            $table->decimal('multibev_syrup_percent', 5, 2)->default(0);
            $table->decimal('multibev_others_percent', 5, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['customer_type', 'min_cartons'], 'moq_discount_rules_type_min_unique');
            $table->index(['customer_type', 'is_active', 'min_cartons'], 'moq_discount_rules_lookup_idx');
        });

        $now = now();
        $defaults = [
            // Reseller (tanpa MOQ)
            [
                'customer_type' => 'reseller',
                'min_cartons' => 0,
                'dripp_syrup_sauce_percent' => 15.00,
                'dripp_others_percent' => 8.00,
                'multibev_syrup_percent' => 10.00,
                'multibev_others_percent' => 7.00,
            ],
            // Subdist (> 50 karton => minimal 51 karton)
            [
                'customer_type' => 'subdist',
                'min_cartons' => 51,
                'dripp_syrup_sauce_percent' => 15.00,
                'dripp_others_percent' => 8.00,
                'multibev_syrup_percent' => 10.00,
                'multibev_others_percent' => 7.00,
            ],
            // Outlet dari Distributor
            [
                'customer_type' => 'outlet_distributor',
                'min_cartons' => 1,
                'dripp_syrup_sauce_percent' => 2.50,
                'dripp_others_percent' => 2.00,
                'multibev_syrup_percent' => 2.50,
                'multibev_others_percent' => 2.00,
            ],
            [
                'customer_type' => 'outlet_distributor',
                'min_cartons' => 3,
                'dripp_syrup_sauce_percent' => 5.00,
                'dripp_others_percent' => 4.00,
                'multibev_syrup_percent' => 5.00,
                'multibev_others_percent' => 4.00,
            ],
            [
                'customer_type' => 'outlet_distributor',
                'min_cartons' => 9,
                'dripp_syrup_sauce_percent' => 7.50,
                'dripp_others_percent' => 5.00,
                'multibev_syrup_percent' => 7.50,
                'multibev_others_percent' => 5.00,
            ],
            [
                'customer_type' => 'outlet_distributor',
                'min_cartons' => 19,
                'dripp_syrup_sauce_percent' => 10.00,
                'dripp_others_percent' => 6.00,
                'multibev_syrup_percent' => 10.00,
                'multibev_others_percent' => 6.00,
            ],
            // Outlet Hub
            [
                'customer_type' => 'outlet_hub',
                'min_cartons' => 1,
                'dripp_syrup_sauce_percent' => 2.50,
                'dripp_others_percent' => 2.00,
                'multibev_syrup_percent' => 2.50,
                'multibev_others_percent' => 2.00,
            ],
            [
                'customer_type' => 'outlet_hub',
                'min_cartons' => 3,
                'dripp_syrup_sauce_percent' => 5.00,
                'dripp_others_percent' => 4.00,
                'multibev_syrup_percent' => 5.00,
                'multibev_others_percent' => 4.00,
            ],
            [
                'customer_type' => 'outlet_hub',
                'min_cartons' => 9,
                'dripp_syrup_sauce_percent' => 7.50,
                'dripp_others_percent' => 5.00,
                'multibev_syrup_percent' => 7.50,
                'multibev_others_percent' => 5.00,
            ],
            [
                'customer_type' => 'outlet_hub',
                'min_cartons' => 19,
                'dripp_syrup_sauce_percent' => 10.00,
                'dripp_others_percent' => 6.00,
                'multibev_syrup_percent' => 10.00,
                'multibev_others_percent' => 6.00,
            ],
        ];

        foreach ($defaults as &$row) {
            $row['is_active'] = true;
            $row['created_at'] = $now;
            $row['updated_at'] = $now;
        }

        DB::table('moq_discount_rules')->insert($defaults);
    }

    public function down(): void
    {
        Schema::dropIfExists('moq_discount_rules');
    }
};
