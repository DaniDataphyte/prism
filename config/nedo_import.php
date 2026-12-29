<?php

return [
    'base_url' => env('NEDO_API_URL', 'https://nedo-staging.dataphyte.com/api/v1/partner'),
    'media_hosts' => array_map('trim', explode(',', env('NEDO_MEDIA_HOSTS', 'pub-518457fe2285457ab81eb94ee9dd4b8e.r2.dev'))),
    'token' => env('NEDO_TOKEN'),
];
