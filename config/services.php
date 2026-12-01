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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Fotos de stock gratuitas para `php artisan products:images`.
    // Pixabay (por defecto): clave al registrarte en https://pixabay.com/api/docs/
    'pixabay' => [
        'key' => env('PIXABAY_API_KEY'),
    ],

    // Pexels (opcional; sus claves nuevas están pausadas temporalmente).
    'pexels' => [
        'key' => env('PEXELS_API_KEY'),
    ],

    'ads' => [
        // Interruptor maestro del sistema de anuncios (tabla `ads` + slots
        // <x-ad-slot>). Con false no se renderiza nada.
        'enabled' => env('ADS_ENABLED', false),
        // Proveedor externo opcional (Adsterra/Monetag/...): si una posición
        // no tiene anuncio propio en BD y hay script configurado, se usa.
        'provider' => env('ADS_PROVIDER'),
        'script' => env('ADS_SCRIPT'),
    ],

    'affiliate' => [
        'amazon_webhook_secret' => env('AFFILIATE_AMAZON_WEBHOOK_SECRET'),
        'aliexpress_webhook_secret' => env('AFFILIATE_ALIEXPRESS_WEBHOOK_SECRET'),
        'shein_webhook_secret' => env('AFFILIATE_SHEIN_WEBHOOK_SECRET'),
        'generic_webhook_secret' => env('AFFILIATE_GENERIC_WEBHOOK_SECRET'),
    ],

    // Pasarela de pago con tarjeta. Sin STRIPE_SECRET configurado, el
    // PaymentService cae automáticamente al gateway Sandbox (determinista,
    // marcado como SANDBOX) para poder probar el flujo completo en local.
    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'currency' => env('STRIPE_CURRENCY', 'eur'),
    ],

];
