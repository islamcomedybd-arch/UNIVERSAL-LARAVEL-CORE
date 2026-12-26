<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Universal\AiMessaging\AiMessagingServiceProvider;
use Universal\Core\Models\Tenant;

final class AiMessagingNativeProviderWebhookTest extends TestCase
{
    use RefreshDatabase;

    private int $telegramChannel;
    private int $messengerChannel;
    private string $telegramSecret = 'telegram-secret-token-1234567890';
    private string $appSecret = 'meta-app-secret-for-tests';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(AiMessagingServiceProvider::class);
        config(['ai-messaging.enabled' => false]);

        $migration = require dirname(__DIR__, 2).'/packages/addons/ai-customer-messaging/database/migrations/2026_12_25_000001_create_ai_messaging_tables.php';
        $migration->up();

        $tenant = Tenant::query()->create(['name' => 'Webhook Shop', 'slug' => 'webhook-shop']);
        $this->telegramChannel = $this->channel((int) $tenant->id, 'telegram', [
            'telegram_webhook_secret' => $this->telegramSecret,
            'bot_token' => '123:test-token',
        ]);
        $this->messengerChannel = $this->channel((int) $tenant->id, 'messenger', [
            'app_secret' => $this->appSecret,
            'page_id' => 'page-123',
            'webhook_verify_token' => 'verify-token-123',
        ]);
    }

    public function test_telegram_webhook_validates_secret_and_normalizes_customer_message(): void
    {
        $payload = [
            'update_id' => 1001,
            'message' => [
                'message_id' => 77,
                'from' => ['id' => 55, 'first_name' => 'Customer'],
                'chat' => ['id' => 55],
                'text' => 'Hello from Telegram',
            ],
        ];

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'wrong')
            ->postJson("/api/ai-messaging/channels/{$this->telegramChannel}/provider-webhook", $payload)
            ->assertUnauthorized();

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $this->telegramSecret)
            ->postJson("/api/ai-messaging/channels/{$this->telegramChannel}/provider-webhook", $payload)
            ->assertAccepted()
            ->assertJsonPath('accepted', 1);

        self::assertDatabaseHas('ai_messaging_messages', [
            'provider_message_id' => 'telegram:'.$this->telegramChannel.':77',
            'body' => 'Hello from Telegram',
            'direction' => 'inbound',
        ]);
    }

    public function test_meta_webhook_handshake_and_signature_are_verified(): void
    {
        $this->get("/api/ai-messaging/channels/{$this->messengerChannel}/provider-webhook?hub.mode=subscribe&hub.verify_token=verify-token-123&hub.challenge=challenge-abc")
            ->assertOk()
            ->assertSeeText('challenge-abc');

        self::assertDatabaseMissing('ai_messaging_channels', ['id' => $this->messengerChannel, 'last_verified_at' => null]);

        $payload = [
            'object' => 'page',
            'entry' => [[
                'messaging' => [[
                    'sender' => ['id' => 'customer-9'],
                    'recipient' => ['id' => 'page-123'],
                    'message' => ['mid' => 'mid.abc', 'text' => 'Hello Messenger'],
                ]],
            ]],
        ];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = 'sha256='.hash_hmac('sha256', $raw, $this->appSecret);

        $this->call('POST', "/api/ai-messaging/channels/{$this->messengerChannel}/provider-webhook", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.str_repeat('0', 64),
        ], $raw)->assertUnauthorized();

        $this->call('POST', "/api/ai-messaging/channels/{$this->messengerChannel}/provider-webhook", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $raw)->assertAccepted()->assertJsonPath('accepted', 1);

        self::assertDatabaseHas('ai_messaging_messages', [
            'provider_message_id' => 'messenger:'.$this->messengerChannel.':mid.abc',
            'body' => 'Hello Messenger',
            'direction' => 'inbound',
        ]);
    }

    private function channel(int $tenantId, string $provider, array $credentials): int
    {
        return (int) DB::table('ai_messaging_channels')->insertGetId([
            'tenant_id' => $tenantId,
            'provider' => $provider,
            'label' => ucfirst($provider).' test channel',
            'external_account_id' => $provider.'-test-account',
            'credentials_ciphertext' => encrypt(json_encode($credentials, JSON_THROW_ON_ERROR)),
            'webhook_secret_hash' => hash('sha256', 'relay-secret'),
            'is_enabled' => true,
            'settings' => json_encode(['ai_enabled' => false, 'follow_up_enabled' => false], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
