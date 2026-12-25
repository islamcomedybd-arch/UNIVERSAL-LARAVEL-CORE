<?php

declare(strict_types=1);

namespace Universal\Newspaper\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TenantSelectionController
{
    public function index(Request $request): View
    {
        $tenants = DB::table('user_tenants')
            ->join('tenants', 'tenants.id', '=', 'user_tenants.tenant_id')
            ->where('user_tenants.user_id', $request->user()->getAuthIdentifier())
            ->where('user_tenants.status', 'active')
            ->where('tenants.is_active', true)
            ->orderBy('tenants.name')
            ->get(['tenants.id', 'tenants.name', 'tenants.slug']);

        return view('newspaper::newsroom.select-tenant', ['tenants' => $tenants]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['tenant_id' => ['required', 'integer', 'min:1']]);

        $allowed = DB::table('user_tenants')
            ->join('tenants', 'tenants.id', '=', 'user_tenants.tenant_id')
            ->where('user_tenants.user_id', $request->user()->getAuthIdentifier())
            ->where('user_tenants.tenant_id', $data['tenant_id'])
            ->where('user_tenants.status', 'active')
            ->where('tenants.is_active', true)
            ->exists();

        if (! $allowed) {
            throw ValidationException::withMessages([
                'tenant_id' => 'You are not an active member of that newsroom.',
            ]);
        }

        $request->session()->put('newspaper.tenant_id', (int) $data['tenant_id']);

        return to_route('newspaper.newsroom');
    }
}
