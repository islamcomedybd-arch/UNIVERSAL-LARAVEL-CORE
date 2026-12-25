<?php

declare(strict_types=1);

namespace Universal\Newspaper\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Universal\Core\Tenancy\TenantContext;

final class EnsureNewspaperTenant
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $tenantId = filter_var($request->session()->get('newspaper.tenant_id'), FILTER_VALIDATE_INT);

        if ($user === null || $tenantId === false || $tenantId === null || $tenantId < 1) {
            return to_route('newspaper.tenant.select');
        }

        $membership = DB::table('user_tenants')
            ->join('tenants', 'tenants.id', '=', 'user_tenants.tenant_id')
            ->where('user_tenants.user_id', $user->getAuthIdentifier())
            ->where('user_tenants.tenant_id', $tenantId)
            ->where('user_tenants.status', 'active')
            ->where('tenants.is_active', true)
            ->exists();

        if (! $membership) {
            $request->session()->forget('newspaper.tenant_id');

            return to_route('newspaper.tenant.select');
        }

        $this->context->setTenant((int) $tenantId, $user);

        return $next($request);
    }
}
