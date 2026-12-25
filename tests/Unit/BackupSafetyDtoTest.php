<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Universal\Core\DTO\Backup\BackupRequest;
use Universal\Core\DTO\Backup\RestoreAuthorization;

final class BackupSafetyDtoTest extends TestCase
{
    public function test_tenant_backup_requires_a_tenant_id(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new BackupRequest('tenant');
    }

    public function test_restore_authorization_requires_an_operator_and_reason(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RestoreAuthorization('', 'disaster recovery', 'RESTORE:backup-id');
    }

    public function test_restore_requires_exact_backup_confirmation_phrase(): void
    {
        $authorization = new RestoreAuthorization('42', 'disaster recovery', 'RESTORE:backup-1');
        self::assertTrue($authorization->confirms('backup-1'));
        self::assertFalse($authorization->confirms('backup-2'));
    }
}
