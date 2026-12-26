<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Universal\AiMessaging\AiMessagingServiceProvider;
use Universal\Core\Models\Tenant;

final class AiMessagingLeadPipelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(AiMessagingServiceProvider::class);
        $base = require dirname(__DIR__, 2).'/packages/addons/ai-customer-messaging/database/migrations/2026_12_25_000001_create_ai_messaging_tables.php';
        $base->up();
        $attachments = require dirname(__DIR__, 2).'/packages/addons/ai-customer-messaging/database/migrations/2026_12_26_000001_create_ai_messaging_attachments_table.php';
        $attachments->up();
        $leads = require dirname(__DIR__, 2).'/packages/addons/ai-customer-messaging/database/migrations/2026_12_26_000002_add_ai_messaging_lead_pipeline.php';
        $leads->up();
    }

    public function test_tenant_lead_manager_can_move_a_lead_and_activity_is_recorded(): void
    {
        [$user, $tenant, $conversation] = $this->workspaceWithPermission('ai-messaging.leads.manage');

        $this->withoutMiddleware(Authenticate::class)
            ->actingAs($user)
            ->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->patch('/api/ai-messaging/inbox/conversations/'.$conversation.'/lead', [
                'stage' => 'won',
                'value' => 12500,
                'currency' => 'BDT',
                'activity_note' => 'Customer confirmed the order.',
            ])
            ->assertOk()
            ->assertJsonPath('data.lead_stage', 'won')
            ->assertJsonPath('data.lead_currency', 'BDT');

        $this->assertDatabaseHas('ai_messaging_conversations', [
            'tenant_id' => $tenant->id,
            'id' => $conversation,
            'lead_stage' => 'won',
        ]);
        self::assertEquals(12500, (float) DB::table('ai_messaging_conversations')->where('tenant_id', $tenant->id)->where('id', $conversation)->value('lead_value'));
        $this->assertDatabaseHas('ai_messaging_lead_activities', [
            'tenant_id' => $tenant->id,
            'conversation_id' => $conversation,
            'activity_type' => 'stage_changed',
            'previous_stage' => 'new',
            'new_stage' => 'won',
        ]);
    }

    public function test_lead_manager_cannot_read_or_update_another_tenants_conversation(): void
    {
        [$user, $tenant, $conversation] = $this->workspaceWithPermission('ai-messaging.leads.manage');
        $otherTenant = Tenant::query()->create(['name' => 'Other Workspace', 'slug' => 'other-workspace']);
        DB::table('user_tenants')->insert([
            'tenant_id' => $otherTenant->id, 'user_id' => $user->id, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = DB::table('roles')->insertGetId([
            'tenant_id' => $otherTenant->id, 'name' => 'other-lead-manager', 'label' => 'Other Lead Manager',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('permissions')->where('name', 'ai-messaging.leads.manage')->value('id');
        DB::table('permission_role')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
        DB::table('role_user')->insert([
            'role_id' => $roleId, 'user_id' => $user->id, 'tenant_id' => $otherTenant->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withoutMiddleware(Authenticate::class)
            ->actingAs($user)
            ->withHeader('X-Tenant-ID', (string) $otherTenant->id)
            ->patch('/api/ai-messaging/inbox/conversations/'.$conversation.'/lead', ['stage' => 'won'])
            ->assertNotFound();

        $this->assertDatabaseHas('ai_messaging_conversations', [
            'tenant_id' => $tenant->id, 'id' => $conversation, 'lead_stage' => 'new',
        ]);
    }

    public function test_analytics_are_tenant_scoped_and_keep_currency_totals_separate(): void
    {
        [$user, $tenant, $conversation] = $this->workspaceWithPermission('ai-messaging.analytics.view');
        DB::table('ai_messaging_conversations')->where('tenant_id', $tenant->id)->where('id', $conversation)->update([
            'lead_stage' => 'won',
            'lead_value' => 2500,
            'lead_currency' => 'BDT',
        ]);

        $this->withoutMiddleware(Authenticate::class)
            ->actingAs($user)
            ->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->get('/api/ai-messaging/inbox/analytics')
            ->assertOk()
            ->assertJsonPath('data.total_leads', 1)
            ->assertJsonPath('data.won', 1)
            ->assertJsonPath('data.win_rate_percent', 100)
            ->assertJsonPath('data.won_value.0.currency', 'BDT');
    }

    private function workspaceWithPermission(string $permission): array
    {
        $user = User::factory()->create();
        $tenant = Tenant::query()->create(['name' => 'Lead Workspace', 'slug' => 'lead-workspace']);
        DB::table('user_tenants')->insert([
            'tenant_id' => $tenant->id, 'user_id' => $user->id, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = DB::table('roles')->insertGetId([
            'tenant_id' => $tenant->id, 'name' => 'lead-manager', 'label' => 'Lead Manager',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('permissions')->insertGetId([
            'name' => $permission, 'label' => $permission,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('permission_role')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
        DB::table('role_user')->insert([
            'role_id' => $roleId, 'user_id' => $user->id, 'tenant_id' => $tenant->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $channelId = DB::table('ai_messaging_channels')->insertGetId([
            'tenant_id' => $tenant->id, 'provider' => 'website', 'label' => 'Website',
            'is_enabled' => true, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $conversationId = DB::table('ai_messaging_conversations')->insertGetId([
            'tenant_id' => $tenant->id, 'channel_id' => $channelId,
            'external_contact_id' => 'visitor-lead-1', 'status' => 'open',
            'lead_stage' => 'new', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$user, $tenant, $conversationId];
    }
}
