<?php

declare(strict_types=1);

namespace Universal\Core\Contracts\Backup;

use Universal\Core\DTO\Backup\BackupArtifact;
use Universal\Core\DTO\Backup\BackupRequest;

interface BackupDriver
{
    public function key(): string;
    public function create(BackupRequest $request): BackupArtifact;
    public function verify(BackupArtifact $artifact): bool;
    public function restore(BackupArtifact $artifact): void;
}
