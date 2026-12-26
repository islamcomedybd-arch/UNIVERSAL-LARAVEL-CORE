<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;
use Universal\AiMessaging\AiMessagingServiceProvider;
use Universal\AiMessaging\Services\ChannelConfigurationManager;
use Universal\Core\Models\Tenant;

final class AiMessagingChannelConfigurationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(AiMessagingServiceProvider::class);
        $migration = require dirname(__DIR__, 2).'/packages/addons/ai-customer-messaging/database/migrations/2026_12_25_000001_create_ai_messaging_tables.php';
        $migration->up();
    }

    public function test_channel_credentials_are_encrypted_and_channel_starts_disabled(): void
    {
        $tenant = Tenant::query()->create(['name' => 'Channel Shop', 'slug' => 'channel-shop']);
        $manager = app(ChannelConfigurationManager::class);
        $secret = str_repeat('s', 48);
        $id = $manager->configure(
            (int) $tenant->id,
            'telegram',
            'Support bot',
            'support_bot',
            ['bot_token' => '123456:secret-token', 'telegram_webhook_secret' => $secret],
            [],
            $secret,
        );

        $channel = DB::table('ai_messaging_channels')->where('id', $id)->first();
        $this->assertFalse((bool) $channel->is_enabled);
        $this->assertNotSame('123456:secret-token', $channel->credentials_ciphertext);
        $this->assertSame(hash('sha256', $secret), $channel->webhook_secret_hash);
        $this->assertSame($secret, json_decode(decrypt($channel->credentials_ciphertext), true)['telegram_webhook_secret']);

        $settings = json_decode($channel->settings, true);
        $this->assertFalse($settings['ai_enabled']);
        $this->assertFalse($settings['follow_up_enabled']);

        $manager->enableAfterVerification((int) $tenant->id, $id);
        $this->assertTrue((bool) DB::table('ai_messaging_channels')->where('id', $id)->value('is_enabled'));
    }

    public function test_channel_cannot_be_enabled_through_another_tenant_context(): void
    {
        $tenant = Tenant::query()->create(['name' => 'Primary Shop', 'slug' => 'primary-shop']);
        $otherTenant = Tenant::query()->create(['name' => 'Other Shop', 'slug' => 'other-shop']);
        $manager = app(ChannelConfigurationManager::class);
        $id = $manager->configure(
            (int) $tenant->id,
            'telegram',
            'Support bot',
            'support_bot',
            ['bot_token' => '123456:secret-token'],
            [],
            str_repeat('x', 48),
        );

        $this->expectException(InvalidArgumentException::class);
        $manager->enableAfterVerification((int) $otherTenant->id, $id);
    }
}
