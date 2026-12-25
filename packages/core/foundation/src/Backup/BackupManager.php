<?php

declare(strict_types=1);

namespace Universal\Core\Backup;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use Universal\Core\DTO\Backup\BackupArtifact;
use Universal\Core\DTO\Backup\BackupRequest;
use Universal\Core\DTO\Backup\RestoreAuthorization;
use Universal\Core\Integrations\BackupDriverRegistry;
use Universal\Core\Tenancy\TenantContext;

final class BackupManager
{
    public function __construct(
        private readonly BackupDriverRegistry $drivers,
        private readonly TenantContext $context,
        private readonly AuthFactory $auth,
        private readonly Gate $gate,
        private readonly Application $application,
    ) {}

    public function create(string $driverKey, BackupRequest $request): string
    {
        if ($request->scope === 'tenant' && $this->context->tenantId() !== $request->tenantId) {
            throw new RuntimeException('A tenant backup can only be requested within that tenant context.');
        }

        $driver = $this->drivers->get($driverKey);
        $artifact = $driver->create($request);
        if ($artifact->scope !== $request->scope || ! $driver->verify($artifact)) {
            throw new RuntimeException('Backup artifact failed scope or integrity verification.');
        }

        $id = (string) Str::uuid();
        DB::table('core_backups')->insert([
            'id' => $id,
            'driver' => $driverKey,
            'disk' => $artifact->disk,
            'path' => $artifact->path,
            'sha256' => $artifact->sha256,
            'size_bytes' => $artifact->sizeBytes,
            'scope' => $artifact->scope,
            'tenant_id' => $request->tenantId,
            'status' => 'verified',
            'metadata' => json_encode($artifact->metadata, JSON_THROW_ON_ERROR),
            'created_by' => $this->context->user()?->getAuthIdentifier(),
            'created_at' => now(),
        ]);
        $this->record($id, 'create', 'succeeded');

        return $id;
    }

    public function verify(string $backupId): bool
    {
        $row = DB::table('core_backups')->where('id', $backupId)->first();
        if ($row === null) {
            throw new RuntimeException('Backup record not found.');
        }

        $verified = $this->drivers->get($row->driver)->verify($this->artifact($row));
        DB::table('core_backups')->where('id', $backupId)->update([
            'status' => $verified ? 'verified' : 'invalid',
        ]);
        $this->record($backupId, 'verify', $verified ? 'succeeded' : 'failed');

        return $verified;
    }

    public function restore(string $backupId, RestoreAuthorization $authorization): void
    {
        $operator = $this->auth->guard()->user();
        if ($operator === null) {
            throw new RuntimeException('Restore requires an authenticated platform operator.');
        }

        if (! $this->application->isDownForMaintenance()) {
            throw new RuntimeException('The application must actually be in maintenance mode before restore.');
        }

        if (! $this->gate->forUser($operator)->allows('core.backups.restore', [$backupId])) {
            throw new RuntimeException('The authenticated user is not authorized to restore platform backups.');
        }

        if ((string) $operator->getAuthIdentifier() !== $authorization->operatorId) {
            throw new RuntimeException('Restore authorization operator does not match the authenticated user.');
        }

        if (! $authorization->confirms($backupId)) {
            throw new RuntimeException('Restore confirmation phrase does not match the selected backup.');
        }

        $row = DB::table('core_backups')->where('id', $backupId)->first();
        if ($row === null || $row->status !== 'verified') {
            throw new RuntimeException('Only an existing, verified backup can be restored.');
        }

        $artifact = $this->artifact($row);
        $driver = $this->drivers->get($row->driver);
        if (! $driver->verify($artifact)) {
            DB::table('core_backups')->where('id', $backupId)->update(['status' => 'invalid']);
            $this->record($backupId, 'restore', 'rejected', $authorization);
            throw new RuntimeException('Backup integrity verification failed; restore was not started.');
        }

        DB::table('core_backups')->where('id', $backupId)->update(['status' => 'restoring']);
        $this->record($backupId, 'restore', 'started', $authorization);

        try {
            $driver->restore($artifact);
            DB::table('core_backups')->where('id', $backupId)->update(['status' => 'restored']);
            $this->record($backupId, 'restore', 'succeeded', $authorization);
        } catch (Throwable $exception) {
            DB::table('core_backups')->where('id', $backupId)->update(['status' => 'restore_failed']);
            $this->record($backupId, 'restore', 'failed', $authorization, $exception->getMessage());
            throw $exception;
        }
    }

    private function artifact(object $row): BackupArtifact
    {
        return new BackupArtifact(
            $row->disk,
            $row->path,
            $row->sha256,
            (int) $row->size_bytes,
            $row->scope,
            json_decode($row->metadata ?? '[]', true) ?: [],
        );
    }

    private function record(
        string $backupId,
        string $action,
        string $status,
        ?RestoreAuthorization $authorization = null,
        ?string $error = null,
    ): void {
        DB::table('core_backup_operations')->insert([
            'id' => (string) Str::uuid(),
            'backup_id' => $backupId,
            'action' => $action,
            'status' => $status,
            'operator_id' => $authorization?->operatorId ?? $this->context->user()?->getAuthIdentifier(),
            'reason' => $authorization?->reason,
            'error' => $error === null ? null : substr($error, 0, 4000),
            'created_at' => now(),
        ]);
    }
}
