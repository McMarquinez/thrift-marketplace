<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\StorefrontPasswordResetController;
use App\Http\Controllers\Auth\StorefrontSessionController;
use App\Http\Controllers\Auth\StorefrontUserRegistrationController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DropAlertController;
use App\Http\Controllers\MyOrdersController;
use App\Http\Controllers\OrderPaymentProofController;
use App\Http\Controllers\ProductPageController;
use App\Http\Controllers\StorefrontCheckoutController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('storefront.index');
})->name('storefront.home');

// Shareable product page (link previews for Messenger, Facebook, etc.)
Route::get('/p/{product:slug}', [ProductPageController::class, 'show'])->name('storefront.product');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [StorefrontSessionController::class, 'create'])->name('login');
    // Throttled per IP so passwords can't be guessed by brute force.
    Route::post('/login', [StorefrontSessionController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
    Route::get('/register', [StorefrontUserRegistrationController::class, 'create'])->name('register');
    Route::post('/register', [StorefrontUserRegistrationController::class, 'store'])->middleware('throttle:10,1')->name('register.store');

    Route::get('/forgot-password', [StorefrontPasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [StorefrontPasswordResetController::class, 'store'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [StorefrontPasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [StorefrontPasswordResetController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
});

Route::post('/logout', [StorefrontSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function (): void {
    Route::get('/cart', function () {
        return view('storefront.cart');
    })->name('storefront.cart');

    Route::post('/checkout', [StorefrontCheckoutController::class, 'store'])
        ->name('storefront.checkout');

    Route::post('/checkout/quote', [StorefrontCheckoutController::class, 'quote'])
        ->name('storefront.checkout.quote');

    Route::get('/rewards', function () {
        $user = auth()->user();
        $balance = $user->loyaltyBalance();

        return view('storefront.rewards', [
            'balance' => $balance,
            'worth' => app(\App\Services\LoyaltyService::class)->valueOf(max(0, $balance)),
            'transactions' => $user->loyaltyTransactions()->latest('id')->paginate(20),
        ]);
    })->name('storefront.rewards');

    Route::get('/account', [AccountController::class, 'show'])
        ->name('storefront.account');

    Route::get('/account/orders', [MyOrdersController::class, 'index'])
        ->name('storefront.my-orders');

    Route::post('/account/orders/{orderNumber}/cancel', [MyOrdersController::class, 'cancel'])
        ->middleware('throttle:10,1')
        ->name('storefront.orders.cancel');

    // My orders used to live here; keep old links and bookmarks working.
    Route::permanentRedirect('/my-orders', '/account/orders');

    Route::get('/order-confirmation', [OrderPaymentProofController::class, 'show'])
        ->name('storefront.confirmation');

    Route::post('/orders/{orderNumber}/payment-proof', [OrderPaymentProofController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('storefront.payment-proof');
});

Route::view('/privacy', 'storefront.privacy')->name('storefront.privacy');

// "Notify me for the next drop"
Route::post('/drop-alerts', [DropAlertController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('drop-alerts.store');
Route::get('/drop-alerts/unsubscribe/{token}', [DropAlertController::class, 'unsubscribeForm'])->name('drop-alerts.unsubscribe');
// No CSRF check here (see bootstrap/app.php): mail apps send one-click unsubscribes as a plain POST.
Route::post('/drop-alerts/unsubscribe/{token}', [DropAlertController::class, 'unsubscribe'])->name('drop-alerts.unsubscribe.confirm');
Route::post('/drop-alerts/resubscribe/{token}', [DropAlertController::class, 'resubscribe'])->name('drop-alerts.resubscribe');
Route::view('/terms', 'storefront.terms')->name('storefront.terms');

Route::get('/track-order', function () {
    return view('storefront.track-order');
})->name('storefront.track');

// Contact Us is for logged-in customers only; guests are sent to log in first.
Route::middleware('auth')->group(function (): void {
    Route::get('/contact', [ContactController::class, 'create'])->name('storefront.contact');
    Route::post('/contact', [ContactController::class, 'store'])
        ->middleware('throttle:5,10')
        ->name('storefront.contact.store');
});
