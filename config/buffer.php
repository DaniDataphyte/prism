<?php

return [
    'key' => env('BUFFER_API_KEY'),
    'organization' => env('BUFFER_ORGANIZATION_ID'),
    'channels' => array_values(array_filter(array_map('trim', explode(',', env('BUFFER_CHANNEL_IDS', ''))))),
];
