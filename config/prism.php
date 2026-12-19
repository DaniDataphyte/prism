<?php

return [
    'display_timezone' => env('APP_DISPLAY_TIMEZONE', 'UTC'),
    'python' => env('PRISM_PYTHON', 'python3'),
    'worker_timeout' => 600,
    'max_items_per_run' => 30,
];
