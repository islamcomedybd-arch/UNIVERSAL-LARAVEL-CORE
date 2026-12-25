<?php

declare(strict_types=1);

namespace Universal\Core\Products;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Universal\Core\Extensions\ExtensionManager;
use Universal\Core\Extensions\ExtensionManifestReader;

final class ProductManager
{
    public function __construct(
        private readonly ExtensionManifestReader $reader,
        private readonly ExtensionManager $extensions,
    ) {}

    public function activate(string $directory): string
    {
        $manifest = $this->reader->read($directory);
        if ($manifest->type !== 'product') {
            throw new RuntimeException('Only product packages can be activated as the platform product.');
        }

        return DB::transaction(function () use ($directory, $manifest): string {
            $platform = DB::table('core_platform_state')->where('id', 1)->lockForUpdate()->first();
            if ($platform === null) {
                throw new RuntimeException('Core platform state is missing; run the Core migrations first.');
            }
            if ($platform->active_product_id !== null && $platform->active_product_id !== $manifest->id) {
                throw new RuntimeException('A product is already active. Product switching requires a dedicated migration and compatibility check.');
            }

            $extension = DB::table('core_extensions')->where('extension_id', $manifest->id)->first();
            if ($extension === null || $extension->status !== 'enabled') {
                $this->extensions->register($directory);
                $extension = DB::table('core_extensions')->where('extension_id', $manifest->id)->first();
            } elseif ($extension->version !== $manifest->version) {
                throw new RuntimeException('An enabled product must be upgraded through the dedicated upgrade workflow.');
            }

            if ($extension->status === 'discovered') {
                $this->extensions->install($manifest->id);
                $extension = DB::table('core_extensions')->where('extension_id', $manifest->id)->first();
            }
            if (in_array($extension->status, ['installed', 'disabled'], true)) {
                $this->extensions->enable($manifest->id);
                $extension = DB::table('core_extensions')->where('extension_id', $manifest->id)->first();
            }
            if ($extension->status !== 'enabled') {
                throw new RuntimeException("Product [{$manifest->id}] cannot be activated from state [{$extension->status}].");
            }

            DB::table('core_platform_state')->where('id', 1)->update([
                'active_product_id' => $manifest->id,
                'updated_at' => now(),
            ]);
            DB::table('core_product_installations')->updateOrInsert(
                ['extension_id' => $manifest->id],
                ['activated_at' => now(), 'updated_at' => now()],
            );

            return $manifest->id;
        });
    }

    public function activeProduct(): ?string
    {
        $id = DB::table('core_platform_state')->where('id', 1)->value('active_product_id');

        return $id === null ? null : (string) $id;
    }

    public function uninstall(string $productId): void
    {
        DB::transaction(function () use ($productId): void {
            $platform = DB::table('core_platform_state')->where('id', 1)->lockForUpdate()->first();
            if ($platform?->active_product_id === $productId) {
                throw new RuntimeException('The active platform product cannot be uninstalled.');
            }

            $this->extensions->uninstall($productId);
        });
    }
}
