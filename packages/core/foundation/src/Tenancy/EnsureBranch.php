<?php

declare(strict_types=1);

namespace Universal\\Core\\Tenancy;

use Closure;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Symfony\\Component\\HttpFoundation\\Response;

final class EnsureBranch
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $this->context->tenantId();
        $branchId = filter_var($request->header('X-Branch-ID'), FILTER_VALIDATE_INT);
        $user = $request->user();

        if ($tenantId === null || $user === null || $branchId === false || $branchId === null || $branchId < 1) {
            abort(403, 'A tenant context and valid X-Branch-ID are required.');
        }

        $allowed = DB::table('branches')
            ->join('user_branches', 'user_branches.branch_id', '=', 'branches.id')
            ->where('branches.id', $branchId)
            ->where('branches.tenant_id', $tenantId)
            ->where('branches.is_active', true)
            ->where('user_branches.user_id', $user->getAuthIdentifier())
            ->where('user_branches.tenant_id', $tenantId)
            ->exists();

        if (! $allowed) {
            abort(404, 'Branch not found or access denied.');
        }

        $this->context->setBranch($branchId);

        return $next($request);
    }
}