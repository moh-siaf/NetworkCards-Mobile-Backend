<?php

return [
    'mock_enabled' => (bool) env('PAYMENT_MOCK_ENABLED', false),
    // Configure each provider's webhook secret in .env; never expose it to Flutter.
    'providers' => [
        'generic' => [
            'webhook_secret' => env('PAYMENT_GENERIC_WEBHOOK_SECRET'),
        ],
    ],
];
