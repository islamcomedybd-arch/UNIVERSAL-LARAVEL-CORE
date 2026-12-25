<?php

declare(strict_types=1);

namespace Universal\\Core\\Tenancy;

use Closure;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Symfony\\Component\\HttpFoundation\\Response;

final class EnsureTenant
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $tenantId = filter_var($request->header('X-Tenant-ID'), FILTER_VALIDATE_INT);

        if ($user === null || $tenantId === false || $tenantId === null || $tenantId < 1) {
            abort(403, 'An authenticated user and valid X-Tenant-ID are required.');
        }

        $membership = DB::table('user_tenants')
            ->join('tenants', 'tenants.id', '=', 'user_tenants.tenant_id')
            ->where('user_tenants.user_id', $user->getAuthIdentifier())
            ->where('user_tenants.tenant_id', $tenantId)
            ->where('user_tenants.status', 'active')
            ->where('tenants.is_active', true)
            ->exists();

        if (! $membership) {
            abort(404, 'Tenant not found or access denied.');
        }

        $this->context->setTenant((int) $tenantId, $user);

        return $next($request);
    }
}