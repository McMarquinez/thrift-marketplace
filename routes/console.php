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

// Sends queued emails (drop alerts) using the same every-minute cron, so no
// separate always-on worker is needed on simple hosting.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping();

Artisan::command('photos:sizes {--all : Remake the copies of every photo, not just the ones missing them}', function (\App\Services\ProductPhotoService $photos) {
    $query = \App\Models\ProductImage::query();
    if (! $this->option('all')) {
        // Missing copies, or made before the 1000px square copy existed.
        $query->where(fn ($q) => $q->whereNull('sizes')->orWhere('sizes', 'not like', '%"square"%'));
    }

    $made = 0;
    $skipped = 0;
    // By id, so updating rows mid-loop never skips any.
    $query->lazyById()->each(function (\App\Models\ProductImage $image) use ($photos, &$made, &$skipped): void {
        $photos->makeSizes($image) ? $made++ : $skipped++;
    });

    $this->info("Made smaller copies for {$made} photo(s).".($skipped ? " Skipped {$skipped} (linked by URL or file missing)." : ''));
})->purpose('Make the small card and medium copies of product photos (run once after deploying)');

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
