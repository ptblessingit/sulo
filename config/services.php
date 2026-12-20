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

    // API baca saja SIMPEG (Data Center BPS) untuk nama unit organisasi. Sumber utama sejak Des 2026.
    // Token hanya di .env; tidak pernah di URL. Batas SIMPEG: 60 permintaan per menit.
    'simpeg' => [
        'url' => env('SIMPEG_API_URL', 'https://simpeg.gerejatoraja.org/api/v1'),
        'token' => env('SIMPEG_API_TOKEN'),
        'timeout' => (int) env('SIMPEG_API_TIMEOUT', 30),
        'per_page' => (int) env('SIMPEG_API_PER_PAGE', 100),
        'jeda_ms' => (int) env('SIMPEG_API_JEDA_MS', 1100),
        // Kode jenis unit SIMPEG => kode jenis di SULO. Periksa dengan `php artisan sulo:uji-simpeg`;
        // tambahan atau koreksi lewat SIMPEG_JENIS, mis. "kode_simpeg:branch_congregation".
        'jenis' => array_merge(
            ['wilayah' => 'region', 'klasis' => 'classis', 'jemaat' => 'congregation', 'cabang_kebaktian' => 'branch_congregation', 'tempat_kebaktian' => 'worship_place', 'ck' => 'branch_congregation', 'tk' => 'worship_place'],
            collect(explode(',', (string) env('SIMPEG_JENIS', '')))->filter(fn ($p) => str_contains($p, ':'))
                ->mapWithKeys(fn ($p) => [strtolower(trim(strtok($p, ':'))) => trim(substr($p, strpos($p, ':') + 1))])->all(),
        ),
    ],

    // API baca saja di SIGET untuk menyalin data organisasi (lihat SumberOrganisasi).
    'siget' => [
        'url' => env('SIGET_API_URL'),
        'token' => env('SIGET_API_TOKEN'),
    ],

];
