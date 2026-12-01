<?php

return [
    'enabled' => env('MERCADOPAGO_ENABLED', false),
    // Independent kill switch: existing webhooks and reconciliation remain available.
    'checkout_enabled' => env('MERCADOPAGO_CHECKOUT_ENABLED', false),
    'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
    'public_key' => env('MERCADOPAGO_PUBLIC_KEY'),
    // Required explicitly because token prefixes alone do not establish the environment.
    'credential_type' => env('MERCADOPAGO_CREDENTIAL_TYPE'),
    'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
    'environment' => env('MERCADOPAGO_ENVIRONMENT', 'sandbox'),
    'site_id' => env('MERCADOPAGO_SITE_ID'),
    'account_id' => env('MERCADOPAGO_ACCOUNT_ID'),
    'back_url' => env('MERCADOPAGO_BACK_URL'),
    'statement_descriptor' => env('MERCADOPAGO_STATEMENT_DESCRIPTOR', 'ACERCA'),
    'item_category_id' => env('MERCADOPAGO_ITEM_CATEGORY_ID', 'services'),
    'sandbox_payer_email' => env('MERCADOPAGO_SANDBOX_PAYER_EMAIL'),
    'sandbox_organization_ids' => array_values(array_filter(array_map('trim', explode(',', env('MERCADOPAGO_SANDBOX_ORGANIZATION_IDS', ''))))),
    // Deprecated compatibility input. Production checkout authorization now uses
    // the global kill switch plus each Organization's persisted block flag.
    'production_organization_ids' => array_values(array_filter(array_map('trim', explode(',', env('MERCADOPAGO_PRODUCTION_ORGANIZATION_IDS', ''))))),
    // A durable connection even when the application's default queue is sync.
    'queue_connection' => env('MERCADOPAGO_QUEUE_CONNECTION', 'billing_database'),
    'queue' => 'billing',
    'trial_days' => 30,
    // Temporary, code-only sandbox precheck for the controlled Organization 10 subscription attempt.
    'preapproval_diagnostic' => [
        'organization_id' => 10,
        'expected_payer_email' => 'test_payer_123456@testuser.com',
        'known_ids' => [
            'main_account' => '358936103',
            'test_seller' => '3719502128',
            'buyer1' => '3719394376',
            'api_buyer' => '3717764877',
        ],
    ],
];
