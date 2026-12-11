<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('admin_modules')->where('key', 'outlets')->where('name', 'OUTLET DAN RESELLER')->update(['name' => 'OUTLET DAN SUBDIST']);
    }

    public function down(): void
    {
        DB::table('admin_modules')->where('key', 'outlets')->where('name', 'OUTLET DAN SUBDIST')->update(['name' => 'OUTLET DAN RESELLER']);
    }
};
