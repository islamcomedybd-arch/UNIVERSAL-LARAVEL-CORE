<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;
use Universal\AiMessaging\AiMessagingServiceProvider;
use Universal\AiMessaging\Services\ChannelConfigurationManager;
use Universal\AiMessaging\Services\ProductCatalogSynchronizer;
use Universal\AiMessaging\Services\TenantProductCatalog;
use Universal\Core\Models\Tenant;

final class AiMessagingTenantCatalogTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Tenant $otherTenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(AiMessagingServiceProvider::class);

        $migration = require dirname(__DIR__, 2).'/packages/addons/ai-customer-messaging/database/migrations/2026_12_25_000001_create_ai_messaging_tables.php';
        $migration->up();

        $this->tenant = Tenant::query()->create(['name' => 'Shop One', 'slug' => 'shop-one']);
        $this->otherTenant = Tenant::query()->create(['name' => 'Shop Two', 'slug' => 'shop-two']);
    }

    public function test_product_catalog_is_scoped_to_the_requested_tenant(): void
    {
        $sync = app(ProductCatalogSynchronizer::class);
        $sync->sync((int) $this->tenant->id, [
            ['external_product_id' => 'p-1', 'name' => 'English Course', 'price' => '1200.00', 'currency' => 'BDT', 'availability' => 'in_stock'],
            ['external_product_id' => 'p-2', 'name' => 'Hidden Draft Product', 'price' => '10.00', 'availability' => 'hidden'],
        ]);
        $sync->sync((int) $this->otherTenant->id, [
            ['external_product_id' => 'p-1', 'name' => 'Different Tenant Product', 'price' => '5.00', 'currency' => 'USD', 'availability' => 'in_stock'],
        ]);

        $products = app(TenantProductCatalog::class)->search((int) $this->tenant->id, 'English Course');

        self::assertCount(1, $products);
        self::assertSame('English Course', $products[0]['name']);
        self::assertEquals(1200.00, (float) $products[0]['price']);
        self::assertSame('BDT', $products[0]['currency']);
    }

    public function test_catalog_sync_rejects_negative_prices_and_non_https_urls(): void
    {
        $sync = app(ProductCatalogSynchronizer::class);

        try {
            $sync->sync((int) $this->tenant->id, [
                ['name' => 'Invalid price', 'price' => '-1', 'availability' => 'in_stock'],
            ]);
            self::fail('Negative prices must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        $sync->sync((int) $this->tenant->id, [
            ['name' => 'Unsafe URL', 'product_url' => 'http://example.test/item'],
        ]);
    }

    public function test_channel_credentials_are_encrypted_and_channel_starts_disabled(): void
    {
        $manager = app(ChannelConfigurationManager::class);
        $id = $manager->configure(
            (int) $this->tenant->id,
            'telegram',
            'Shop Telegram',
            'bot-account',
            ['bot_token' => 'secret-bot-token'],
            [],
            str_repeat('w', 40),
        );

        $channel = DB::table('ai_messaging_channels')->where('id', $id)->first();
        self::assertFalse((bool) $channel->is_enabled);
        self::assertStringNotContainsString('secret-bot-token', $channel->credentials_ciphertext);
        self::assertSame('secret-bot-token', json_decode(decrypt($channel->credentials_ciphertext), true)['bot_token']);

        $manager->enableAfterVerification((int) $this->tenant->id, $id);
        self::assertTrue((bool) DB::table('ai_messaging_channels')->where('id', $id)->value('is_enabled'));
    }
}