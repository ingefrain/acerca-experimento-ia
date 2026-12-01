<?php

return [
    'demo_requests' => [
        'enabled' => (bool) env('ACERCA_LOYALTY_DEMO_REQUESTS', false),
        // Explicit organization:customer pairs, provisioned only in the experimental .env.
        'customers' => env('ACERCA_LOYALTY_DEMO_CUSTOMERS', ''),
    ],
];
