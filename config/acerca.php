<?php

return [
    // Commercial site identity is independent of Laravel APP_ENV.
    'site_mode' => env('ACERCA_SITE_MODE', 'production'),
    'demo' => [
        'allow_public_registration' => env('DEMO_ALLOW_PUBLIC_REGISTRATION', false),
        'allow_payment_tests' => env('DEMO_ALLOW_PAYMENT_TESTS', false),
    ],
    'admin_build_marker' => [
        // Manual release marker: change both per release and rebuild config cache on deployment.
        'color' => '#4338CA',
        'emoji' => '🧬',
    ],
    'checkout_reconciliation' => [
        'enabled' => true,
        'min_age_minutes' => 5,
        'max_age_days' => 7,
        'batch_size' => 25,
    ],
    'billing_grace_days' => 10,
    'admin_password' => env('ACERCA_ADMIN_PASSWORD'),
    'activation_hours' => 48,
    'inactive_client_days' => 30,
    'timezone' => 'America/Mexico_City',
    'booking_horizon_days' => 60,
    'minimum_booking_notice_minutes' => 60,
    'booking_slot_interval_minutes' => 15,
];
