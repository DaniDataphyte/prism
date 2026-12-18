<?php

namespace App\Services;

class SourceHealth
{
    public static function label(?string $error): string
    {
        if (! $error) {
            return 'No issue reported';
        }
        $error = strtolower($error);
        if (str_contains($error, 'browser challenge')) {
            return 'Website browser challenge remains';
        }
        if (str_contains($error, '403') || str_contains($error, '401')) {
            return 'Website blocked access';
        }
        if (str_contains($error, '429')) {
            return 'Website requested fewer requests';
        }
        if (str_contains($error, 'robots')) {
            return 'Collection restricted by the website';
        }
        if (str_contains($error, '404')) {
            return 'Page or feed could not be found';
        }
        if (str_contains($error, 'selector') || str_contains($error, 'no article body')) {
            return 'Article text could not be extracted';
        }
        if (str_contains($error, 'no relevant')) {
            return 'No relevant dated articles in the sample';
        }
        if (str_contains($error, 'timeout') || str_contains($error, 'timed out')) {
            return 'Website did not respond in time';
        }

        return 'Developer attention needed';
    }
}
