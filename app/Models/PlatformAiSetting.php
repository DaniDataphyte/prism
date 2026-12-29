<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlatformAiSetting extends Model
{
    public const PROVIDERS = [
        'openai' => 'OpenAI', 'deepseek' => 'DeepSeek', 'gemini' => 'Google Gemini',
        'claude' => 'Anthropic Claude', 'custom' => 'Other OpenAI-compatible endpoint', 'off' => 'Off',
    ];

    public $timestamps = false;

    protected $hidden = ['connections'];

    protected $casts = ['connections' => 'encrypted:array'];

    public function provider(): string
    {
        return $this->active_provider ?? (filled(config('editorial_ai.key')) ? 'openai' : 'off');
    }

    private function profile(string $provider): array
    {
        $default = ['model' => '', 'key' => '', 'endpoint' => ''];
        if ($provider === 'openai') {
            $default['model'] = config('editorial_ai.model');
            $default['key'] = config('editorial_ai.key') ?? '';
        }

        return ($this->connections ?? [])[$provider] ?? $default;
    }

    public function hasSavedKey(string $provider, string $endpoint): bool
    {
        $profile = $this->profile($provider);

        return filled($profile['key']) && ($provider !== 'custom' || $profile['endpoint'] === rtrim($endpoint, '/'));
    }

    public function formValues(string $provider): array
    {
        $profile = $this->profile($provider);

        return ['provider' => $provider, 'model' => $profile['model'], 'endpoint' => $profile['endpoint'], 'key' => ''];
    }

    public static function active(): ?array
    {
        $settings = static::findOrFail(1);
        $provider = $settings->provider();

        return $provider === 'off' ? null : ['provider' => $provider] + $settings->profile($provider);
    }

    public function candidate(array $input): ?array
    {
        $provider = validator($input, ['provider' => ['required', Rule::in(array_keys(self::PROVIDERS))]])->validate()['provider'];
        if ($provider === 'off') {
            return null;
        }
        $fields = validator($input, ['model' => 'required|string|max:200', 'key' => 'nullable|string|max:4096',
            'endpoint' => $provider === 'custom' ? 'required|url:http,https|max:2000' : 'exclude'])->validate();
        $saved = $this->profile($provider);
        $endpoint = rtrim($fields['endpoint'] ?? '', '/');
        if ($endpoint !== '') {
            $parts = parse_url($endpoint);
            if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
                || ($parts['scheme'] === 'http' && ! in_array($parts['host'], ['localhost', '127.0.0.1', '[::1]'], true))) {
                throw ValidationException::withMessages(['endpoint' => 'Enter an HTTPS base URL, or a loopback HTTP URL for a local model, without credentials, query or fragment.']);
            }
        }
        // A saved credential only belongs to its original destination.
        $key = filled($fields['key'] ?? '') ? trim($fields['key']) : ($saved['endpoint'] === $endpoint ? $saved['key'] : '');
        if ($provider !== 'custom' && blank($key)) {
            throw ValidationException::withMessages(['key' => 'Enter an API key for this provider.']);
        }

        return ['provider' => $provider, 'model' => trim($fields['model']), 'endpoint' => $endpoint, 'key' => $key];
    }

    public static function activate(array $input): void
    {
        DB::transaction(function () use ($input) {
            $settings = static::lockForUpdate()->findOrFail(1);
            $candidate = $settings->candidate($input);
            $settings->active_provider = $input['provider'];
            if ($candidate !== null) {
                $profiles = $settings->connections ?? [];
                unset($candidate['provider']);
                $profiles[$input['provider']] = $candidate;
                $settings->connections = $profiles;
            }
            $settings->save();
        });
    }
}
