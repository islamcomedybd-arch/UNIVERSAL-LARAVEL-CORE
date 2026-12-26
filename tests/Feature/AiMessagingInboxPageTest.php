<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Universal\AiMessaging\AiMessagingServiceProvider;
use Universal\Core\Models\Tenant;

final class AiMessagingInboxPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(AiMessagingServiceProvider::class);
    }

    public function test_user_with_tenant_inbox_permission_can_open_the_unified_inbox(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $tenant = Tenant::query()->create(['name' => 'Inbox Workspace', 'slug' => 'inbox-workspace']);
        DB::table('user_tenants')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $roleId = DB::table('roles')->insertGetId([
            'tenant_id' => $tenant->id,
            'name' => 'inbox-agent',
            'label' => 'Inbox Agent',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permissionId = DB::table('permissions')->insertGetId([
            'name' => 'ai-messaging.inbox.view',
            'label' => 'View AI messaging inbox',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('permission_role')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
        DB::table('role_user')->insert([
            'role_id' => $roleId,
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('/admin/ai-messaging/inbox?tenant_id='.$tenant->id)
            ->assertOk()
            ->assertSee('Unified Inbox')
            ->assertSee('Inbox Workspace');
    }

    public function test_user_without_inbox_permission_cannot_open_the_page(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $tenant = Tenant::query()->create(['name' => 'Private Workspace', 'slug' => 'private-workspace']);
        DB::table('user_tenants')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('/admin/ai-messaging/inbox?tenant_id='.$tenant->id)
            ->assertForbidden();
    }
}
