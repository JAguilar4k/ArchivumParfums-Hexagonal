<?php

declare(strict_types=1);

return [

    // Days a token of the MCP server lasts, from `php artisan archivum:mcp-token` (#187).
    'mcp' => [
        'token_days' => (int) env('ARCHIVUM_MCP_TOKEN_DAYS', 30),
    ],

    // Who issues the electronic receipts. Only null, which issues none, until Hacienda publishes its new version
    // (ADR 0015). env() reads the word null of .env as the value null.
    'invoicing' => [
        'driver' => env('ARCHIVUM_INVOICING_DRIVER') ?? 'null',
    ],

    'operations' => [
        'user' => env('OPS_USER'),
        'password' => env('OPS_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Channels of the notices to the customers
    |--------------------------------------------------------------------------
    |
    | Where each notice goes, separated by commas: mail, app. WhatsApp joins
    | them when its Twilio settings below are complete (#161, #166).
    |
    */

    'notifications' => [
        'channels' => env('ARCHIVUM_NOTIFICATION_CHANNELS', 'mail,app'),
        'retry' => [
            'tries' => 4,
            'backoff' => [60, 300, 900],
        ],
    ],

    'whatsapp' => [
        'sid' => env('TWILIO_SID'),
        'token' => env('TWILIO_TOKEN'),
        'from' => env('TWILIO_WHATSAPP_FROM'),
        'test_numbers' => env('TWILIO_WHATSAPP_TEST_NUMBERS'),
        'mode' => env('TWILIO_WHATSAPP_MODE'),
        'order_content_sid' => env('TWILIO_WHATSAPP_ORDER_CONTENT_SID'),
        'appointment_content_sid' => env('TWILIO_WHATSAPP_APPOINTMENT_CONTENT_SID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Google Calendar
    |--------------------------------------------------------------------------
    |
    | OAuth client of Google with which each person who attends appointments
    | connects their own calendar (#181). The redirect address is the page of
    | archivum-web that sends the code to the API. Without the three values,
    | connecting a calendar answers 503 and the agenda works as always.
    |
    */

    'google_calendar' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_REDIRECT_URI'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Demo accounts
    |--------------------------------------------------------------------------
    |
    | Password of the fictitious accounts that php artisan db:seed creates for
    | local development and the class demo. Leave it empty anywhere else, so
    | the demo accounts cannot be seeded there.
    |
    */

    'demo_password' => env('ARCHIVUM_DEMO_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Local installation
    |--------------------------------------------------------------------------
    |
    | Major version of PostgreSQL that php artisan archivum:install requires
    | before it creates roles or runs migrations (#349). The schema uses
    | features of this version, such as uuidv7().
    |
    */

    'installer' => [
        'postgres_major_version' => 18,
    ],

    /*
    |--------------------------------------------------------------------------
    | Administrator of the platform
    |--------------------------------------------------------------------------
    |
    | Account that php artisan db:seed opens to create and list businesses
    | (#347), only when both values are set. The password lives only in .env;
    | anywhere else, open the account with archivum:create-platform-admin.
    |
    */

    'platform_admin' => [
        'email' => env('ARCHIVUM_PLATFORM_ADMIN_EMAIL'),
        'password' => env('ARCHIVUM_PLATFORM_ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Artificial intelligence
    |--------------------------------------------------------------------------
    |
    | Seconds the perfume recommendation waits for the AI provider before it
    | answers with the rules recommender instead (R50, #117). Fixed for every
    | installation: the settings of each business live in businesses.settings,
    | never here or in the environment.
    |
    */

    'ai_timeout_seconds' => 10,

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    |
    | Attempts of every job of the queue and the seconds it waits before the
    | second, third and later attempts; the last wait repeats (#156). A job
    | that runs out of attempts is kept in failed_jobs. Fixed for every
    | installation, like the timeout of the AI provider.
    |
    */

    'queue' => [
        'tries' => 5,
        'backoff' => [10, 60, 300],
    ],

    /*
    |--------------------------------------------------------------------------
    | Privacy notice
    |--------------------------------------------------------------------------
    |
    | Version of the notice that archivum-web shows. POST /api/v1/cuentas keeps
    | it with the date a customer accepts it (#110). Change it when the text
    | of the notice changes.
    |
    */

    'privacy_notice_version' => env('ARCHIVUM_PRIVACY_NOTICE_VERSION', '2026-10'),

    /*
    |--------------------------------------------------------------------------
    | Web client
    |--------------------------------------------------------------------------
    |
    | Origin of archivum-web: the recovery link of a password goes there (#193)
    | and config/cors.php accepts only it (#109). Its public address is set
    | with #131.
    |
    */

    'web_origin' => env('ARCHIVUM_WEB_ORIGIN', 'http://localhost:5173'),

    /*
    |--------------------------------------------------------------------------
    | Rate limits
    |--------------------------------------------------------------------------
    |
    | Attempts allowed per window, in minutes, by each named limiter of
    | RateLimitsServiceProvider (#108). The limit by email slows guessing from
    | many addresses; it is high enough, and its window short enough, that a
    | third party cannot easily keep another person out of their account. The
    | webhook limit is generous so it does not stop the retries of a gateway.
    | The limits by email of the password recovery (#193) are low because a
    | person asks for few links, and they say nothing about whether the account
    | exists.
    |
    */

    'rate_limits' => [
        'assistant_by_token' => [
            'attempts' => (int) env('ARCHIVUM_RATE_ASSISTANT_ATTEMPTS', 60),
            'minutes' => (int) env('ARCHIVUM_RATE_ASSISTANT_MINUTES', 1),
        ],
        'sign_in_by_ip' => [
            'attempts' => (int) env('ARCHIVUM_RATE_SIGN_IN_IP_ATTEMPTS', 10),
            'minutes' => (int) env('ARCHIVUM_RATE_SIGN_IN_IP_MINUTES', 1),
        ],
        'sign_in_by_email' => [
            'attempts' => (int) env('ARCHIVUM_RATE_SIGN_IN_EMAIL_ATTEMPTS', 20),
            'minutes' => (int) env('ARCHIVUM_RATE_SIGN_IN_EMAIL_MINUTES', 15),
        ],
        'sign_up_by_ip' => [
            'attempts' => (int) env('ARCHIVUM_RATE_SIGN_UP_IP_ATTEMPTS', 10),
            'minutes' => (int) env('ARCHIVUM_RATE_SIGN_UP_IP_MINUTES', 60),
        ],
        'recommendations_by_ip' => [
            'attempts' => (int) env('ARCHIVUM_RATE_RECOMMENDATIONS_IP_ATTEMPTS', 10),
            'minutes' => (int) env('ARCHIVUM_RATE_RECOMMENDATIONS_IP_MINUTES', 1),
        ],
        'recommendations_by_account' => [
            'attempts' => (int) env('ARCHIVUM_RATE_RECOMMENDATIONS_ACCOUNT_ATTEMPTS', 20),
            'minutes' => (int) env('ARCHIVUM_RATE_RECOMMENDATIONS_ACCOUNT_MINUTES', 1),
        ],
        'webhooks_by_ip' => [
            'attempts' => (int) env('ARCHIVUM_RATE_WEBHOOKS_IP_ATTEMPTS', 300),
            'minutes' => (int) env('ARCHIVUM_RATE_WEBHOOKS_IP_MINUTES', 1),
        ],
        'password_change_by_account' => [
            'attempts' => (int) env('ARCHIVUM_RATE_CREDENTIAL_CHANGE_ATTEMPTS', 5),
            'minutes' => (int) env('ARCHIVUM_RATE_CREDENTIAL_CHANGE_MINUTES', 1),
        ],
        'password_reset_by_ip' => [
            'attempts' => (int) env('ARCHIVUM_RATE_RECOVERY_IP_ATTEMPTS', 10),
            'minutes' => (int) env('ARCHIVUM_RATE_RECOVERY_IP_MINUTES', 15),
        ],
        'password_reset_by_email' => [
            'attempts' => (int) env('ARCHIVUM_RATE_RECOVERY_EMAIL_ATTEMPTS', 3),
            'minutes' => (int) env('ARCHIVUM_RATE_RECOVERY_EMAIL_MINUTES', 15),
        ],
        'password_reset_confirmation_by_ip' => [
            'attempts' => (int) env('ARCHIVUM_RATE_RECOVERY_CONFIRM_IP_ATTEMPTS', 10),
            'minutes' => (int) env('ARCHIVUM_RATE_RECOVERY_CONFIRM_IP_MINUTES', 15),
        ],
        'password_reset_confirmation_by_email' => [
            'attempts' => (int) env('ARCHIVUM_RATE_RECOVERY_CONFIRM_EMAIL_ATTEMPTS', 5),
            'minutes' => (int) env('ARCHIVUM_RATE_RECOVERY_CONFIRM_EMAIL_MINUTES', 15),
        ],
    ],

];
