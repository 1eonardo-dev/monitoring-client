<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Monitoring
    |--------------------------------------------------------------------------
    |
    | Monitoring client configuration. The URL and API key come
    | from environment variables by default.
    |
    */

    'url' => env('MONITORING_URL'),

    'key' => env('MONITORING_API_KEY'),

    'path' => env('MONITORING_API_PATH', '/api/v1/events'),

    /*
    | Set MONITORING_ENABLED=false to send nothing (for example in local or
    | testing environments). Without a URL and API key the client is also
    | silent.
    */
    'enabled' => env('MONITORING_ENABLED', true),

    // Seconds to wait for the platform before giving up (the request waits
    // this long when the platform does not answer, unless `defer` is on).
    'timeout' => env('MONITORING_TIMEOUT', 2),

    // Your application version (sent with every event). Falls back to
    // `config('app.version')` when empty.
    'version' => env('MONITORING_VERSION'),

    /*
    | Opt-in (off by default): send a stable fingerprint (exception class + file
    | + line) so errors whose message carries ids or numbers land in one group.
    | It changes how new errors are grouped.
    */
    'group_by_origin' => env('MONITORING_GROUP_BY_ORIGIN', false),

    /*
    | Opt-in (off by default): queue events and send them when the request ends
    | instead of blocking it while the platform answers.
    */
    'defer' => env('MONITORING_DEFER', false),

];
