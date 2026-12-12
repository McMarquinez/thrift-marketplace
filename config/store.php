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

    'tagline' => env('STORE_TAGLINE', 'Steals worth keeping quiet about.'),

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

    // Rewards points. Each can be overridden from Admin -> Settings with the
    // matching key: loyalty_enabled, loyalty_points_per_100,
    // loyalty_point_value, loyalty_max_redeem_percent.
    'loyalty' => [
        'enabled' => env('STORE_LOYALTY_ENABLED', true),
        // Points earned for every PHP 100 paid for items (not shipping). Fractions
        // are kept to 2 decimals: PHP 150 at 1 point per 100 earns 1.5 points.
        'points_per_100' => env('STORE_LOYALTY_POINTS_PER_100', 1),
        // Peso value of one point when spent at checkout.
        'point_value' => env('STORE_LOYALTY_POINT_VALUE', 1),
        // Points can pay for at most this % of the items (after promotions).
        'max_redeem_percent' => env('STORE_LOYALTY_MAX_REDEEM_PERCENT', 50),
    ],

    'contact' => env('STORE_CONTACT', ''),

    // Business details shown in the footer and in the Privacy Policy and
    // Terms (the Internet Transactions Act asks online sellers to show them).
    // Override from Admin -> Settings: business_name, business_address,
    // store_email, return_window_days.
    'business_name' => env('STORE_BUSINESS_NAME', ''),
    'business_address' => env('STORE_BUSINESS_ADDRESS', ''),
    'email' => env('STORE_EMAIL', ''),
    // Days after delivery a buyer has to report a wrong, damaged or
    // not-as-described item.
    'return_window_days' => env('STORE_RETURN_WINDOW_DAYS', 3),
    // Date shown as "Last updated" on the Privacy Policy and Terms.
    'policies_updated' => '2026-12-10',

    // Contact Us messages one customer can send in 24 hours. 0 = no limit.
    // Admin → Settings key contact_daily_limit overrides it.
    // Sold-out items stay in the shop (marked "Sold") for this many days after
    // their last sale. 0 = keep them forever. Admin setting: sold_visible_days.
    'sold_visible_days' => env('STORE_SOLD_VISIBLE_DAYS', 14),

    'contact_daily_limit' => env('STORE_CONTACT_DAILY_LIMIT', 3),
];
