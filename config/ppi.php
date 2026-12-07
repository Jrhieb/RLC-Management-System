<?php

/**
 * Kinokontrol ng config ang pagbubukas ng intake, bersyon ng scorecard, passing threshold at delivery settings. Binabasa ito ng form at submission flow.
 */

return [
    /*
    |--------------------------------------------------------------------------
    | PPI Intake Gate
    |--------------------------------------------------------------------------
    |
    | Public PPI submissions stay disabled until the organization has completed
    | its privacy review and given written approval for the intake. Enabling the
    | flag alone is not enough: all three notice fields must also be filled.
    |
    */

    'intake' => [
        'enabled' => env('PPI_INTAKE_ENABLED', false),
        'staging_guest_enabled' => env('PPI_STAGING_GUEST_ENABLED', false),
        'render_service' => env('RENDER_SERVICE_NAME'),
        'render_hostname' => env('RENDER_EXTERNAL_HOSTNAME'),
        'staging_recipients' => explode(',', (string) env('PPI_STAGING_TEST_EMAILS', '')),
        'staging_allow_any_email' => env('PPI_STAGING_ALLOW_ANY_EMAIL', false),
        'privacy_contact' => env('PPI_PRIVACY_CONTACT'),
        'privacy_acknowledgment' => env('PPI_PRIVACY_ACKNOWLEDGMENT'),
        'retention_notice' => env('PPI_RETENTION_NOTICE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Official Scorecard Shape
    |--------------------------------------------------------------------------
    |
    | The official PPI uses ten household questions. The import command and the
    | scoring service reject a scorecard that does not have this many questions.
    | The actual questions, response options, and points live in the database.
    |
    */

    'scorecard' => [
        'required_questions' => 10,
        'version' => 'ph-2015-fies-2018-05',
    ],

    'notice_queue_connection' => env('PPI_NOTICE_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'database')),
    'office_contact' => env('PPI_OFFICE_CONTACT'),

    'passing_score' => 28,
];
