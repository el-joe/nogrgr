<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Product index build (ProductIndex)
    |--------------------------------------------------------------------------
    |
    | A cold index (no build of any version in the cache) is built by one request under
    | a lock while the others wait for it. The lock must outlive the slowest build, or a
    | second build starts beside the first; the wait must stay below the web server's
    | FastCGI timeout (nginx fastcgi_read_timeout 120s). A request that still finds no
    | build after the wait answers 503 + Retry-After instead of building the whole
    | catalog itself (decision #223).
    |
    */

    'index' => [
        'build_lock_seconds' => (int) env('STOREFRONT_INDEX_BUILD_LOCK_SECONDS', 300),
        'build_wait_seconds' => (int) env('STOREFRONT_INDEX_BUILD_WAIT_SECONDS', 60),
        'retry_after_seconds' => (int) env('STOREFRONT_INDEX_RETRY_AFTER_SECONDS', 15),
    ],

];
