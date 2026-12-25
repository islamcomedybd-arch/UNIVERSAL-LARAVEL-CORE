<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Universal\Core\Extensions\ExtensionManifestValidator;

final class ExtensionManifestValidatorTest extends TestCase
{
    public function test_it_accepts_a_valid_product_manifest(): void
    {
        $manifest = (new ExtensionManifestValidator())->validate([
            'manifest_version' => 1, 'id' => 'acme.inventory', 'name' => 'Inventory',
            'vendor' => 'Acme', 'type' => 'product', 'version' => '1.2.0',
            'core' => '^0.1', 'dependencies' => [],
            'migrations' => ['database/migrations'], 'permissions' => ['inventory.read'],
        ]);
        self::assertSame('acme.inventory', $manifest->id);
        self::assertSame('product', $manifest->type);
    }

    public function test_newspaper_product_manifest_is_valid_and_has_no_product_dependencies(): void
    {
        $manifestPath = dirname(__DIR__, 2).'/packages/products/newspaper/universal-extension.json';
        self::assertFileExists($manifestPath);

        $data = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        $manifest = (new ExtensionManifestValidator())->validate($data);

        self::assertSame('universal.newspaper', $manifest->id);
        self::assertSame('product', $manifest->type);
        self::assertSame([], $manifest->dependencies);
        self::assertContains('newspaper.articles.publish', $manifest->permissions);
        foreach ($manifest->migrations as $migration) {
            self::assertFileExists(dirname(__DIR__, 2).'/packages/products/newspaper/'.$migration);
        }
    }

    public function test_ai_customer_messaging_addon_manifest_is_valid_and_product_agnostic(): void
    {
        $root = dirname(__DIR__, 2);
        $manifestPath = $root.'/packages/addons/ai-customer-messaging/universal-extension.json';
        self::assertFileExists($manifestPath);

        $data = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        $manifest = (new ExtensionManifestValidator())->validate($data);

        self::assertSame('universal.ai-customer-messaging', $manifest->id);
        self::assertSame('addon', $manifest->type);
        self::assertSame('universal.core', $manifest->hostProduct);
        self::assertSame(['universal.core' => '^0.1.0'], $manifest->dependencies);
        self::assertContains('ai-messaging.inbox.reply', $manifest->permissions);

        foreach ($manifest->migrations as $migration) {
            self::assertFileExists($root.'/packages/addons/ai-customer-messaging/'.$migration);
        }
    }

    public function test_it_rejects_unknown_manifest_fields(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ExtensionManifestValidator())->validate([
            'manifest_version' => 1, 'id' => 'acme.inventory', 'name' => 'Inventory',
            'vendor' => 'Acme', 'type' => 'product', 'version' => '1.2.0',
            'core' => '^0.1', 'unexpected' => true,
        ]);
    }

    public function test_addons_must_declare_their_host_product_as_a_dependency(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ExtensionManifestValidator())->validate([
            'manifest_version' => 1, 'id' => 'acme.inventory-reports',
            'name' => 'Inventory Reports', 'vendor' => 'Acme', 'type' => 'addon',
            'host_product' => 'acme.inventory', 'version' => '1.0.0',
            'core' => '^0.1', 'dependencies' => [],
        ]);
    }
}
