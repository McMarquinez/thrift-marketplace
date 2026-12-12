<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Who closed the order (customer | shop | system) and why.
            $table->string('cancelled_by', 20)->nullable()->after('cancelled_at');
            $table->string('cancel_reason', 500)->nullable()->after('cancelled_by');
        });

        // Points can be fractional (₱150 at 1 point per ₱100 earns 1.5 points).
        Schema::table('loyalty_transactions', function (Blueprint $table) {
            $table->decimal('points', 12, 2)->change();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('points_redeemed', 12, 2)->default(0)->change();
            $table->decimal('points_earned', 12, 2)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('points_redeemed')->default(0)->change();
            $table->unsignedInteger('points_earned')->default(0)->change();
        });

        Schema::table('loyalty_transactions', function (Blueprint $table) {
            $table->integer('points')->change();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['cancelled_by', 'cancel_reason']);
        });
    }
};
