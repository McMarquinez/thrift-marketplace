<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\User;
use App\Services\InventoryService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('orders:expire-pending', function (InventoryService $inventoryService) {
    $count = $inventoryService->expirePendingOrders();

    $this->info("Expired {$count} pending order(s).");
})->purpose('Expire pending-payment orders whose reservation window elapsed');

Schedule::command('orders:expire-pending')->everyMinute();

Artisan::command('admin:grant {email} {--revoke : Remove admin access instead}', function (string $email) {
    $user = User::query()->where('email', $email)->first();

    if (! $user) {
        $this->error("No account found for {$email}. Sign up on the storefront first, then run this again.");

        return 1;
    }

    $user->forceFill(['is_admin' => ! $this->option('revoke')])->save();

    $this->info($this->option('revoke')
        ? "Removed admin access from {$email}."
        : "{$email} can now log in at /admin.");

    return 0;
})->purpose('Grant (or with --revoke, remove) admin panel access for an account');

Artisan::command('admin:list', function () {
    $admins = User::query()->where('is_admin', true)->orderBy('email')->get(['name', 'email']);

    if ($admins->isEmpty()) {
        $this->warn('No admins yet. Run: php artisan admin:grant you@example.com');

        return;
    }

    $this->table(['Name', 'Email'], $admins->toArray());
})->purpose('List accounts with admin panel access');
