<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use Universal\AiMessaging\AiMessagingServiceProvider;
use Universal\Core\Models\Tenant;

final class AiMessagingPrivateAttachmentTest extends TestCase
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
        config(['ai-messaging.attachments.root' => storage_path('framework/testing/ai-messaging-private')]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('framework/testing/ai-messaging-private'));
        parent::tearDown();
    }

    public function test_authorized_tenant_member_can_store_a_private_internal_attachment(): void
    {
        [$user, $tenant, $conversation] = $this->workspaceWithPermission('ai-messaging.inbox.reply');

        $this->withoutMiddleware(Authenticate::class)->actingAs($user)
            ->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->post('/api/ai-messaging/inbox/conversations/'.$conversation.'/attachments', [
                'file' => UploadedFile::fake()->create('brief.pdf', 80, 'application/pdf'),
                'caption' => 'Internal reference',
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'stored_internal_only');

        $this->assertDatabaseHas('ai_messaging_messages', [
            'tenant_id' => $tenant->id,
            'conversation_id' => $conversation,
            'message_type' => 'file',
            'delivery_status' => 'internal',
        ]);
        $this->assertDatabaseHas('ai_messaging_attachments', [
            'tenant_id' => $tenant->id,
            'conversation_id' => $conversation,
            'original_name' => 'brief.pdf',
            'mime_type' => 'application/pdf',
        ]);
    }

    public function test_attachment_upload_requires_the_reply_permission(): void
    {
        [$user, $tenant, $conversation] = $this->workspaceWithPermission('ai-messaging.inbox.view');

        $this->withoutMiddleware(Authenticate::class)->actingAs($user)
            ->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->post('/api/ai-messaging/inbox/conversations/'.$conversation.'/attachments', [
                'file' => UploadedFile::fake()->create('brief.pdf', 80, 'application/pdf'),
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('ai_messaging_attachments', 0);
    }

    private function workspaceWithPermission(string $permission): array
    {
        $user = User::factory()->create();
        $tenant = Tenant::query()->create(['name' => 'Attachment Workspace', 'slug' => 'attachment-workspace']);
        DB::table('user_tenants')->insert([
            'tenant_id' => $tenant->id, 'user_id' => $user->id, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = DB::table('roles')->insertGetId([
            'tenant_id' => $tenant->id, 'name' => 'attachment-agent', 'label' => 'Attachment Agent',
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
            'tenant_id' => $tenant->id, 'channel_id' => $channelId, 'external_contact_id' => 'visitor-1',
            'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$user, $tenant, $conversationId];
    }
}
