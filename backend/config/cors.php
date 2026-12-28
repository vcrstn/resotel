<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => (static function (): array {
        $configured = env('CORS_ALLOWED_ORIGINS');
        if ($configured !== null && trim((string) $configured) !== '') {
            $raw = (string) $configured;
        } else {
            // Permit localhost dev origins by default only in local/testing environments.
            // Production deployments must explicitly configure CORS_ALLOWED_ORIGINS.
            $appEnv = (string) env('APP_ENV', 'production');
            $raw = in_array($appEnv, ['local', 'testing'], true)
                ? 'http://localhost:5173,http://127.0.0.1:5173,http://localhost:4173'
                : '';
        }

        return array_values(array_filter(array_map(
            static fn (string $origin): string => trim($origin),
            explode(',', $raw)
        )));
    })(),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['Retry-After'],

    'max_age' => 0,

    'supports_credentials' => false,

];
