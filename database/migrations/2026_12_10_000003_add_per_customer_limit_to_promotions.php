<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            // How many orders one customer may use it on. Null = no limit.
            $table->unsignedInteger('per_customer_limit')->nullable()->after('usage_limit');
        });

        // Existing promo codes become once per customer; automatic promotions stay unlimited.
        DB::table('promotions')->whereNotNull('code')->update(['per_customer_limit' => 1]);
    }

    public function down(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->dropColumn('per_customer_limit');
        });
    }
};
