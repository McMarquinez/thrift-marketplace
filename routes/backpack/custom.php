<?php

use Illuminate\Support\Facades\Route;

// --------------------------
// Custom Backpack Routes
// --------------------------
// This route file is loaded automatically by Backpack\CRUD.
// Routes you generate using Backpack\Generators will be placed here.

Route::group([
    'prefix' => config('backpack.base.route_prefix', 'admin'),
    'middleware' => array_merge(
        (array) config('backpack.base.web_middleware', 'web'),
        (array) config('backpack.base.middleware_key', 'admin')
    ),
    'namespace' => 'App\Http\Controllers\Admin',
], function () { // custom admin routes
    Route::crud('category', 'CategoryCrudController');
    Route::crud('brand', 'BrandCrudController');
    Route::crud('product', 'ProductCrudController');
    Route::crud('customer', 'CustomerCrudController');
    Route::crud('contact-message', 'ContactMessageCrudController');
    Route::crud('order', 'OrderCrudController');
    Route::post('order/{id}/mark-paid', 'OrderCrudController@markPaid')->name('admin.order.markPaid');
    Route::post('order/{id}/advance', 'OrderCrudController@advance')->name('admin.order.advance');
    Route::post('order/{id}/cancel', 'OrderCrudController@cancel')->name('admin.order.cancel');
    Route::get('process-orders', 'ProcessOrdersController@index')->name('admin.process-orders');
    Route::post('process-orders/advance', 'ProcessOrdersController@advance')->name('admin.process-orders.advance');
    Route::crud('payment', 'PaymentCrudController');
    Route::crud('promotion', 'PromotionCrudController');
    Route::crud('loyalty-transaction', 'LoyaltyTransactionCrudController');
    Route::crud('shipment', 'ShipmentCrudController');
    Route::crud('setting', 'SettingCrudController');
}); // this should be the absolute last line of this file

/**
 * DO NOT ADD ANYTHING HERE.
 */
