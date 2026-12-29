<?php

return [
    'observatory_enabled' => env('OBSERVATORY_AI_ENABLED', false),
    'key' => env('PRISM_AI_API_KEY'),
    'model' => env('PRISM_AI_MODEL', 'gpt-4.1-mini'),
];
