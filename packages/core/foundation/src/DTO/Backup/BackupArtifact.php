<?php

declare(strict_types=1);

namespace Universal\Core\DTO\Backup;

use InvalidArgumentException;

final readonly class BackupArtifact
{
    public function __construct(
        public string $disk,
        public string $path,
        public string $sha256,
        public int $sizeBytes,
        public string $scope,
        public array $metadata = [],
    ) {
        if ($disk === '' || $path === '' || ! preg_match('/^[a-f0-9]{64}$/', $sha256) || $sizeBytes < 0) {
            throw new InvalidArgumentException('Backup artifact metadata is invalid.');
        }
        if (! in_array($scope, ['full', 'tenant', 'product'], true)) {
            throw new InvalidArgumentException('Backup artifact scope is invalid.');
        }
    }
}
