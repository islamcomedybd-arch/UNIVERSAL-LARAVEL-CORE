<?php

declare(strict_types=1);

namespace Universal\Core\Extensions;

use InvalidArgumentException;

final class ExtensionManifestValidator
{
    private const ALLOWED = [
        'manifest_version', 'id', 'name', 'description', 'vendor', 'type',
        'version', 'core', 'dependencies', 'host_product', 'migrations', 'permissions',
    ];

    public function validate(array $data): ExtensionManifest
    {
        $unknown = array_diff(array_keys($data), self::ALLOWED);
        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown manifest fields: '.implode(', ', $unknown));
        }

        foreach (['manifest_version', 'id', 'name', 'vendor', 'type', 'version', 'core'] as $field) {
            if (! array_key_exists($field, $data) || ($field === 'manifest_version'
                ? ! is_int($data[$field])
                : ! is_string($data[$field]))) {
                throw new InvalidArgumentException("Manifest field [{$field}] is required.");
            }
        }

        if ($data['manifest_version'] !== 1) {
            throw new InvalidArgumentException('Unsupported manifest version.');
        }
        if (! preg_match('/^[a-z0-9]+(?:[.-][a-z0-9]+)*\\.[a-z0-9]+(?:[.-][a-z0-9]+)*$/', $data['id'])) {
            throw new InvalidArgumentException('Extension ID must use a vendor.package identifier.');
        }
        if (! in_array($data['type'], ['product', 'addon'], true)) {
            throw new InvalidArgumentException('Extension type must be product or addon.');
        }
        if (! preg_match('/^\\d+\\.\\d+\\.\\d+(?:[-+][0-9A-Za-z.-]+)?$/', $data['version'])) {
            throw new InvalidArgumentException('Extension version must be semantic versioning.');
        }
        if ($data['type'] === 'addon' && (! is_string($data['host_product'] ?? null)
            || ! is_array($data['dependencies'] ?? null)
            || ! array_key_exists($data['host_product'], $data['dependencies']))) {
            throw new InvalidArgumentException('Addons must declare their host_product.');
        }
        if ($data['type'] === 'product' && ! empty($data['host_product'])) {
            throw new InvalidArgumentException('Products cannot declare a host_product.');
        }

        if (isset($data['description']) && ! is_string($data['description'])) {
            throw new InvalidArgumentException('Description must be a string.');
        }

        $dependencies = $data['dependencies'] ?? [];
        $migrations = $data['migrations'] ?? [];
        $permissions = $data['permissions'] ?? [];
        if (! is_array($dependencies) || ! is_array($migrations) || ! array_is_list($migrations)
            || ! is_array($permissions) || ! array_is_list($permissions)) {
            throw new InvalidArgumentException('Dependencies must be a map; migrations and permissions must be lists.');
        }

        foreach ($dependencies as $id => $constraint) {
            if (! is_string($id) || ! preg_match('/^[a-z0-9]+(?:[.-][a-z0-9]+)*\\.[a-z0-9]+(?:[.-][a-z0-9]+)*$/', $id)
                || ! is_string($constraint) || trim($constraint) === '' || $id === $data['id']) {
                throw new InvalidArgumentException('Invalid extension dependency declaration.');
            }
        }
        foreach ($migrations as $path) {
            if (! is_string($path) || $path === '' || str_contains($path, '..') || str_starts_with($path, '/')) {
                throw new InvalidArgumentException('Migration paths must be safe relative paths.');
            }
        }
        foreach ($permissions as $permission) {
            if (! is_string($permission) || ! preg_match('/^[a-z0-9._-]+$/', $permission)) {
                throw new InvalidArgumentException('Invalid permission name.');
            }
        }

        return ExtensionManifest::fromArray($data);
    }
}
