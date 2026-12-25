<?php

declare(strict_types=1);

namespace Universal\Core\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Universal\Core\Tenancy\TenantContext;

final class CoreAccess
{
    public function __construct(private readonly TenantContext $context) {}

    public function hasRole(Authenticatable $user, string $role): bool
    {
        $tenantId = $this->context->tenantId();

        if ($tenantId === null) {
            return false;
        }

        return DB::table('role_user')
            ->join('user_tenants', function ($join): void {
                $join->on('user_tenants.user_id', '=', 'role_user.user_id')
                    ->on('user_tenants.tenant_id', '=', 'role_user.tenant_id');
            })
            ->join('tenants', 'tenants.id', '=', 'role_user.tenant_id')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('role_user.user_id', $user->getAuthIdentifier())
            ->where('role_user.tenant_id', $tenantId)
            ->where('user_tenants.status', 'active')
            ->where('tenants.is_active', true)
            ->where('roles.tenant_id', $tenantId)
            ->where('roles.name', $role)
            ->where('roles.is_active', true)
            ->exists();
    }

    public function allows(Authenticatable $user, string $permission): bool
    {
        $tenantId = $this->context->tenantId();

        if ($tenantId === null) {
            return false;
        }

        return DB::table('role_user')
            ->join('user_tenants', function ($join): void {
                $join->on('user_tenants.user_id', '=', 'role_user.user_id')
                    ->on('user_tenants.tenant_id', '=', 'role_user.tenant_id');
            })
            ->join('tenants', 'tenants.id', '=', 'role_user.tenant_id')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->join('permission_role', 'permission_role.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('role_user.user_id', $user->getAuthIdentifier())
            ->where('role_user.tenant_id', $tenantId)
            ->where('user_tenants.status', 'active')
            ->where('tenants.is_active', true)
            ->where('roles.tenant_id', $tenantId)
            ->where('roles.is_active', true)
            ->where('permissions.name', $permission)
            ->exists();
    }
}
