<?php

/*
|--------------------------------------------------------------------------
| Storefront identity & defaults
|--------------------------------------------------------------------------
|
| Brand values live here so a rename is a one-line change in .env.
| Anything an admin should be able to change without a deploy can also be
| overridden from Admin → Settings using the matching key (see
| App\Support\Store for the list of keys).
|
*/

return [
    'name' => env('STORE_NAME', 'Findora'),

    'tagline' => env('STORE_TAGLINE', 'Brand-new creator samples, below retail.'),

    'short_mark' => env('STORE_MARK', 'F'),

    'order_prefix' => env('STORE_ORDER_PREFIX', 'FND'),

    'currency' => 'PHP',

    // Shown at checkout and on the home page. Admin can override with the
    // `free_delivery_areas` setting (one area per line or comma separated).
    'free_delivery_areas' => env('STORE_FREE_DELIVERY_AREAS', 'Within our subdivision and nearby streets'),

    // Where customers collect "pickup" orders. Override with `pickup_location`.
    'pickup_location' => env('STORE_PICKUP_LOCATION', 'Our home in the subdivision — we will message you the exact spot.'),

    // Cart "Add these too" strip only suggests items up to this price (0 = any
    // price). Override with the `addon_max_price` setting.
    'addon_max_price' => env('STORE_ADDON_MAX_PRICE', 500),

    'contact' => env('STORE_CONTACT', ''),
];
