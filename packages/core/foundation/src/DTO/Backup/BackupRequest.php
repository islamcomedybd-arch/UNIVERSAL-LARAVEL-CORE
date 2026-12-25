<?php

declare(strict_types=1);

namespace Universal\Core\DTO\Backup;

use InvalidArgumentException;

final readonly class BackupRequest
{
    public function __construct(
        public string $scope = 'full',
        public ?int $tenantId = null,
        public bool $includeMedia = true,
        public array $metadata = [],
    ) {
        if (! in_array($scope, ['full', 'tenant', 'product'], true)) {
            throw new InvalidArgumentException('Backup scope must be full, tenant, or product.');
        }
        if ($scope === 'tenant' && ($tenantId === null || $tenantId < 1)) {
            throw new InvalidArgumentException('Tenant backups require a valid tenant ID.');
        }
        if ($scope !== 'tenant' && $tenantId !== null) {
            throw new InvalidArgumentException('Tenant ID is only valid for tenant-scoped backups.');
        }
    }
}
