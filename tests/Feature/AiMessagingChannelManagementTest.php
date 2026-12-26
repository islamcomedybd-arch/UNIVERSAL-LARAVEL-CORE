<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Universal\AiMessaging\AiMessagingServiceProvider;
use Universal\AiMessaging\Services\ChannelConfigurationManager;
use Universal\Core\Models\Tenant;

final class AiMessagingChannelManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(AiMessagingServiceProvider::class);

        $migration = require dirname(__DIR__, 2).'/packages/addons/ai-customer-messaging/database/migrations/2026_12_25_000001_create_ai_messaging_tables.php';
        $migration->up();
    }

    public function test_new_channel_credentials_are_encrypted_and_channel_stays_disabled_until_verification(): void
    {
        $tenant = Tenant::query()->create(['name' => 'Channel Shop', 'slug' => 'channel-shop']);
        $manager = app(ChannelConfigurationManager::class);

        $channelId = $manager->configure(
            (int) $tenant->id,
            'telegram',
            'Sales Telegram',
            'telegram-account-1',
            ['bot_token' => '123456:secret-bot-token'],
            ['ai_enabled' => false, 'follow_up_enabled' => false],
            str_repeat('w', 48),
        );

        $channel = DB::table('ai_messaging_channels')->where('id', $channelId)->first();
        self::assertNotNull($channel);
        self::assertFalse((bool) $channel->is_enabled);
        self::assertNull($channel->last_verified_at);
        self::assertNotSame('123456:secret-bot-token', $channel->credentials_ciphertext);
        self::assertSame('123456:secret-bot-token', json_decode(decrypt($channel->credentials_ciphertext), true)['bot_token']);
        self::assertSame(hash('sha256', str_repeat('w', 48)), $channel->webhook_secret_hash);
    }

    public function test_channel_cannot_be_enabled_for_another_tenant(): void
    {
        $first = Tenant::query()->create(['name' => 'First Shop', 'slug' => 'first-shop']);
        $second = Tenant::query()->create(['name' => 'Second Shop', 'slug' => 'second-shop']);
        $channelId = app(ChannelConfigurationManager::class)->configure(
            (int) $first->id,
            'telegram',
            'Telegram',
            'telegram-account-2',
            ['bot_token' => 'token'],
            [],
            str_repeat('s', 48),
        );

        $this->expectException(\InvalidArgumentException::class);
        app(ChannelConfigurationManager::class)->enableAfterVerification((int) $second->id, $channelId);
    }
}
