<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;
use Universal\Core\Authorization\CoreAccess;
use Universal\Core\Tenancy\TenantContext;

final class InboxPageController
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
            if ($this->access->allows($user, 'ai-messaging.inbox.view')) {
                $available[] = ['id' => (int) $membership->id, 'name' => (string) $membership->name];
            }
        }

        abort_if($available === [], 403, 'No tenant grants access to the AI messaging inbox.');

        $requestedTenant = $request->query('tenant_id');
        $selected = collect($available)->firstWhere('id', filter_var($requestedTenant, FILTER_VALIDATE_INT));
        if ($requestedTenant === null) {
            $selected = $available[0];
        }
        abort_if($selected === null, 404, 'Tenant not found or inbox access denied.');

        $this->tenantContext->setTenant($selected['id'], $user);

        return view('ai-messaging::inbox', [
            'tenants' => $available,
            'selectedTenantId' => $selected['id'],
            'canReply' => $this->access->allows($user, 'ai-messaging.inbox.reply'),
            'canAssign' => $this->access->allows($user, 'ai-messaging.inbox.assign'),
            'canManage' => $this->access->allows($user, 'ai-messaging.inbox.manage'),
            'userId' => (int) $user->getAuthIdentifier(),
        ]);
    }
}
