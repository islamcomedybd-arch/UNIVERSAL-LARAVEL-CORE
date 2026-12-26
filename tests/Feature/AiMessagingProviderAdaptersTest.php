<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Universal\AiMessaging\AiMessagingServiceProvider;
use Universal\AiMessaging\Adapters\InstagramAdapter;
use Universal\AiMessaging\Adapters\MessengerAdapter;
use Universal\AiMessaging\Adapters\TelegramAdapter;
use Universal\AiMessaging\Adapters\WebsiteChatAdapter;
use Universal\AiMessaging\Adapters\WhatsAppCloudAdapter;
use Universal\AiMessaging\DTO\OutboundMessage;

final class AiMessagingProviderAdaptersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(AiMessagingServiceProvider::class);
        config(['ai-messaging.channels.meta_graph_version' => 'v22.0']);
    }

    public function test_messenger_adapter_uses_page_id_and_recipient_payload(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['message_id' => 'm-1'], 200)]);

        $id = (new MessengerAdapter())->send('customer-1', new OutboundMessage('Hello'), [
            'access_token' => 'test-token',
            'page_id' => 'page-1',
        ]);

        self::assertSame('m-1', $id);
        Http::assertSent(fn (Request $request): bool =>
            str_contains($request->url(), '/v22.0/page-1/messages')
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request['recipient']['id'] === 'customer-1'
            && $request['message']['text'] === 'Hello'
        );
    }

    public function test_instagram_adapter_uses_business_account_identifier(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['message_id' => 'ig-1'], 200)]);

        $id = (new InstagramAdapter())->send('ig-user-1', new OutboundMessage('Hello Instagram'), [
            'access_token' => 'test-token',
            'instagram_business_account_id' => 'ig-business-1',
        ]);

        self::assertSame('ig-1', $id);
        Http::assertSent(fn (Request $request): bool =>
            str_contains($request->url(), '/ig-business-1/messages')
            && $request['recipient']['id'] === 'ig-user-1'
        );
    }

    public function test_whatsapp_adapter_sends_cloud_api_text_payload(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200)]);

        $id = (new WhatsAppCloudAdapter())->send('8801700000000', new OutboundMessage('Price is 500 BDT'), [
            'access_token' => 'test-token',
            'phone_number_id' => 'phone-1',
        ]);

        self::assertSame('wamid.1', $id);
        Http::assertSent(fn (Request $request): bool =>
            str_contains($request->url(), '/phone-1/messages')
            && $request['messaging_product'] === 'whatsapp'
            && $request['to'] === '8801700000000'
            && $request['text']['body'] === 'Price is 500 BDT'
        );
    }

    public function test_telegram_adapter_sends_bot_message(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 42]], 200)]);

        $id = (new TelegramAdapter())->send('chat-1', new OutboundMessage('Hello Telegram'), [
            'bot_token' => '123:test',
        ]);

        self::assertSame('42', $id);
        Http::assertSent(fn (Request $request): bool =>
            str_contains($request->url(), '/bot123:test/sendMessage')
            && $request['chat_id'] === 'chat-1'
            && $request['text'] === 'Hello Telegram'
        );
    }

    public function test_website_chat_adapter_returns_a_delivery_reference(): void
    {
        $id = (new WebsiteChatAdapter())->send('visitor-1', new OutboundMessage('Hello website'), []);

        self::assertStringStartsWith('webchat:', $id);
    }
}