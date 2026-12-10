<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // gcash or cod (cash on local delivery / pickup).
            $table->string('payment_method')->default('gcash')->after('payment_status')->index();
        });

        Schema::table('payments', function (Blueprint $table) {
            // What the customer reports when they upload a GCash screenshot.
            $table->string('proof_path')->nullable()->after('metadata');
            $table->decimal('proof_amount', 12, 2)->nullable()->after('proof_path');
            $table->date('proof_paid_on')->nullable()->after('proof_amount');
            $table->timestamp('proof_submitted_at')->nullable()->after('proof_paid_on');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['proof_path', 'proof_amount', 'proof_paid_on', 'proof_submitted_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['payment_method']);
            $table->dropColumn('payment_method');
        });
    }
};
