<?php

declare(strict_types=1);

namespace Universal\Core\Integrations;

use Illuminate\Contracts\Container\Container;
use RuntimeException;
use Universal\Core\Contracts\Backup\BackupDriver;

final class BackupDriverRegistry
{
    private array $resolved = [];

    public function __construct(private readonly Container $container) {}

    public function get(string $key): BackupDriver
    {
        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }

        $class = config("universal-core.integrations.backups.{$key}");
        if (! is_string($class) || $class === '') {
            throw new RuntimeException("Backup driver [{$key}] is not configured.");
        }

        $driver = $this->container->make($class);
        if (! $driver instanceof BackupDriver || $driver->key() !== $key) {
            throw new RuntimeException("Configured backup driver [{$key}] does not satisfy its contract.");
        }

        return $this->resolved[$key] = $driver;
    }
}
