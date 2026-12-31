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

    'instagram' => [
        'app_id' => env('INSTAGRAM_APP_ID'),
        'app_secret' => env('INSTAGRAM_APP_SECRET'),
        // Meta → Instagram → «Настройка API с использованием входа через Instagram»
        // выдаёт отдельную пару ключей, она не совпадает с ID приложения Facebook.
        'login_app_id' => env('INSTAGRAM_LOGIN_APP_ID'),
        'login_app_secret' => env('INSTAGRAM_LOGIN_APP_SECRET'),
    ],

    'meta' => [
        'graph_version' => env('META_GRAPH_VERSION', 'v21.0'),
        'webhook_verify_token' => env('META_WEBHOOK_VERIFY_TOKEN', 'crm-ulan-meta-webhook'),
        'oauth_provider' => env('META_OAUTH_PROVIDER', 'instagram'),
        'oauth_scopes' => env(
            'META_OAUTH_SCOPES',
            'public_profile,pages_show_list,pages_read_engagement,pages_manage_metadata,pages_messaging,instagram_basic,instagram_manage_messages,instagram_manage_comments',
        ),
        'oauth_scopes_instagram' => env(
            'META_OAUTH_SCOPES_INSTAGRAM',
            'public_profile,pages_show_list,pages_read_engagement,pages_manage_metadata,pages_messaging,instagram_basic,instagram_manage_messages,instagram_manage_comments',
        ),
        'oauth_scopes_facebook' => env(
            'META_OAUTH_SCOPES_FACEBOOK',
            'public_profile,pages_show_list,pages_read_engagement,pages_manage_metadata,pages_messaging',
        ),
        'oauth_scopes_instagram_login' => env(
            'META_OAUTH_SCOPES_INSTAGRAM_LOGIN',
            'instagram_business_basic,instagram_business_manage_messages,instagram_business_manage_comments',
        ),
        'oauth_redirect_uri' => env('META_OAUTH_REDIRECT_URI'),
    ],

    'whatsapp' => [
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'embedded_signup_config_id' => env('WHATSAPP_EMBEDDED_SIGNUP_CONFIG_ID'),
        'graph_version' => env('META_GRAPH_VERSION', 'v25.0'),
    ],

    'wappi' => [
        'base_url' => env('WAPPI_BASE_URL', 'https://wappi.pro'),
        'timeout' => (int) env('WAPPI_TIMEOUT', 60),
    ],

    'wappi_erfox' => [
        'base_url' => env('WAPPI_ERFOX_BASE_URL', 'https://wappi.erfox.kg'),
        'timeout' => (int) env('WAPPI_ERFOX_TIMEOUT', 20),
    ],

    'telegram' => [
        'timeout' => (int) env('TELEGRAM_TIMEOUT', 60),
        // 1) Manager Mini App + messenger notifications (@crmErlanPro_bot)
        'manager_bot_token' => env('TELEGRAM_MANAGER_BOT_TOKEN'),
        'manager_bot_username' => env('TELEGRAM_MANAGER_BOT_USERNAME'),
        'manager_webhook_secret' => env('TELEGRAM_MANAGER_WEBHOOK_SECRET'),
        'manager_webapp_url' => env('TELEGRAM_MANAGER_WEBAPP_URL'),
        // 2) News bot for rule updates (@crmerlanpronews_bot) → channel/group
        'news_bot_token' => env('TELEGRAM_NEWS_BOT_TOKEN'),
        'news_bot_username' => env('TELEGRAM_NEWS_BOT_USERNAME'),
        'announcement_chat_id' => env('TELEGRAM_ANNOUNCEMENT_CHAT_ID'),
        'news_group_url' => env('TELEGRAM_NEWS_GROUP_URL', 'https://t.me/+XAExfDN7j8Q1NWRi'),
        // 3) Support bot (@ErlanProtask_bot) → forwards client messages to owner
        'support_bot_token' => env('TELEGRAM_SUPPORT_BOT_TOKEN'),
        'support_bot_username' => env('TELEGRAM_SUPPORT_BOT_USERNAME'),
        'support_webhook_secret' => env('TELEGRAM_SUPPORT_WEBHOOK_SECRET'),
        'support_owner_chat_id' => env('TELEGRAM_SUPPORT_OWNER_CHAT_ID'),
        'support_webapp_url' => env('TELEGRAM_SUPPORT_WEBAPP_URL'),
        // Comma-separated Telegram usernames of site developers (without @)
        'support_programmer_usernames' => env('TELEGRAM_SUPPORT_PROGRAMMER_USERNAMES', ''),
    ],

    'openai' => [
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
        'timeout' => (int) env('OPENAI_TIMEOUT', 30),
    ],

    'fcm' => [
        // Firebase Console → Project settings → Service accounts → Generate new private key
        // Put JSON on server (not in git), e.g. storage/app/firebase-credentials.json
        'credentials' => env('FCM_CREDENTIALS', 'storage/app/firebase-credentials.json'),
    ],

    'webpush' => [
        'subject' => env('VAPID_SUBJECT', 'https://crm.erlanpro.kg'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_REDIRECT_URI'),
        // Google Cloud → APIs & Services → Credentials → OAuth 2.0 Client
        // Enable "People API". Redirect URI example:
        // https://crm.erlanpro.kg/integrations/google/oauth/callback
        'scopes' => env(
            'GOOGLE_OAUTH_SCOPES',
            'https://www.googleapis.com/auth/contacts https://www.googleapis.com/auth/userinfo.email',
        ),
        'timeout' => (int) env('GOOGLE_TIMEOUT', 20),
    ],

];
