<?php

declare(strict_types=1);

namespace Universal\Core\Tenancy;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Universal\Core\Audit\AuditPayloadSanitizer;
use Universal\Core\Authorization\PlatformOperatorAccess;
use Universal\Core\Models\Branch;
use Universal\Core\Models\Tenant;

final class TenantLifecycleManager
{
    public function __construct(
        private readonly PlatformOperatorAccess $operators,
        private readonly AuditPayloadSanitizer $sanitizer,
    ) {}

    public function createTenant(
        Authenticatable $actor,
        string $name,
        string $slug,
        int $ownerId,
    ): Tenant {
        $this->authorize($actor);
        $name = trim($name);
        $slug = strtolower(trim($slug));

        if ($name === '' || mb_strlen($name) > 255) {
            throw new InvalidArgumentException('Tenant names must contain between 1 and 255 characters.');
        }

        if (! preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) || mb_strlen($slug) > 100) {
            throw new InvalidArgumentException('Tenant slugs must be lowercase URL-safe identifiers.');
        }

        if ($ownerId < 1) {
            throw new InvalidArgumentException('A valid tenant owner ID is required.');
        }

        return DB::transaction(function () use ($actor, $name, $slug, $ownerId): Tenant {
            $tenant = Tenant::query()->create([
                'name' => $name,
                'slug' => $slug,
                'is_active' => true,
                'settings' => [],
            ]);

            DB::table('user_tenants')->insert([
                'tenant_id' => $tenant->id,
                'user_id' => $ownerId,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $permissionId = DB::table('permissions')->insertOrIgnore([
                'name' => 'core.rbac.manage',
                'label' => 'Manage tenant roles and permissions',
                'group' => 'core',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $permissionId = DB::table('permissions')->where('name', 'core.rbac.manage')->value('id');

            if ($permissionId === null) {
                throw new LogicException('The tenant RBAC management permission could not be initialized.');
            }

            $roleId = DB::table('roles')->insertGetId([
                'tenant_id' => $tenant->id,
                'name' => 'owner',
                'label' => 'Owner',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('permission_role')->insert([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
            ]);

            DB::table('role_user')->insert([
                'role_id' => $roleId,
                'user_id' => $ownerId,
                'tenant_id' => $tenant->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->record($actor, 'core.tenant.created', 'tenant', (int) $tenant->id, [
                'slug' => $slug,
                'owner_id' => $ownerId,
            ]);

            return $tenant;
        });
    }

    public function createBranch(
        Authenticatable $actor,
        int $tenantId,
        string $name,
        string $code,
    ): Branch {
        $this->authorize($actor);
        $name = trim($name);
        $code = strtoupper(trim($code));

        if ($name === '' || mb_strlen($name) > 255) {
            throw new InvalidArgumentException('Branch names must contain between 1 and 255 characters.');
        }

        if (! preg_match('/\A[A-Z0-9][A-Z0-9_-]{1,31}\z/', $code)) {
            throw new InvalidArgumentException('Branch codes must be 2–32 uppercase letters, numbers, hyphens or underscores.');
        }

        return DB::transaction(function () use ($actor, $tenantId, $name, $code): Branch {
            $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->first();

            if ($tenant === null || ! $tenant->is_active) {
                throw new InvalidArgumentException('Branches can only be created for an active tenant.');
            }

            $branch = Branch::query()->create([
                'tenant_id' => $tenant->id,
                'name' => $name,
                'code' => $code,
                'is_active' => true,
            ]);

            $this->record($actor, 'core.branch.created', 'branch', (int) $branch->id, [
                'tenant_id' => (int) $tenant->id,
                'code' => $code,
            ]);

            return $branch;
        });
    }

    public function addMember(Authenticatable $actor, int $tenantId, int $userId): void
    {
        $this->authorize($actor);

        if ($userId < 1) {
            throw new InvalidArgumentException('A valid user ID is required.');
        }

        DB::transaction(function () use ($actor, $tenantId, $userId): void {
            $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->first();

            if ($tenant === null || ! $tenant->is_active) {
                throw new InvalidArgumentException('Members can only be added to an active tenant.');
            }

            $membership = DB::table('user_tenants')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if ($membership === null) {
                DB::table('user_tenants')->insert([
                    'tenant_id' => $tenantId,
                    'user_id' => $userId,
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $event = 'core.tenant.member_added';
            } elseif ($membership->status !== 'active') {
                DB::table('user_tenants')
                    ->where('tenant_id', $tenantId)
                    ->where('user_id', $userId)
                    ->update(['status' => 'active', 'updated_at' => now()]);
                $event = 'core.tenant.member_reactivated';
            } else {
                return;
            }

            $this->record($actor, $event, 'user', $userId, ['tenant_id' => $tenantId]);
        });
    }

    public function assignMemberToBranch(
        Authenticatable $actor,
        int $tenantId,
        int $branchId,
        int $userId,
    ): void {
        $this->authorize($actor);

        if ($userId < 1) {
            throw new InvalidArgumentException('A valid user ID is required.');
        }

        DB::transaction(function () use ($actor, $tenantId, $branchId, $userId): void {
            $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->first();
            $branch = Branch::query()
                ->whereKey($branchId)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();

            if ($tenant === null || ! $tenant->is_active || $branch === null || ! $branch->is_active) {
                throw new InvalidArgumentException('The branch must belong to an active tenant and be active itself.');
            }

            $isMember = DB::table('user_tenants')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('status', 'active')
                ->exists();

            if (! $isMember) {
                throw new InvalidArgumentException('Only active tenant members can be assigned to a branch.');
            }

            $inserted = DB::table('user_branches')->insertOrIgnore([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'user_id' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted > 0) {
                $this->record($actor, 'core.branch.member_assigned', 'user', $userId, [
                    'tenant_id' => $tenantId,
                    'branch_id' => $branchId,
                ]);
            }
        });
    }

    public function setBranchActive(
        Authenticatable $actor,
        int $tenantId,
        int $branchId,
        bool $active,
    ): void {
        $this->authorize($actor);

        DB::transaction(function () use ($actor, $tenantId, $branchId, $active): void {
            $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->first();
            $branch = Branch::query()
                ->whereKey($branchId)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();

            if ($tenant === null || $branch === null) {
                throw new InvalidArgumentException('The branch does not belong to the requested tenant.');
            }

            if ($active && ! $tenant->is_active) {
                throw new InvalidArgumentException('A branch cannot be activated while its tenant is suspended.');
            }

            if ((bool) $branch->is_active === $active) {
                return;
            }

            $branch->forceFill(['is_active' => $active])->save();
            $this->record(
                $actor,
                $active ? 'core.branch.activated' : 'core.branch.suspended',
                'branch',
                $branchId,
                ['tenant_id' => $tenantId],
            );
        });
    }

    public function setTenantActive(Authenticatable $actor, int $tenantId, bool $active): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($actor, $tenantId, $active): void {
            $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->first();

            if ($tenant === null) {
                throw new InvalidArgumentException('The tenant does not exist.');
            }

            if ((bool) $tenant->is_active === $active) {
                return;
            }

            $tenant->forceFill(['is_active' => $active])->save();

            if (! $active) {
                Branch::query()->where('tenant_id', $tenantId)->update(['is_active' => false]);
            }

            $this->record(
                $actor,
                $active ? 'core.tenant.activated' : 'core.tenant.suspended',
                'tenant',
                $tenantId,
            );
        });
    }

    private function authorize(Authenticatable $actor): void
    {
        if (! $actor instanceof MustVerifyEmail || ! $actor->hasVerifiedEmail() || ! $this->operators->allows($actor)) {
            throw new AuthorizationException('A verified platform operator is required for tenant lifecycle operations.');
        }
    }

    private function record(
        Authenticatable $actor,
        string $event,
        string $subjectType,
        int $subjectId,
        array $metadata = [],
    ): void {
        DB::table('core_audit_events')->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => null,
            'branch_id' => null,
            'actor_id' => $actor->getAuthIdentifier(),
            'event' => $event,
            'subject_type' => $subjectType,
            'subject_id' => (string) $subjectId,
            'metadata' => json_encode($this->sanitizer->sanitize($metadata), JSON_THROW_ON_ERROR),
            'request_id' => null,
            'ip_address' => null,
            'user_agent' => null,
            'created_at' => now(),
        ]);
    }
}
