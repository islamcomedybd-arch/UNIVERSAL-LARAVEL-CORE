<?php

declare(strict_types=1);

namespace Universal\\Core\\Tenancy;

use Closure;
use Illuminate\\Http\\Request;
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

        $membership = $user->newQuery()
            ->whereKey($user->getAuthIdentifier())
            ->whereHas('coreTenants', fn ($query) => $query->where('tenants.id', $tenantId)->where('tenants.is_active', true))
            ->exists();

        if (! $membership) {
            abort(404, 'Tenant not found or access denied.');
        }

        $this->context->setTenant($tenantId, $user);

        return $next($request);
    }
}