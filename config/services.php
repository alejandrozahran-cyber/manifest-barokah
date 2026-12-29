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

    // AI pembuat paket: fallback Gemini -> Groq -> OpenRouter (kunci hanya di .env).
    'ai' => [
        'gemini_key' => env('GEMINI_API_KEY'),
        'gemini_keys' => env('GEMINI_API_KEYS'),
        'gemini_image_model' => env('GEMINI_IMAGE_MODEL', 'gemini-2.5-flash-image'),
        'gemini_model' => env('GEMINI_MODEL', 'gemini-flash-latest'),
        'groq_key' => env('GROQ_API_KEY'),
        'groq_keys' => env('GROQ_API_KEYS'),
        'groq_model' => env('GROQ_MODEL', 'llama-3.3-70b-versatile'),
        'openrouter_key' => env('OPENROUTER_API_KEY'),
        'openrouter_keys' => env('OPENROUTER_API_KEYS'),
        'openrouter_model' => env('OPENROUTER_MODEL', 'meta-llama/llama-3.3-70b-instruct:free'),
        // Kuota harian AI per user + deadline total satu request AI
        // (detik) supaya rotasi banyak key/provider tidak melewati
        // batas waktu eksekusi Hostinger.
        'daily_chat_quota' => (int) env('AI_DAILY_CHAT_QUOTA', 200),
        'daily_image_quota' => (int) env('AI_DAILY_IMAGE_QUOTA', 50),
        'deadline_seconds' => (int) env('AI_DEADLINE_SECONDS', 55),
        'image_deadline_seconds' => (int) env('AI_IMAGE_DEADLINE_SECONDS', 85),
    ],

    // Push SOS darurat FCM HTTP v1 (aplikasi Flutter). File JSON
    // service account hanya di server, di luar public_html, dan
    // tidak pernah masuk repo. Kosong = push mati, SOS tetap
    // jalan lewat polling/banner. Lihat app/Services/FcmService.
    'fcm' => [
        'project_id' => env('FCM_PROJECT_ID'),
        'credentials_path' => env('FCM_CREDENTIALS_PATH'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
