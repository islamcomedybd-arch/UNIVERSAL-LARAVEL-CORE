<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Universal\AiMessaging\AiMessagingServiceProvider;
use Universal\Core\Models\Tenant;

final class AiMessagingChannelSettingsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(AiMessagingServiceProvider::class);
    }

    public function test_channel_settings_page_requires_channel_management_permission(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $tenant = Tenant::query()->create(['name' => 'Sales Workspace', 'slug' => 'sales-workspace']);
        DB::table('user_tenants')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $roleId = DB::table('roles')->insertGetId([
            'tenant_id' => $tenant->id,
            'name' => 'channel-admin',
            'label' => 'Channel Admin',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permissionId = DB::table('permissions')->insertGetId([
            'name' => 'ai-messaging.channels.manage',
            'label' => 'Manage messaging channels',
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
            ->get('/admin/ai-messaging/channels?tenant_id='.$tenant->id)
            ->assertOk()
            ->assertSee('Connect a channel')
            ->assertSee('WhatsApp Cloud API');
    }

    public function test_channel_settings_page_denies_a_member_without_the_permission(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $tenant = Tenant::query()->create(['name' => 'No Channel Access', 'slug' => 'no-channel-access']);
        DB::table('user_tenants')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('/admin/ai-messaging/channels?tenant_id='.$tenant->id)
            ->assertForbidden();
    }
}
