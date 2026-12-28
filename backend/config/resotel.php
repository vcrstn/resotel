<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Token Lifetimes
    |--------------------------------------------------------------------------
    |
    | Default and "remember me" Sanctum personal access token TTLs (in minutes).
    |
    */

    'auth' => [
        'default_token_ttl_minutes' => (int) env('RESOTEL_AUTH_TOKEN_TTL_MINUTES', 1440), // 24 hours
        'remember_token_ttl_minutes' => (int) env('RESOTEL_AUTH_REMEMBER_TTL_MINUTES', 43200), // 30 days
        'inactivity_timeout_minutes' => (int) env('RESOTEL_AUTH_INACTIVITY_TIMEOUT_MINUTES', 120), // 2 hours
        'frontend_url' => rtrim((string) env('FRONTEND_URL', env('APP_URL', 'http://localhost:5173')), '/'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Initial Admin Seeder Configuration
    |--------------------------------------------------------------------------
    |
    | Credentials are sourced from environment variables (never hardcoded here)
    | so secrets are never committed to version control.
    |
    */

    'admin' => [
        'name' => env('RESOTEL_ADMIN_NAME', 'Admin User'),
        'email' => env('RESOTEL_ADMIN_EMAIL', 'admin@resotel.hotel'),
        'password' => env('RESOTEL_ADMIN_PASSWORD'),
    ],

];
