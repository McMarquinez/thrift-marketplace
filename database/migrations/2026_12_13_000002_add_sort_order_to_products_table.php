<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The admin's own shop order (lower comes first). Existing products start
     * newest first, which is how the shop listed them until now.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->integer('sort_order')->default(0)->after('brand_id')->index();
        });

        $position = 0;
        DB::table('products')->orderByDesc('id')->pluck('id')
            ->each(function ($id) use (&$position): void {
                DB::table('products')->where('id', $id)->update(['sort_order' => ++$position]);
            });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['sort_order']);
            $table->dropColumn('sort_order');
        });
    }
};
