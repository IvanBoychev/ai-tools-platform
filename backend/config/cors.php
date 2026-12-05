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

    // Every route the SPA calls from the browser. Fortify's routes live outside `api/*`:
    // `two-factor-challenge` (login step 2) and `user/*` (password confirmation, 2FA setup).
    // Day 4 Stage 3b found them missing: the browser blocks the request, no backend test sees it.
    // `Tests\Feature\Http\CorsTest` walks the Fortify routes, so a new one cannot be forgotten.
    'paths' => ['api/*', 'sanctum/csrf-cookie', 'login', 'logout', 'two-factor-challenge', 'user/*'],

    'allowed_methods' => ['*'],

    // Only the SPA origin. Never '*': browsers reject a wildcard on credentialed requests.
    // If FRONTEND_URL is unset the list is empty, so cross-origin requests are blocked (fail closed).
    'allowed_origins' => array_filter([env('FRONTEND_URL')]),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['Retry-After'],

    'max_age' => 0,

    // Required for cookie-based SPA auth (sends Access-Control-Allow-Credentials: true).
    'supports_credentials' => true,

];
