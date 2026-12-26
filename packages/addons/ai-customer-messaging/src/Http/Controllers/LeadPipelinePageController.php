<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Universal\Core\Authorization\CoreAccess;
use Universal\Core\Tenancy\TenantContext;

final class LeadPipelinePageController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly CoreAccess $access,
    ) {}

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless($user !== null, 401);
        $memberships = DB::table('user_tenants')
            ->join('tenants', 'tenants.id', '=', 'user_tenants.tenant_id')
            ->where('user_tenants.user_id', $user->getAuthIdentifier())
            ->where('user_tenants.status', 'active')
            ->where('tenants.is_active', true)
            ->orderBy('tenants.name')
            ->get(['tenants.id', 'tenants.name']);

        $available = [];
        foreach ($memberships as $membership) {
            $this->tenantContext->setTenant((int) $membership->id, $user);
            if ($this->access->allows($user, 'ai-messaging.leads.view')) {
                $available[] = ['id' => (int) $membership->id, 'name' => (string) $membership->name];
            }
        }
        abort_if($available === [], 403, 'No tenant grants access to lead management.');

        $requestedTenant = $request->query('tenant_id');
        $selected = $requestedTenant === null
            ? $available[0]
            : collect($available)->firstWhere('id', filter_var($requestedTenant, FILTER_VALIDATE_INT));
        abort_if($selected === null, 404, 'Tenant not found or lead access denied.');

        $this->tenantContext->setTenant($selected['id'], $user);

        return view('ai-messaging::leads', [
            'tenants' => $available,
            'selectedTenantId' => $selected['id'],
            'canManage' => $this->access->allows($user, 'ai-messaging.leads.manage'),
            'canViewAnalytics' => $this->access->allows($user, 'ai-messaging.analytics.view'),
        ]);
    }
}
