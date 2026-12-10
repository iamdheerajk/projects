<?php

return [
    'enabled' => (bool) env('RAZORPAY_ENABLED', false),
    'mode' => env('RAZORPAY_MODE', 'test'),
    'key_id' => env('RAZORPAY_KEY_ID'),
    'key_secret' => env('RAZORPAY_KEY_SECRET'),
    'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    'currencies' => array_values(array_intersect(['INR', 'USD', 'EUR', 'GBP'], explode(',', strtoupper(str_replace(' ', '', env('RAZORPAY_CURRENCIES', 'INR')))))),
];
