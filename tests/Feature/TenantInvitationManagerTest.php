<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;
use Universal\Core\Models\Tenant;
use Universal\Core\Tenancy\TenantContext;
use Universal\Core\Tenancy\TenantInvitationManager;
use Universal\Core\Tenancy\TenantLifecycleManager;

final class TenantInvitationManagerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Tenant $tenant;

    private TenantInvitationManager $invitations;

    protected function setUp(): void
    {
        parent::setUp();

        $operator = User::factory()->create(['email_verified_at' => now()]);
        DB::table('core_platform_operators')->insert([
            'user_id' => $operator->id,
            'granted_by' => null,
            'created_at' => now(),
        ]);

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $this->tenant = app(TenantLifecycleManager::class)->createTenant(
            $operator,
            'Invitation Tenant',
            'invitation-tenant',
            (int) $this->owner->id,
        );

        app(TenantContext::class)->setTenant((int) $this->tenant->id, $this->owner);
        $this->invitations = app(TenantInvitationManager::class);
    }

    public function test_invitation_token_is_hashed_and_verified_invitee_accepts_once(): void
    {
        $invitee = User::factory()->create([
            'email' => 'member@example.test',
            'email_verified_at' => now(),
        ]);
        $roleId = $this->ownerRoleId();

        $invitation = $this->invitations->invite(
            $this->owner,
            'Member@Example.Test',
            $roleId,
            now()->addDays(5),
        );

        self::assertSame(64, strlen($invitation['token']));
        self::assertDatabaseHas('core_tenant_invitations', [
            'id' => $invitation['id'],
            'email' => 'member@example.test',
            'token_hash' => hash('sha256', $invitation['token']),
            'accepted_at' => null,
            'revoked_at' => null,
        ]);
        self::assertNotSame($invitation['token'], DB::table('core_tenant_invitations')->where('id', $invitation['id'])->value('token_hash'));

        self::assertSame($invitation['id'], $this->invitations->accept($invitee, $invitation['token']));
        self::assertDatabaseHas('user_tenants', [
            'tenant_id' => $this->tenant->id,
            'user_id' => $invitee->id,
            'status' => 'active',
        ]);
        self::assertDatabaseHas('role_user', [
            'tenant_id' => $this->tenant->id,
            'user_id' => $invitee->id,
            'role_id' => $roleId,
        ]);
        self::assertNotNull(DB::table('core_tenant_invitations')->where('id', $invitation['id'])->value('accepted_at'));

        $this->expectException(InvalidArgumentException::class);
        $this->invitations->accept($invitee, $invitation['token']);
    }

    public function test_invitation_cannot_be_accepted_by_a_different_email_address(): void
    {
        $invitee = User::factory()->create(['email' => 'right@example.test', 'email_verified_at' => now()]);
        $wrongUser = User::factory()->create(['email' => 'wrong@example.test', 'email_verified_at' => now()]);
        $invitation = $this->invitations->invite(
            $this->owner,
            'right@example.test',
            $this->ownerRoleId(),
            now()->addDays(2),
        );

        $this->expectException(AuthorizationException::class);
        $this->invitations->accept($wrongUser, $invitation['token']);
    }

    public function test_revoked_invitation_cannot_be_accepted(): void
    {
        $invitee = User::factory()->create(['email' => 'revoked@example.test', 'email_verified_at' => now()]);
        $invitation = $this->invitations->invite(
            $this->owner,
            'revoked@example.test',
            $this->ownerRoleId(),
            now()->addDays(2),
        );

        $this->invitations->revoke($this->owner, $invitation['id']);

        $this->expectException(InvalidArgumentException::class);
        $this->invitations->accept($invitee, $invitation['token']);
    }

    public function test_invitation_is_rejected_if_role_permissions_change_after_issue(): void
    {
        $invitee = User::factory()->create(['email' => 'changed@example.test', 'email_verified_at' => now()]);
        $roleId = $this->ownerRoleId();
        $invitation = $this->invitations->invite(
            $this->owner,
            'changed@example.test',
            $roleId,
            now()->addDays(2),
        );

        $permissionId = DB::table('permissions')->insertGetId([
            'name' => 'orders.delete',
            'label' => 'Delete orders',
            'group' => 'orders',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('permission_role')->insert([
            'permission_id' => $permissionId,
            'role_id' => $roleId,
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->invitations->accept($invitee, $invitation['token']);
    }

    public function test_inviter_cannot_invite_a_role_with_permissions_they_do_not_hold(): void
    {
        $permissionId = DB::table('permissions')->insertGetId([
            'name' => 'orders.delete',
            'label' => 'Delete orders',
            'group' => 'orders',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $roleId = DB::table('roles')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'name' => 'dangerous',
            'label' => 'Dangerous',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('permission_role')->insert([
            'permission_id' => $permissionId,
            'role_id' => $roleId,
        ]);

        $this->expectException(AuthorizationException::class);
        $this->invitations->invite($this->owner, 'unsafe@example.test', $roleId, now()->addDays(2));
    }

    public function test_invitation_cannot_reactivate_a_suspended_membership(): void
    {
        $invitee = User::factory()->create(['email' => 'suspended@example.test', 'email_verified_at' => now()]);
        DB::table('user_tenants')->insert([
            'tenant_id' => $this->tenant->id,
            'user_id' => $invitee->id,
            'status' => 'suspended',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $invitation = $this->invitations->invite(
            $this->owner,
            'suspended@example.test',
            $this->ownerRoleId(),
            now()->addDays(2),
        );

        $this->expectException(AuthorizationException::class);
        $this->invitations->accept($invitee, $invitation['token']);
    }

    public function test_unverified_users_cannot_accept_invitations(): void
    {
        $invitee = User::factory()->create(['email' => 'unverified@example.test', 'email_verified_at' => null]);
        $invitation = $this->invitations->invite(
            $this->owner,
            'unverified@example.test',
            $this->ownerRoleId(),
            now()->addDays(2),
        );

        $this->expectException(AuthorizationException::class);
        $this->invitations->accept($invitee, $invitation['token']);
    }

    private function ownerRoleId(): int
    {
        return (int) DB::table('roles')
            ->where('tenant_id', $this->tenant->id)
            ->where('name', 'owner')
            ->value('id');
    }
}
