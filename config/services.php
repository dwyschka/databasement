<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'adminer' => [
        'demo_username' => env('ADMINER_DEMO_USERNAME'),
        'demo_password' => env('ADMINER_DEMO_PASSWORD'),

        // Seconds an SSH tunnel opened for Adminer may live. Adminer keeps the
        // endpoint it logged in to, so a longer tunnel means fewer hiccups for
        // a long browsing session; the next request reopens it on the same port.
        'ssh_tunnel_ttl' => (int) env('ADMINER_SSH_TUNNEL_TTL', 14400),
    ],

    /*
    |--------------------------------------------------------------------------
    | OAuth Providers (Laravel Socialite)
    |--------------------------------------------------------------------------
    |
    | OAuth provider configs are dynamically registered from config/oauth.php
    | in AppServiceProvider::registerOAuthServicesConfig()
    |
    */

];
