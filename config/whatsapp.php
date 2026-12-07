<?php

return [

    'url' => env('WA_GATEWAY_URL', env('WA_URL', 'http://localhost:50521')),

    'api_key' => env('WA_GATEWAY_KEY', env('WA_API_KEY', 'my-secret-key')),

    'laravel_api_key' => env('LARAVEL_API_KEY', 'my-api-key'),

    'registered_host' => env('VITE_HOST', parse_url(env('APP_URL', 'http://127.0.0.1'), PHP_URL_HOST) ?: '127.0.0.1'),

];
