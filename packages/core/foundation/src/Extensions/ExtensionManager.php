<?php

declare(strict_types=1);

namespace Universal\Core\Extensions;

use Composer\Semver\Semver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class ExtensionManager
{
    public function __construct(private readonly ExtensionManifestReader $reader) {}

    public function register(string $directory): void
    {
        $manifest = $this->reader->read($directory);
        $coreVersion = (string) config('universal-core.version', '0.1.0');

        if (! Semver::satisfies($coreVersion, $manifest->coreConstraint)) {
            throw new RuntimeException("Extension [{$manifest->id}] is not compatible with Core {$coreVersion}.");
        }

        $this->assertDependenciesExistAndCompatible($manifest);
        $this->assertNoDependencyCycle($manifest);

        DB::transaction(function () use ($manifest, $directory): void {
            $existing = DB::table('core_extensions')->where('extension_id', $manifest->id)->lockForUpdate()->first();

            if ($existing !== null && $existing->status === 'enabled') {
                throw new RuntimeException('An enabled extension cannot be replaced by discovery.');
            }

            $status = 'discovered';
            if ($existing !== null) {
                $status = $existing->version !== $manifest->version
                    ? 'upgrade_pending'
                    : ($existing->status === 'uninstalled' ? 'discovered' : $existing->status);
            }

            $values = [
                'name' => $manifest->name,
                'type' => $manifest->type,
                'version' => $manifest->version,
                'status' => $status,
                'source_path' => realpath($directory),
                'manifest' => json_encode($manifest->toArray(), JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ];

            if ($existing === null) {
                DB::table('core_extensions')->insert($values + [
                    'extension_id' => $manifest->id,
                    'created_at' => now(),
                ]);
                $this->record($manifest->id, 'discover', null, 'discovered');
            } else {
                DB::table('core_extensions')->where('id', $existing->id)->update($values);
                $this->record($manifest->id, 'refresh-manifest', $existing->status, $status);
            }
        });
    }

    public function install(string $id): void
    {
        $this->transition($id, ['discovered'], 'installed', function () use ($id): void {
            $this->assertDependencyStates($id, ['installed', 'enabled', 'disabled']);
        });
    }

    public function enable(string $id): void
    {
        $this->transition($id, ['installed', 'disabled'], 'enabled', function () use ($id): void {
            $this->assertDependencyStates($id, ['enabled']);
        });
    }

    public function disable(string $id): void
    {
        $this->transition($id, ['enabled'], 'disabled', function () use ($id): void {
            $dependents = DB::table('core_extensions')->where('status', 'enabled')->get(['extension_id', 'manifest']);
            foreach ($dependents as $dependent) {
                $manifest = json_decode($dependent->manifest, true) ?: [];
                if (isset($manifest['dependencies'][$id])) {
                    throw new RuntimeException("Cannot disable [{$id}]; enabled dependent [{$dependent->extension_id}] requires it.");
                }
            }
        });
    }

    public function uninstall(string $id): void
    {
        $this->transition($id, ['installed', 'disabled'], 'uninstalled', function () use ($id): void {
            $dependents = DB::table('core_extensions')->whereIn('status', ['installed', 'enabled', 'disabled'])->get();
            foreach ($dependents as $dependent) {
                $manifest = json_decode($dependent->manifest, true) ?: [];
                if ($dependent->extension_id !== $id && isset($manifest['dependencies'][$id])) {
                    throw new RuntimeException("Cannot uninstall [{$id}]; dependent [{$dependent->extension_id}] is still registered.");
                }
            }
        });
    }

    private function transition(string $id, array $from, string $to, callable $guard): void
    {
        DB::transaction(function () use ($id, $from, $to, $guard): void {
            $extension = DB::table('core_extensions')->where('extension_id', $id)->lockForUpdate()->first();
            if ($extension === null) {
                throw new RuntimeException("Extension [{$id}] is not registered.");
            }
            if (! in_array($extension->status, $from, true)) {
                throw new RuntimeException("Invalid extension transition from [{$extension->status}] to [{$to}].");
            }

            $guard();
            DB::table('core_extensions')->where('id', $extension->id)->update(['status' => $to, 'updated_at' => now()]);
            $this->record($id, $to, $extension->status, $to);
        });
    }

    private function assertDependenciesExistAndCompatible(ExtensionManifest $manifest): void
    {
        foreach ($manifest->dependencies as $id => $constraint) {
            $dependency = DB::table('core_extensions')->where('extension_id', $id)->first();
            if ($dependency === null) {
                continue;
            }
            if (! Semver::satisfies($dependency->version, $constraint)) {
                throw new RuntimeException("Dependency [{$id}] does not satisfy [{$constraint}].");
            }
            if ($manifest->type === 'product' && $dependency->type === 'product') {
                throw new RuntimeException('Products cannot depend on other products.');
            }
            if ($manifest->type === 'addon' && $dependency->type === 'product' && $id !== $manifest->hostProduct) {
                throw new RuntimeException('An addon may depend only on its declared host product, not another product.');
            }
            if ($id === $manifest->hostProduct && $dependency->type !== 'product') {
                throw new RuntimeException('An addon host_product must identify a product extension.');
            }
        }
    }

    private function assertDependencyStates(string $id, array $states): void
    {
        $extension = DB::table('core_extensions')->where('extension_id', $id)->first();
        $manifest = json_decode($extension->manifest, true) ?: [];
        foreach ($manifest['dependencies'] ?? [] as $dependencyId => $constraint) {
            $dependency = DB::table('core_extensions')->where('extension_id', $dependencyId)->first();
            if ($dependency === null || ! in_array($dependency->status, $states, true)
                || ! Semver::satisfies($dependency->version, $constraint)) {
                throw new RuntimeException("Required dependency [{$dependencyId}] is missing, incompatible, or not in an allowed state.");
            }
        }
    }

    private function assertNoDependencyCycle(ExtensionManifest $manifest): void
    {
        $visit = function (string $id, array $trail) use (&$visit, $manifest): void {
            if (in_array($id, $trail, true)) {
                throw new RuntimeException('Extension dependency cycle detected: '.implode(' -> ', [...$trail, $id]));
            }
            $trail[] = $id;
            if ($id === $manifest->id) {
                $dependencies = $manifest->dependencies;
            } else {
                $existing = DB::table('core_extensions')->where('extension_id', $id)->value('manifest');
                $decoded = $existing ? json_decode($existing, true) : [];
                $dependencies = is_array($decoded) ? ($decoded['dependencies'] ?? []) : [];
            }
            foreach (array_keys($dependencies) as $dependencyId) {
                $visit($dependencyId, $trail);
            }
        };

        $visit($manifest->id, []);
    }

    private function record(string $id, string $action, ?string $from, string $to): void
    {
        DB::table('core_extension_operations')->insert([
            'id' => (string) Str::uuid(),
            'extension_id' => $id,
            'action' => $action,
            'from_state' => $from,
            'to_state' => $to,
            'status' => 'succeeded',
            'created_at' => now(),
        ]);
    }
}
