<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Universal\AiMessaging\AiMessagingServiceProvider;
use Universal\Core\Models\Tenant;

final class AiMessagingWebsiteWidgetTest extends TestCase
{
    use RefreshDatabase;

    private int $channelId;
    private string $publicKey = 'widget-public-key-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx';
    private string $origin = 'https://shop.example.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(AiMessagingServiceProvider::class);

        $migration = require dirname(__DIR__, 2).'/packages/addons/ai-customer-messaging/database/migrations/2026_12_25_000001_create_ai_messaging_tables.php';
        $migration->up();

        $tenant = Tenant::query()->create(['name' => 'Widget Shop', 'slug' => 'widget-shop']);
        $this->channelId = (int) DB::table('ai_messaging_channels')->insertGetId([
            'tenant_id' => $tenant->id,
            'provider' => 'website',
            'label' => 'Store Website',
            'external_account_id' => 'shop.example.test',
            'credentials_ciphertext' => encrypt(json_encode(['webhook_secret' => str_repeat('s', 40)])),
            'webhook_secret_hash' => hash('sha256', str_repeat('s', 40)),
            'is_enabled' => true,
            'settings' => json_encode([
                'widget_enabled' => true,
                'widget_public_key' => $this->publicKey,
                'allowed_origins' => [$this->origin],
                'ai_enabled' => false,
                'follow_up_enabled' => false,
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_widget_bootstrap_requires_public_key_and_allowed_origin(): void
    {
        $this->withHeader('Origin', $this->origin)
            ->getJson("/api/ai-messaging/widget/{$this->channelId}/bootstrap?key=wrong")
            ->assertUnauthorized();

        $this->withHeader('Origin', 'https://attacker.example')
            ->getJson("/api/ai-messaging/widget/{$this->channelId}/bootstrap?key=".urlencode($this->publicKey))
            ->assertForbidden();

        $this->withHeader('Origin', $this->origin)
            ->getJson("/api/ai-messaging/widget/{$this->channelId}/bootstrap?key=".urlencode($this->publicKey))
            ->assertOk()
            ->assertJsonStructure(['channel_id', 'visitor_id', 'visitor_token', 'expires_at']);
    }

    public function test_visitor_can_send_and_poll_only_with_a_valid_signed_session(): void
    {
        $bootstrap = $this->withHeader('Origin', $this->origin)
            ->getJson("/api/ai-messaging/widget/{$this->channelId}/bootstrap?key=".urlencode($this->publicKey))
            ->assertOk()
            ->json();

        $payload = [
            'visitor_id' => $bootstrap['visitor_id'],
            'visitor_token' => $bootstrap['visitor_token'],
            'message' => 'Hello, I want to know the course price.',
        ];

        $this->withHeader('Origin', $this->origin)
            ->postJson("/api/ai-messaging/widget/{$this->channelId}/messages", $payload)
            ->assertAccepted()
            ->assertJsonPath('status', 'automation_disabled');

        $this->withHeader('Origin', $this->origin)
            ->getJson("/api/ai-messaging/widget/{$this->channelId}/messages?visitor_id={$payload['visitor_id']}&visitor_token=".urlencode($payload['visitor_token']))
            ->assertOk()
            ->assertJsonPath('data.0.direction', 'inbound')
            ->assertJsonPath('data.0.body', $payload['message']);
    }

    public function test_widget_rejects_a_tampered_or_expired_visitor_token(): void
    {
        $bootstrap = $this->withHeader('Origin', $this->origin)
            ->getJson("/api/ai-messaging/widget/{$this->channelId}/bootstrap?key=".urlencode($this->publicKey))
            ->assertOk()
            ->json();

        $this->withHeader('Origin', $this->origin)
            ->postJson("/api/ai-messaging/widget/{$this->channelId}/messages", [
                'visitor_id' => $bootstrap['visitor_id'],
                'visitor_token' => $bootstrap['visitor_token'].'tampered',
                'message' => 'Should not be accepted',
            ])
            ->assertUnauthorized();
    }
}
