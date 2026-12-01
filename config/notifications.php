<?php

return [
    'web_push' => ['enabled'=>(bool)env('WEB_PUSH_ENABLED',false),'transport'=>'simulated','subscription_days'=>30],
    'email_enabled' => (bool) env('NOTIFICATIONS_EMAIL_ENABLED', false),
    'internal_enabled' => (bool) env('NOTIFICATIONS_INTERNAL_ENABLED', false),
    'queue_connection' => env('NOTIFICATIONS_QUEUE_CONNECTION', 'database'),
    'queue' => 'notifications',
    'telegram' => [
        'enabled' => (bool) env('TELEGRAM_ENABLED', false),
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
        'allowed_chat_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('TELEGRAM_ALLOWED_CHAT_IDS', ''))))),
        'connect_timeout' => (int) env('TELEGRAM_CONNECT_TIMEOUT', 3),
        'timeout' => (int) env('TELEGRAM_TIMEOUT', 10),
        'per_minute' => (int) env('TELEGRAM_PER_MINUTE', 5),
        'cache_store' => env('TELEGRAM_CACHE_STORE'),
    ],
];
