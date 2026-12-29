<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class AiConnection
{
    public function draft(array $connection, string $instructions, string $input): array
    {
        $result = $this->structured($connection, $instructions, $input);

        return Validator::make($result, ['headline' => 'required|string|max:180', 'caption' => 'required|string|max:12000', 'card_summary' => 'sometimes|nullable|string|max:2000'])->validate();
    }

    public function structured(array $connection, string $instructions, string $input): array
    {
        $client = Http::asJson()->acceptJson()->withoutRedirecting()->timeout(40);
        $provider = $connection['provider'];
        $model = $connection['model'];
        if ($provider === 'claude') {
            $response = $client->withHeaders(['x-api-key' => $connection['key'], 'anthropic-version' => '2023-06-01'])
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => $model, 'max_tokens' => 6000, 'system' => $instructions,
                    'messages' => [['role' => 'user', 'content' => $input]],
                ]);
            $text = collect($response->throw()->json('content'))->where('type', 'text')->pluck('text')->implode('');
        } else {
            $base = match ($provider) {
                'openai' => 'https://api.openai.com/v1',
                'deepseek' => 'https://api.deepseek.com',
                'gemini' => 'https://generativelanguage.googleapis.com/v1beta/openai',
                'custom' => $connection['endpoint'],
            };
            if (filled($connection['key'])) {
                $client->withToken($connection['key']);
            }
            $body = ['model' => $model, 'messages' => [
                ['role' => 'system', 'content' => $instructions], ['role' => 'user', 'content' => $input],
            ]];
            if ($provider !== 'custom') {
                $body['response_format'] = ['type' => 'json_object'];
            }
            if ($provider === 'openai') {
                $body['store'] = false;
            }
            $text = $client->post($base.'/chat/completions', $body)->throw()->json('choices.0.message.content');
        }
        if (! is_string($text)) {
            throw new RuntimeException('Missing AI response.');
        }
        $text = preg_replace('/^\x60{3}(?:json)?\s*(.*?)\s*\x60{3}$/is', '$1', trim($text));

        return json_decode($text, true, flags: JSON_THROW_ON_ERROR);
    }
}
