<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drop alerts are email only. Mobile numbers are never collected for them,
 * so any that were stored are removed along with the column.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('drop_subscribers', 'phone')) {
            Schema::table('drop_subscribers', function (Blueprint $table) {
                $table->dropColumn('phone');
            });
        }
    }

    public function down(): void
    {
        // Intentionally not restored: drop alerts never use mobile numbers.
    }
};
