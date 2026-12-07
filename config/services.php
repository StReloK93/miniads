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

    // Yo'lovchi/haydovchi e'lonlari bo'limi (Category::tripsCategoryId)
    'trips_category_id' => env('TRIPS_CATEGORY_ID'),

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'bot_name' => env('TELEGRAM_BOT_NAME'),
        // E'lonlar va admin postlari yuboriladigan kanallar (vergul bilan bir nechta)
        'channels' => array_values(array_filter(array_map('trim', explode(',', env('TELEGRAM_CHANNELS', '-1003997124291'))))),
        // Kanal postidagi "E'lon joylash" tugmasi uchun standart havola
        'mini_app_url' => env('TELEGRAM_MINI_APP_URL', 'https://t.me/NavoiyElonBot'),
        'admin_chat_id' => env('TELEGRAM_ADMIN_CHAT_ID') ?: env('TELEGRAM_CHANNEL'),
        // Botdagi /start xabarida: "e'lonlaringiz shu kanalga ham chiqadi"
        'channel_url' => env('TELEGRAM_CHANNEL_URL', 'https://t.me/navoiy_elonlaruz'),
        // Mini app sayti (bot tugmalari to'g'ridan-to'g'ri shu manzilni ochadi)
        'web_app_url' => rtrim((string) env('TELEGRAM_WEB_APP_URL', 'https://elonlar.ruzzifer.uz'), '/'),
        // Profildagi "Admin bilan bog'lanish" (username, @siz). Bo'sh bo'lsa tugma ko'rinmaydi
        'support_username' => ltrim((string) env('TELEGRAM_SUPPORT_USERNAME', ''), '@') ?: null,
    ],

    // E'lon importi uchun AI. Model aniq nom bilan yoziladi ("-latest" alias emas),
    // aks holda Google uni jimgina qimmatroq modelga almashtirib qo'yadi.
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'thinking_level' => env('GEMINI_THINKING_LEVEL', 'minimal'),
    ],

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
    ],

    // Bir kunda AI'ga sarflanadigan maksimal token (input + output). Oshsa, import keyingi kungacha to'xtaydi.
    'ai_daily_token_limit' => (int) env('AI_DAILY_TOKEN_LIMIT', 500000),

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
