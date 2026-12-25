<?php

declare(strict_types=1);

namespace Universal\Core\Extensions;

final readonly class ExtensionManifest
{
    public function __construct(
        public string $id,
        public string $name,
        public string $description,
        public string $vendor,
        public string $type,
        public string $version,
        public string $coreConstraint,
        public array $dependencies,
        public ?string $hostProduct,
        public array $migrations,
        public array $permissions,
        public int $manifestVersion,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            $data['id'], $data['name'], $data['description'] ?? '', $data['vendor'],
            $data['type'], $data['version'], $data['core'], $data['dependencies'] ?? [],
            $data['host_product'] ?? null, $data['migrations'] ?? [],
            $data['permissions'] ?? [], $data['manifest_version'],
        );
    }

    public function toArray(): array
    {
        return [
            'manifest_version' => $this->manifestVersion, 'id' => $this->id,
            'name' => $this->name, 'description' => $this->description,
            'vendor' => $this->vendor, 'type' => $this->type, 'version' => $this->version,
            'core' => $this->coreConstraint, 'dependencies' => $this->dependencies,
            'host_product' => $this->hostProduct, 'migrations' => $this->migrations,
            'permissions' => $this->permissions,
        ];
    }
}
