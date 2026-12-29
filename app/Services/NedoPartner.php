<?php

namespace App\Services;

use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class NedoPartner
{
    public function records(string $resource, array $filters = []): Generator
    {
        $base = rtrim((string) config('nedo_import.base_url'), '/');
        $token = config('nedo_import.token');
        if (! $token || parse_url($base, PHP_URL_SCHEME) !== 'https') {
            throw new RuntimeException('Configure the NEDO Partner API token and HTTPS endpoint.');
        }

        $page = 1;
        do {
            try {
                $response = Http::withoutRedirecting()->acceptJson()->withToken($token)->timeout(20)->get($base.'/'.$resource, $filters + ['page' => $page, 'per_page' => 100]);
            } catch (ConnectionException) {
                throw new RuntimeException('NEDO Partner API connection timed out or failed.');
            }
            if (! $response->successful()) {
                throw new RuntimeException("NEDO returned HTTP {$response->status()} for {$resource}.");
            }
            $last = filter_var($response->json('meta.total_pages'), FILTER_VALIDATE_INT);
            $data = $response->json('data');
            if (! is_array($data) || ! array_is_list($data) || (int) $response->json('meta.current_page') !== $page || $last === false || $last < 0 || ($last === 0 && $data !== [])) {
                throw new RuntimeException("Unexpected NEDO pagination or data for {$resource}.");
            }
            yield from $data;
        } while (++$page <= $last);
    }
}
