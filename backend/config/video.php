<?php

return [
    'endpoint' => env('VIDEO_R2_ENDPOINT'),
    'bucket' => env('VIDEO_R2_BUCKET'),
    'key' => env('VIDEO_R2_KEY'),
    'secret' => env('VIDEO_R2_SECRET'),
    'edge' => env('VIDEO_EDGE_URL'),
    'signing_key' => env('VIDEO_SIGNING_KEY'),
    'upload_bytes' => (int) env('VIDEO_UPLOAD_MAX_BYTES', 1073741824),
    'worker_enabled' => (bool) env('VIDEO_WORKER_ENABLED', false),
    'scratch' => env('VIDEO_WORKER_SCRATCH'),
];
