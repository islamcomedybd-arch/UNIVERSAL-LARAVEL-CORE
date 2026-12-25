<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;
use Universal\AiMessaging\AiMessagingServiceProvider;
use Universal\AiMessaging\Services\OpenAiCompatibleResponder;

final class AiMessagingResponderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(AiMessagingServiceProvider::class);
    }

    public function test_openai_compatible_responder_sends_prompt_and_recent_history(): void
    {
        config([
            'ai-messaging.ai.endpoint' => 'https://api.openai.com/v1/chat/completions',
            'ai-messaging.ai.api_key' => 'test-secret',
            'ai-messaging.ai.model' => 'test-model',
            'ai-messaging.ai.timeout' => 10,
            'ai-messaging.ai.max_tokens' => 200,
        ]);
        Http::fake(['api.openai.com/*' => Http::response([
            'choices' => [['message' => ['content' => 'The listed price is 500 BDT.']]],
        ], 200)]);

        $answer = (new OpenAiCompatibleResponder())->reply('Do not invent product prices.', [
            ['role' => 'user', 'content' => 'How much is it?'],
        ]);

        self::assertSame('The listed price is 500 BDT.', $answer);
        Http::assertSent(fn (Request $request): bool =>
            $request->hasHeader('Authorization', 'Bearer test-secret')
            && $request['model'] === 'test-model'
            && $request['messages'][0]['role'] === 'system'
            && $request['messages'][1]['content'] === 'How much is it?'
        );
    }

    public function test_responder_rejects_non_https_ai_endpoints(): void
    {
        config([
            'ai-messaging.ai.endpoint' => 'http://127.0.0.1/private',
            'ai-messaging.ai.api_key' => 'test-secret',
            'ai-messaging.ai.model' => 'test-model',
        ]);

        $this->expectException(RuntimeException::class);
        (new OpenAiCompatibleResponder())->reply('System prompt', [
            ['role' => 'user', 'content' => 'Hello'],
        ]);
    }
}