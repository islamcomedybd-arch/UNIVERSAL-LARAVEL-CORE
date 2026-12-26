<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Universal\AiMessaging\Contracts\AiResponder;

final class OpenAiCompatibleResponder implements AiResponder
{
    public function reply(string $systemPrompt, array $history): string
    {
        $endpoint = (string) config('ai-messaging.ai.endpoint');
        $apiKey = (string) config('ai-messaging.ai.api_key');
        $model = (string) config('ai-messaging.ai.model');

        if ($apiKey === '' || $model === '') {
            throw new RuntimeException('AI messaging is not configured. Add an AI API key and model.');
        }

        $parts = parse_url($endpoint);
        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('The AI endpoint must be an HTTPS URL without embedded credentials.');
        }

        $messages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach (array_slice($history, -12) as $item) {
            if (! in_array($item['role'] ?? null, ['user', 'assistant'], true)
                || ! is_string($item['content'] ?? null)) {
                continue;
            }
            $messages[] = ['role' => $item['role'], 'content' => mb_substr($item['content'], 0, 4000)];
        }

        $response = Http::withToken($apiKey)->acceptJson()->asJson()
            ->timeout(max(3, min(60, (int) config('ai-messaging.ai.timeout', 20))))
            ->post($endpoint, [
                'model' => $model,
                'messages' => $messages,
                'max_tokens' => max(64, min(1500, (int) config('ai-messaging.ai.max_tokens', 500))),
                'temperature' => 0.3,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('AI provider request failed with HTTP '.$response->status().'.');
        }

        $answer = $response->json('choices.0.message.content');
        if (! is_string($answer) || trim($answer) === '') {
            throw new RuntimeException('AI provider returned an empty response.');
        }

        return mb_substr(trim($answer), 0, 4000);
    }
}