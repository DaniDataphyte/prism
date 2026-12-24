<?php

// Version each released template. New workspaces copy its fields into MySQL.
return [
    'article-v1' => [
        'name' => 'Article monitoring (v1)',
        'fields' => [
            ['key' => 'summary', 'label' => 'Summary', 'type' => 'textarea', 'max_length' => 10000, 'collect' => true],
            ['key' => 'author', 'label' => 'Author', 'type' => 'text', 'collect' => true],
            ['key' => 'body', 'label' => 'Captured text', 'type' => 'textarea', 'max_length' => 500000, 'collect' => true, 'export' => false],
        ],
    ],
];
