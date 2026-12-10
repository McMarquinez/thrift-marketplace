<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_images', function (Blueprint $table) {
            // Smaller copies made from the photo, e.g. {"card": "...", "medium": "..."}.
            $table->json('sizes')->nullable()->after('path');
            // Square frame for the card copy, as fractions of the photo's width and height: {"x","y","w","h"}.
            $table->json('crop')->nullable()->after('sizes');
        });
    }

    public function down(): void
    {
        Schema::table('product_images', function (Blueprint $table) {
            $table->dropColumn(['sizes', 'crop']);
        });
    }
};
