<?php

use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Middleware\VerifyPaymentSecret;
use Illuminate\Support\Facades\Route;

Route::get('/products', [CatalogController::class, 'products']);
// Before the slug route so "add-ons" is not read as a product slug.
Route::get('/products/add-ons', [CatalogController::class, 'addOns']);
Route::get('/products/{product:slug}', [CatalogController::class, 'showProduct']);
Route::get('/categories', [CatalogController::class, 'categories']);
Route::get('/brands', [CatalogController::class, 'brands']);

// Orders are placed only by signed-in customers through POST /checkout (routes/web.php).
// Marking an order paid is only for a trusted payment provider holding the shared secret.
Route::post('/orders/{orderNumber}/payment', [OrderController::class, 'payment'])->middleware(VerifyPaymentSecret::class);
// Order number + email look-up for the public Track order page. Throttled so
// nobody can guess their way through other customers' orders.
Route::post('/orders/track', [OrderController::class, 'track'])->middleware('throttle:10,1');
Route::post('/payments/webhook', PaymentWebhookController::class)->middleware(VerifyPaymentSecret::class);
