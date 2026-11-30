<?php

return [

    /*
    | Initial store settings. Administrators change these in the Settings page;
    | the database value always wins over these defaults.
    */
    'settings' => [
        'store_name' => env('VSHOP_STORE_NAME', 'Vape Shop'),
        'store_address' => env('VSHOP_STORE_ADDRESS', ''),
        'store_phone' => env('VSHOP_STORE_PHONE', ''),
        'currency_code' => env('VSHOP_CURRENCY', 'USD'),
        // Set this to the legal minimum purchase age where the shop operates.
        'minimum_age' => (int) env('VSHOP_MINIMUM_AGE', 21),
        // Percentage added on top of the discounted subtotal (0 = no tax line).
        'tax_rate' => (float) env('VSHOP_TAX_RATE', 0),
        // Some jurisdictions prohibit discounting these products.
        'discounts_enabled' => (bool) env('VSHOP_DISCOUNTS_ENABLED', true),
        'receipt_footer' => 'Thank you for your purchase.',
        'expiry_warning_days' => 60,
    ],

    'id_types' => ['national_id', 'drivers_license', 'passport', 'other_government_id'],

    // Sample data for development only.
    'seed' => [
        'password' => env('SEED_DEFAULT_PASSWORD'),
        'demo' => (bool) env('SEED_DEMO_DATA', true),
        'history_days' => (int) env('SEED_HISTORY_DAYS', 180),
    ],

    'forecasting' => [
        // Below either threshold the system refuses to predict.
        'min_history_days' => 28,
        'min_sales_days' => 8,
        'max_history_days' => 365,
        'review_period_days' => 14,
        'default_lead_time_days' => 7,
        // z-score for the safety stock service level (1.65 is about 95%).
        'service_level_z' => 1.65,
        // Change between the last two 28-day windows that counts as a trend.
        'trend_threshold_percent' => 20,
        'trend_min_units' => 5,
    ],

];
