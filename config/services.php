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
        // Seconds. Activation and reset-code emails are sent during the
        // request (see AppServiceProvider::registerResendTransport), so a
        // stalled API call must not hold the request indefinitely.
        'timeout' => (int) env('RESEND_TIMEOUT', 10),
        'connect_timeout' => (int) env('RESEND_CONNECT_TIMEOUT', 5),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // SMS delivery. 'provider' selects the driver bound to
    // App\Services\Sms\SmsProvider in AppServiceProvider:
    //   log       — writes to the log, sends nothing (safe default)
    //   semaphore — live delivery via https://semaphore.co
    //   null      — discards everything (kill switch / tests)
    'sms' => [
        'provider' => env('SMS_PROVIDER', 'log'),
        'api_key' => env('SMS_API_KEY'),
        // Semaphore sends nothing until a sender name has been applied for and
        // approved on the account — there is no usable default, and the shared
        // 'SEMAPHORE' name is not one. With none approved the gateway answers
        // "No active sender name found"; with an unapproved one supplied, "The
        // senderName supplied is not valid". Blank omits the parameter, which
        // is correct once exactly one name is approved. List what is approved:
        //   GET https://api.semaphore.co/api/v4/account/sendernames?apikey=...
        'sender_id' => env('SMS_SENDER_ID'),
        'timeout' => (int) env('SMS_TIMEOUT', 10),
        // Comma-separated numbers. When non-empty, only these are ever texted —
        // the guard that keeps a staging deploy off real patients' phones.
        'allowlist' => env('SMS_ALLOWLIST'),
    ],

    // Shared secret for the /internal/run-scheduled-tasks endpoint, used by an
    // external cron pinger since the free Render plan has no Cron Job service.
    'cron' => [
        'token' => env('CRON_SECRET'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
