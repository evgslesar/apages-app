<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'tailwind' => [
        'node' => env('TAILWIND_NODE_BINARY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Host Routing
    |--------------------------------------------------------------------------
    |
    | Hosts listed here serve the Filament panel, the Keitaro render endpoint
    | and the rest of the application. Every other host is treated as a parked
    | landing domain and can only reach that landing, its chunks, the lead
    | endpoint and the thanks page.
    |
    | Localhost entries are always present so local development and the test
    | suite keep working when ADMIN_HOSTS names only the production panel.
    |
    */

    'app_routing' => [
        'admin_hosts' => array_values(array_unique(array_filter(array_map(
            static fn (string $host): string => strtolower(trim($host)),
            [
                'localhost',
                '127.0.0.1',
                '::1',
                (string) (parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: ''),
                ...explode(',', (string) env('ADMIN_HOSTS', '')),
            ],
        )))),

        /*
        | Absolute prefix for landing images when the page is rendered off a
        | foreign origin (Keitaro). Point it at a CDN to keep serving media
        | from the platform host. Parked domains always get relative URLs.
        */
        'media_base' => env('LANDING_MEDIA_BASE'),
    ],

    'keitaro' => [
        'render_token' => env('KEITARO_RENDER_TOKEN'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
