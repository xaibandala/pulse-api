<?php

use Laravel\Sanctum\Sanctum;

$defaultStatefulDomains = implode(',', [
    'localhost',
    'localhost:3000',
    'localhost:5173',
    'localhost:5174',
    'localhost:8080',
    '127.0.0.1',
    '127.0.0.1:5173',
    '127.0.0.1:5174',
    '127.0.0.1:8000',
    '127.0.0.1:8080',
    '::1',
    Sanctum::currentApplicationUrlWithPort(),
]);

return [
    'stateful' => array_filter(array_map(
        'trim',
        explode(',', env('SANCTUM_STATEFUL_DOMAINS', $defaultStatefulDomains)),
    )),
    'guard' => ['web'],
];
