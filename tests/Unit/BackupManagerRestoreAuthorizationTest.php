<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Universal\Core\Backup\BackupManager;
use Universal\Core\DTO\Backup\RestoreAuthorization;
use Universal\Core\Integrations\BackupDriverRegistry;
use Universal\Core\Tenancy\TenantContext;

final class BackupManagerRestoreAuthorizationTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_restore_rejects_when_application_is_not_actually_in_maintenance_mode(): void
    {
        $operator = Mockery::mock(Authenticatable::class);
        $operator->shouldReceive('getAuthIdentifier')->andReturn('42');

        $guard = Mockery::mock(Guard::class);
        $guard->shouldReceive('user')->andReturn($operator);

        $auth = Mockery::mock(AuthFactory::class);
        $auth->shouldReceive('guard')->andReturn($guard);

        $application = Mockery::mock(Application::class);
        $application->shouldReceive('isDownForMaintenance')->once()->andReturnFalse();

        $gate = Mockery::mock(Gate::class);
        $manager = new BackupManager(
            new BackupDriverRegistry(Mockery::mock(Container::class)),
            new TenantContext(),
            $auth,
            $gate,
            $application,
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('actually be in maintenance mode');

        $manager->restore(
            'backup-1',
            new RestoreAuthorization('42', 'disaster recovery', 'RESTORE:backup-1'),
        );
    }

    public function test_restore_rejects_users_without_the_platform_restore_ability(): void
    {
        $operator = Mockery::mock(Authenticatable::class);
        $operator->shouldReceive('getAuthIdentifier')->andReturn('42');

        $guard = Mockery::mock(Guard::class);
        $guard->shouldReceive('user')->andReturn($operator);

        $auth = Mockery::mock(AuthFactory::class);
        $auth->shouldReceive('guard')->andReturn($guard);

        $application = Mockery::mock(Application::class);
        $application->shouldReceive('isDownForMaintenance')->once()->andReturnTrue();

        $gate = Mockery::mock(Gate::class);
        $gate->shouldReceive('forUser')->with($operator)->andReturn($gate);
        $gate->shouldReceive('allows')->with('core.backups.restore', ['backup-1'])->andReturnFalse();

        $manager = new BackupManager(
            new BackupDriverRegistry(Mockery::mock(Container::class)),
            new TenantContext(),
            $auth,
            $gate,
            $application,
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not authorized to restore');

        $manager->restore(
            'backup-1',
            new RestoreAuthorization('42', 'disaster recovery', 'RESTORE:backup-1'),
        );
    }
}
