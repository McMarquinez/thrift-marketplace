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
    Route::get('product/export', 'ProductImportController@export')->name('admin.product.export');
    Route::get('product/import/template', 'ProductImportController@template')->name('admin.product.import.template');
    Route::get('product/import', 'ProductImportController@create')->name('admin.product.import');
    Route::post('product/import', 'ProductImportController@preview')->name('admin.product.import.preview');
    Route::post('product/import/confirm', 'ProductImportController@confirm')->name('admin.product.import.confirm');
    Route::post('product/import/cancel', 'ProductImportController@cancel')->name('admin.product.import.cancel');
    Route::get('product/arrange', 'ProductArrangeController@index')->name('admin.product.arrange');
    Route::post('product/arrange', 'ProductArrangeController@save')->name('admin.product.arrange.save');
    Route::crud('product', 'ProductCrudController');
    Route::crud('customer', 'CustomerCrudController');
    Route::crud('contact-message', 'ContactMessageCrudController');
    Route::crud('order', 'OrderCrudController');
    Route::post('order/{id}/mark-paid', 'OrderCrudController@markPaid')->name('admin.order.markPaid');
    Route::post('order/{id}/advance', 'OrderCrudController@advance')->name('admin.order.advance');
    Route::post('order/{id}/cancel', 'OrderCrudController@cancel')->name('admin.order.cancel');
    Route::post('order/{id}/shipment', 'OrderCrudController@saveShipment')->name('admin.order.shipment');
    Route::get('process-orders', 'ProcessOrdersController@index')->name('admin.process-orders');
    Route::post('process-orders/advance', 'ProcessOrdersController@advance')->name('admin.process-orders.advance');
    Route::get('order/{id}/receipt', 'ProcessOrdersController@receipt')->whereNumber('id')->name('admin.order.receipt');
    Route::crud('payment', 'PaymentCrudController');
    Route::get('payment-settings', 'PaymentSettingsController@edit')->name('admin.payment-settings');
    Route::post('payment-settings', 'PaymentSettingsController@update')->name('admin.payment-settings.update');
    Route::get('payment/{id}/proof', 'PaymentSettingsController@proof')->name('admin.payment.proof');
    Route::crud('promotion', 'PromotionCrudController');
    Route::get('drop-subscriber/export', 'DropSubscriberCrudController@export')->name('admin.drop-subscriber.export');
    Route::crud('drop-subscriber', 'DropSubscriberCrudController');
    Route::get('drop-alert/create', 'DropAlertController@create')->name('admin.drop-alert.create');
    Route::post('drop-alert', 'DropAlertController@store')->name('admin.drop-alert.store');
    Route::crud('loyalty-transaction', 'LoyaltyTransactionCrudController');
    Route::crud('shipment', 'ShipmentCrudController');
    Route::crud('setting', 'SettingCrudController');
}); // this should be the absolute last line of this file

/**
 * DO NOT ADD ANYTHING HERE.
 */
