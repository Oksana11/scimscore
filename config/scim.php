<?php

return [

    /*
    | Version of the Terms of Use. Changing it asks users to accept again
    | (a new user_consents row is stored with the date and time).
    */
    'support_email' => env('SCIM_SUPPORT_EMAIL', 'support@scimscore.org'),

    'terms_version' => env('SCIM_TERMS_VERSION', '2026-11'),

    'otp' => [
        'ttl_minutes' => 10,
        'max_attempts' => 5,
        'resend_seconds' => 60,
    ],

    // How long data is kept (days). Pruned daily by `php artisan data:prune` (scheduler).
    // Patients, assessments and quick assessments are research data and are not pruned.
    // dev/demo copies only: allows `php artisan dev:synthetic-data` (never set on production).
    'allow_synthetic_data' => (bool) env('ALLOW_SYNTHETIC_DATA', false),

    'retention' => [
        'otp_days' => 1,
        'support_days' => 730,
        'draft_days' => (int) env('SCIM_DRAFT_RETENTION_DAYS', 90),
        'audit_days' => 730,
    ],

    'ror' => [
        'base_url' => env('ROR_API_URL', 'https://api.ror.org/v2'),
        // Optional client id (higher rate limits): https://ror.readme.io/docs/client-id
        'client_id' => env('ROR_CLIENT_ID'),
        'timeout' => 5,
        'cache_minutes' => 1440,
    ],


    // Contact form captcha (self-hosted proof of work). Average work ≈ 0.75 × max_counter hashes.
    'altcha' => [
        'max_counter' => (int) env('ALTCHA_MAX_COUNTER', 60000),
        'ttl' => 600,
    ],
];
