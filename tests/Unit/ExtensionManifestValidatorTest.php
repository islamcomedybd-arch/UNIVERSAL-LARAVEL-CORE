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
