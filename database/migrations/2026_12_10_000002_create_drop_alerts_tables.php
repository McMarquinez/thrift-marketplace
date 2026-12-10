<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // People who asked to hear about new drops.
        Schema::create('drop_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('phone', 40)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Where they signed up: home, sold, reserved, account.
            $table->string('source', 30)->default('home');
            // The sold item that made them sign up, if any.
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            // Secret for the unsubscribe link in every email.
            $table->string('token', 64)->unique();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamp('last_alerted_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index('unsubscribed_at');
        });

        // Each "new drop" announcement sent from the admin.
        Schema::create('drop_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('subject');
            $table->text('message')->nullable();
            $table->json('product_ids')->nullable();
            $table->unsignedInteger('recipients')->default(0);
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drop_alerts');
        Schema::dropIfExists('drop_subscribers');
    }
};
