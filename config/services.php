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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Social platforms
    |--------------------------------------------------------------------------
    |
    | Credentials used by Laravel Socialite for the OAuth handshake and by
    | the publishing providers for direct API calls.
    |
    */

    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI'),
        'graph_version' => env('FACEBOOK_GRAPH_VERSION', 'v21.0'),
        /*
         * Only the permissions this integration actually uses. Override with
         * FACEBOOK_SCOPES (comma separated) if Meta requires extra ones.
         */
        'scopes' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'FACEBOOK_SCOPES',
            'pages_show_list,pages_read_engagement,pages_manage_posts,read_insights',
        ))))),
    ],

    'linkedin' => [
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        'redirect' => env('LINKEDIN_REDIRECT_URI'),
        'redirect_company' => env('LINKEDIN_COMPANY_REDIRECT_URI'),
        /*
         * Company pages require the Community Management API product, which is
         * gated behind LinkedIn approval. Keep them hidden until it is granted.
         */
        'company_enabled' => env('LINKEDIN_COMPANY_ENABLED', false),
        'scopes' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'LINKEDIN_SCOPES',
            'openid,profile,w_member_social',
        ))))),
        /*
         * LinkedIn requires a version header in the YYYYMM form that is still
         * supported by the API (versions are retired after roughly one year).
         */
        'api_version' => env('LINKEDIN_API_VERSION', '202611'),
    ],

    'youtube' => [
        'client_id' => env('YOUTUBE_CLIENT_ID'),
        'client_secret' => env('YOUTUBE_CLIENT_SECRET'),
        'redirect' => env('YOUTUBE_REDIRECT_URI'),
        'scopes' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'YOUTUBE_SCOPES',
            'https://www.googleapis.com/auth/youtube.upload,https://www.googleapis.com/auth/youtube.readonly',
        ))))),
    ],

    'instagram' => [
        /*
         * Instagram Login (Business accounts), independent from Facebook Pages.
         * Keys come from the Instagram product in the Meta app dashboard.
         */
        'enabled' => env('INSTAGRAM_ENABLED', false),
        'client_id' => env('INSTAGRAM_APP_ID'),
        'client_secret' => env('INSTAGRAM_APP_SECRET'),
        'redirect' => env('INSTAGRAM_REDIRECT_URI'),
        'graph_base' => env('INSTAGRAM_GRAPH_BASE', 'https://graph.instagram.com'),
        'api_version' => env('INSTAGRAM_API_VERSION', 'v23.0'),
        'scopes' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'INSTAGRAM_SCOPES',
            'instagram_business_basic,instagram_business_content_publish,instagram_business_manage_insights',
        ))))),
    ],

    'threads' => [
        'client_id' => env('THREADS_CLIENT_ID'),
        'client_secret' => env('THREADS_CLIENT_SECRET'),
        'redirect' => env('THREADS_REDIRECT_URI'),
        'scopes' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'THREADS_SCOPES',
            'threads_basic,threads_content_publish,threads_manage_insights',
        ))))),
    ],

    'pinterest' => [
        'client_id' => env('PINTEREST_CLIENT_ID'),
        'client_secret' => env('PINTEREST_CLIENT_SECRET'),
        'redirect' => env('PINTEREST_REDIRECT_URI'),
        'scopes' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'PINTEREST_SCOPES',
            'boards:read,pins:read,pins:write',
        ))))),
    ],

    'tiktok' => [
        'client_key' => env('TIKTOK_CLIENT_KEY'),
        'client_secret' => env('TIKTOK_CLIENT_SECRET'),
        'redirect' => env('TIKTOK_REDIRECT_URI'),
        'privacy_level' => env('TIKTOK_PRIVACY_LEVEL', 'PUBLIC_TO_EVERYONE'),
        'scopes' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'TIKTOK_SCOPES',
            'user.info.basic,video.publish,video.upload',
        ))))),
    ],

];
