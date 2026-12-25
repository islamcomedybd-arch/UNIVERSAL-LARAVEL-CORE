<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;
use Universal\Core\Models\Tenant;
use Universal\Core\Tenancy\TenantContext;

final class TenancyMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('core.tenant')->get('/_test/tenant', function () {
            return response()->json(['tenant_id' => app(TenantContext::class)->tenantId()]);
        });
        Route::middleware(['core.tenant', 'core.branch'])->get('/_test/branch', function () {
            return response()->json([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'branch_id' => app(TenantContext::class)->branchId(),
            ]);
        });
    }

    public function test_tenant_middleware_requires_an_active_membership(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::query()->create(['name' => 'Organization', 'slug' => 'organization']);

        $this->actingAs($user)
            ->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->get('/_test/tenant')
            ->assertNotFound();

        DB::table('user_tenants')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->get('/_test/tenant')
            ->assertOk()
            ->assertExactJson(['tenant_id' => $tenant->id]);
    }

    public function test_branch_middleware_rejects_a_branch_from_another_tenant(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::query()->create(['name' => 'Organization', 'slug' => 'organization']);
        $otherTenant = Tenant::query()->create(['name' => 'Other', 'slug' => 'other']);
        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $otherTenant->id,
            'name' => 'Other branch',
            'code' => 'other',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('user_tenants')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->withHeaders([
                'X-Tenant-ID' => (string) $tenant->id,
                'X-Branch-ID' => (string) $branchId,
            ])
            ->get('/_test/branch')
            ->assertNotFound();
    }

    public function test_branch_middleware_requires_membership_in_the_selected_branch(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::query()->create(['name' => 'Organization', 'slug' => 'organization']);
        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenant->id,
            'name' => 'Main',
            'code' => 'main',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_tenants')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branches')->insert([
            'tenant_id' => $tenant->id,
            'branch_id' => $branchId,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->withHeaders([
                'X-Tenant-ID' => (string) $tenant->id,
                'X-Branch-ID' => (string) $branchId,
            ])
            ->get('/_test/branch')
            ->assertOk()
            ->assertExactJson(['tenant_id' => $tenant->id, 'branch_id' => $branchId]);
    }
}
