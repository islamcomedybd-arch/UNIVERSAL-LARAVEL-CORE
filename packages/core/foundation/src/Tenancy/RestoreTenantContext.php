<?php

declare(strict_types=1);

namespace Universal\Core\Tenancy;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class RestoreTenantContext
{
    public function __construct(
        private readonly int $tenantId,
        private readonly string|int $actorId,
        private readonly ?int $branchId = null,
    ) {
        if ($tenantId < 1 || (string) $actorId === '' || ($branchId !== null && $branchId < 1)) {
            throw new \InvalidArgumentException('A valid tenant, actor, and optional branch are required.');
        }
    }

    public function handle(object $job, Closure $next): mixed
    {
        $context = app(TenantContext::class);
        $previousContext = $context->snapshot();

        try {
            $user = Auth::guard()->getProvider()->retrieveById($this->actorId);

            if (! $user instanceof Authenticatable) {
                throw new AuthorizationException('The tenant job actor no longer exists.');
            }

            $isMember = DB::table('user_tenants')
                ->join('tenants', 'tenants.id', '=', 'user_tenants.tenant_id')
                ->where('user_tenants.tenant_id', $this->tenantId)
                ->where('user_tenants.user_id', $user->getAuthIdentifier())
                ->where('user_tenants.status', 'active')
                ->where('tenants.is_active', true)
                ->exists();

            if (! $isMember) {
                throw new AuthorizationException('The tenant job actor is not an active member of this tenant.');
            }

            $context->setTenant($this->tenantId, $user);

            if ($this->branchId !== null) {
                $hasBranchAccess = DB::table('branches')
                    ->join('user_branches', 'user_branches.branch_id', '=', 'branches.id')
                    ->where('branches.id', $this->branchId)
                    ->where('branches.tenant_id', $this->tenantId)
                    ->where('branches.is_active', true)
                    ->where('user_branches.user_id', $user->getAuthIdentifier())
                    ->where('user_branches.tenant_id', $this->tenantId)
                    ->exists();

                if (! $hasBranchAccess) {
                    throw new AuthorizationException('The tenant job actor is not an active member of this branch.');
                }

                $context->setBranch($this->branchId);
            }

            return $next($job);
        } finally {
            $context->restore($previousContext);
        }
    }
}
