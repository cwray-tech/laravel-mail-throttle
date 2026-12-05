<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enable / disable throttling
    |--------------------------------------------------------------------------
    |
    | When disabled, mailers are left untouched and mail is sent as fast as
    | your application produces it.
    |
    */

    'enabled' => env('MAIL_THROTTLE_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Limiter driver
    |--------------------------------------------------------------------------
    |
    | Where send timestamps are recorded. Every queue worker and web server
    | that sends mail must use the SAME store, or limits are only enforced
    | per process.
    |
    | "redis" - Recommended. Atomic Lua script, strict sliding windows, uses
    |           Redis' own clock so server clock drift does not matter.
    | "cache" - Any cache store that supports atomic locks (database,
    |           memcached, dynamodb, redis, array for tests). Slower, but
    |           useful when Redis is not available.
    |
    */

    'driver' => env('MAIL_THROTTLE_DRIVER', 'redis'),

    'redis' => [
        'connection' => env('MAIL_THROTTLE_REDIS_CONNECTION', 'default'),
    ],

    'cache' => [
        // null = your default cache store
        'store' => env('MAIL_THROTTLE_CACHE_STORE'),
    ],

    // Prefix for every key the limiter writes. Apps that share one provider
    // account should share a store AND a prefix so they share the budget.
    'prefix' => env('MAIL_THROTTLE_PREFIX', 'mail-throttle'),

    /*
    |--------------------------------------------------------------------------
    | Limiters
    |--------------------------------------------------------------------------
    |
    | A limiter represents one provider account / rate-limit budget. A send
    | must fit inside EVERY configured window. Leave a window null to skip it.
    | Use "windows" for any custom window, e.g. ['max' => 10, 'seconds' => 5].
    |
    */

    'limiters' => [

        'resend' => [
            'per_second' => env('MAIL_THROTTLE_PER_SECOND', 2),
            'per_minute' => env('MAIL_THROTTLE_PER_MINUTE'),
            'per_hour' => env('MAIL_THROTTLE_PER_HOUR'),
            'per_day' => env('MAIL_THROTTLE_PER_DAY'),
            'windows' => [],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Mailers
    |--------------------------------------------------------------------------
    |
    | Map mailer names (from config/mail.php) to a limiter. Mailers that share
    | a limiter share its budget. Use "*" to throttle every mailer that is not
    | listed explicitly. Set a mailer to null to exclude it.
    |
    | You can also add 'throttle' => 'resend' to a mailer's own config in
    | config/mail.php, which takes precedence over this map.
    |
    | The "array" and "log" transports are never throttled.
    |
    */

    'mailers' => [
        'resend' => 'resend',
        // '*' => 'resend',
    ],

    /*
    |--------------------------------------------------------------------------
    | Behaviour when the limit is reached
    |--------------------------------------------------------------------------
    |
    | "wait"      - Sleep until a slot is free (default). Throws a
    |               MailThrottleTimeoutException after max_wait_seconds.
    | "exception" - Throw a MailThrottledException immediately, carrying the
    |               number of milliseconds until a slot frees up.
    |
    */

    'strategy' => env('MAIL_THROTTLE_STRATEGY', 'wait'),

    'max_wait_seconds' => env('MAIL_THROTTLE_MAX_WAIT', 30),

    // Random extra sleep added to each wait so workers don't all retry at
    // the same instant.
    'jitter_ms' => [5, 50],

    /*
    |--------------------------------------------------------------------------
    | Queued mail
    |--------------------------------------------------------------------------
    |
    | Used by the ThrottleMail job middleware / ThrottlesMail trait. If the
    | expected wait is longer than this, the job is released back to the queue
    | instead of keeping the worker asleep.
    |
    */

    'queue' => [
        'release_when_wait_exceeds' => 5, // seconds
        'release_jitter_seconds' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Provider "429 Too Many Requests" responses
    |--------------------------------------------------------------------------
    |
    | Safety net for when the provider rejects a send anyway (another app on
    | the same account, clock differences, a lower plan limit...). The send is
    | retried after Retry-After (when the provider sends it) or the backoff.
    |
    */

    'provider_rate_limit' => [
        'retry' => true,
        'max_retries' => 3,
        'backoff_ms' => [1000, 2000, 4000],
    ],

];
