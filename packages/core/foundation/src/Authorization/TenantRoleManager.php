<?php

declare(strict_types=1);

namespace Universal\Core\Authorization;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Universal\Core\Audit\AuditLogger;
use Universal\Core\Tenancy\TenantContext;

final class TenantRoleManager
{
    private const MANAGE_PERMISSION = 'core.rbac.manage';

    public function __construct(
        private readonly TenantContext $context,
        private readonly CoreAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    public function roles(Authenticatable $actor): Collection
    {
        $tenantId = $this->authorize($actor);

        return DB::table('roles')->where('tenant_id', $tenantId)->orderBy('name')->get();
    }

    public function createRole(Authenticatable $actor, string $name, string $label): int
    {
        $tenantId = $this->authorize($actor);

        if (! preg_match('/\A[a-z][a-z0-9._-]{1,63}\z/', $name)) {
            throw new InvalidArgumentException('Role names must be lowercase identifiers between 2 and 64 characters.');
        }

        $label = trim($label);

        if ($label === '' || mb_strlen($label) > 255) {
            throw new InvalidArgumentException('Role labels must contain between 1 and 255 characters.');
        }

        return DB::transaction(function () use ($tenantId, $name, $label): int {
            $roleId = DB::table('roles')->insertGetId([
                'tenant_id' => $tenantId,
                'name' => $name,
                'label' => $label,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record('core.rbac.role_created', 'role', $roleId, ['name' => $name]);

            return $roleId;
        });
    }

    /**
     * @param  list<string>  $permissionNames
     */
    public function syncPermissions(Authenticatable $actor, int $roleId, array $permissionNames): void
    {
        $tenantId = $this->authorize($actor);

        foreach ($permissionNames as $permissionName) {
            if (! is_string($permissionName) || $permissionName === '') {
                throw new InvalidArgumentException('Permission names must be non-empty strings.');
            }
        }
        $permissionNames = array_values(array_unique($permissionNames));

        DB::transaction(function () use ($actor, $roleId, $tenantId, $permissionNames): void {
            $role = DB::table('roles')
                ->where('tenant_id', $tenantId)
                ->where('id', $roleId)
                ->lockForUpdate()
                ->first();

            if ($role === null) {
                throw new InvalidArgumentException('The role does not belong to the current tenant.');
            }

            $permissions = DB::table('permissions')->whereIn('name', $permissionNames)->get()->keyBy('name');

            if ($permissions->count() !== count($permissionNames)) {
                throw new InvalidArgumentException('One or more permission names are not registered.');
            }

            foreach ($permissionNames as $permissionName) {
                $this->assertActorCanGrant($actor, $permissionName);
            }

            $currentlyHasManagementPermission = DB::table('permission_role')
                ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
                ->where('permission_role.role_id', $roleId)
                ->where('permissions.name', self::MANAGE_PERMISSION)
                ->exists();

            if (
                $currentlyHasManagementPermission
                && ! in_array(self::MANAGE_PERMISSION, $permissionNames, true)
                && ! $this->hasManagerOutsideRole($tenantId, $roleId)
            ) {
                throw new LogicException('The last tenant RBAC management permission cannot be removed.');
            }

            DB::table('permission_role')->where('role_id', $roleId)->delete();

            if ($permissions->isNotEmpty()) {
                DB::table('permission_role')->insert(
                    $permissions->map(fn (object $permission): array => [
                        'permission_id' => $permission->id,
                        'role_id' => $roleId,
                    ])->all(),
                );
            }

            $this->audit->record('core.rbac.permissions_synced', 'role', $roleId, [
                'permissions' => $permissionNames,
            ]);
        });
    }

    public function assignRole(Authenticatable $actor, int $userId, int $roleId): void
    {
        $tenantId = $this->authorize($actor);

        DB::transaction(function () use ($actor, $userId, $roleId, $tenantId): void {
            $role = DB::table('roles')
                ->where('tenant_id', $tenantId)
                ->where('id', $roleId)
                ->where('is_active', true)
                ->first();

            if ($role === null) {
                throw new InvalidArgumentException('The role is not active in the current tenant.');
            }

            $isMember = DB::table('user_tenants')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('status', 'active')
                ->exists();

            if (! $isMember) {
                throw new InvalidArgumentException('The target user is not an active member of the current tenant.');
            }

            $permissionNames = DB::table('permission_role')
                ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
                ->where('permission_role.role_id', $roleId)
                ->pluck('permissions.name');

            foreach ($permissionNames as $permissionName) {
                $this->assertActorCanGrant($actor, $permissionName);
            }

            $inserted = DB::table('role_user')->insertOrIgnore([
                'role_id' => $roleId,
                'user_id' => $userId,
                'tenant_id' => $tenantId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted > 0) {
                $this->audit->record('core.rbac.role_assigned', 'user', $userId, ['role_id' => $roleId]);
            }
        });
    }

    public function revokeRole(Authenticatable $actor, int $userId, int $roleId): void
    {
        $tenantId = $this->authorize($actor);

        DB::transaction(function () use ($userId, $roleId, $tenantId): void {
            $role = DB::table('roles')
                ->where('tenant_id', $tenantId)
                ->where('id', $roleId)
                ->lockForUpdate()
                ->first();

            if ($role === null) {
                throw new InvalidArgumentException('The role does not belong to the current tenant.');
            }

            $isAssigned = DB::table('role_user')
                ->where('role_id', $roleId)
                ->where('user_id', $userId)
                ->where('tenant_id', $tenantId)
                ->exists();

            if (! $isAssigned) {
                return;
            }

            $isManagementRole = DB::table('permission_role')
                ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
                ->where('permission_role.role_id', $roleId)
                ->where('permissions.name', self::MANAGE_PERMISSION)
                ->exists();

            if (
                $isManagementRole
                && ! $this->userHasManagerWithoutRole($tenantId, $userId, $roleId)
                && ! $this->hasManagerOtherThan($tenantId, $userId)
            ) {
                throw new LogicException('The last tenant RBAC manager role cannot be revoked.');
            }

            DB::table('role_user')
                ->where('role_id', $roleId)
                ->where('user_id', $userId)
                ->where('tenant_id', $tenantId)
                ->delete();

            $this->audit->record('core.rbac.role_revoked', 'user', $userId, ['role_id' => $roleId]);
        });
    }

    public function deleteRole(Authenticatable $actor, int $roleId): void
    {
        $tenantId = $this->authorize($actor);

        DB::transaction(function () use ($roleId, $tenantId): void {
            $role = DB::table('roles')
                ->where('tenant_id', $tenantId)
                ->where('id', $roleId)
                ->lockForUpdate()
                ->first();

            if ($role === null) {
                throw new InvalidArgumentException('The role does not belong to the current tenant.');
            }

            $isManagementRole = DB::table('permission_role')
                ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
                ->where('permission_role.role_id', $roleId)
                ->where('permissions.name', self::MANAGE_PERMISSION)
                ->exists();

            if ($isManagementRole && ! $this->hasManagerOutsideRole($tenantId, $roleId)) {
                throw new LogicException('The last tenant RBAC management role cannot be deleted.');
            }

            $this->audit->record('core.rbac.role_deleted', 'role', $roleId, ['name' => $role->name]);
            DB::table('roles')->where('id', $roleId)->where('tenant_id', $tenantId)->delete();
        });
    }

    private function authorize(Authenticatable $actor): int
    {
        $tenantId = $this->context->tenantId();

        if ($tenantId === null) {
            throw new LogicException('A tenant context is required for role management.');
        }

        $contextUser = $this->context->user();

        if (
            $contextUser === null
            || (string) $contextUser->getAuthIdentifier() !== (string) $actor->getAuthIdentifier()
        ) {
            throw new AuthorizationException('Role management must use the authenticated tenant-context user.');
        }

        $this->assertActorCanGrant($actor, self::MANAGE_PERMISSION);

        return $tenantId;
    }

    private function assertActorCanGrant(Authenticatable $actor, string $permissionName): void
    {
        if (! $this->access->allows($actor, $permissionName)) {
            throw new AuthorizationException('The actor cannot grant a permission they do not hold.');
        }
    }

    private function hasManagerOutsideRole(int $tenantId, int $roleId): bool
    {
        return DB::table('role_user')
            ->join('user_tenants', function ($join): void {
                $join->on('user_tenants.tenant_id', '=', 'role_user.tenant_id')
                    ->on('user_tenants.user_id', '=', 'role_user.user_id');
            })
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->join('permission_role', 'permission_role.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('role_user.tenant_id', $tenantId)
            ->where('roles.tenant_id', $tenantId)
            ->where('role_user.role_id', '!=', $roleId)
            ->where('roles.is_active', true)
            ->where('user_tenants.status', 'active')
            ->where('permissions.name', self::MANAGE_PERMISSION)
            ->exists();
    }

    private function userHasManagerWithoutRole(int $tenantId, int $userId, int $roleId): bool
    {
        return DB::table('role_user')
            ->join('user_tenants', function ($join): void {
                $join->on('user_tenants.tenant_id', '=', 'role_user.tenant_id')
                    ->on('user_tenants.user_id', '=', 'role_user.user_id');
            })
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->join('permission_role', 'permission_role.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('role_user.tenant_id', $tenantId)
            ->where('role_user.user_id', $userId)
            ->where('role_user.role_id', '!=', $roleId)
            ->where('roles.tenant_id', $tenantId)
            ->where('roles.is_active', true)
            ->where('user_tenants.status', 'active')
            ->where('permissions.name', self::MANAGE_PERMISSION)
            ->exists();
    }

    private function hasManagerOtherThan(int $tenantId, int $userId): bool
    {
        return DB::table('role_user')
            ->join('user_tenants', function ($join): void {
                $join->on('user_tenants.tenant_id', '=', 'role_user.tenant_id')
                    ->on('user_tenants.user_id', '=', 'role_user.user_id');
            })
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->join('permission_role', 'permission_role.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('role_user.tenant_id', $tenantId)
            ->where('role_user.user_id', '!=', $userId)
            ->where('roles.tenant_id', $tenantId)
            ->where('roles.is_active', true)
            ->where('user_tenants.status', 'active')
            ->where('permissions.name', self::MANAGE_PERMISSION)
            ->exists();
    }
}
