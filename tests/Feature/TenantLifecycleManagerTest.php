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
use Universal\Core\Tenancy\TenantLifecycleManager;

final class TenantLifecycleManagerTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    private TenantLifecycleManager $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operator = User::factory()->create(['email_verified_at' => now()]);
        DB::table('core_platform_operators')->insert([
            'user_id' => $this->operator->id,
            'granted_by' => null,
            'created_at' => now(),
        ]);

        $this->manager = app(TenantLifecycleManager::class);
    }

    public function test_verified_platform_operator_can_provision_tenant_with_a_minimum_privilege_owner_role(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->manager->createTenant($this->operator, 'Acme School', 'acme-school', (int) $owner->id);

        self::assertDatabaseHas('tenants', [
            'id' => $tenant->id,
            'slug' => 'acme-school',
            'is_active' => true,
        ]);
        self::assertDatabaseHas('user_tenants', [
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'status' => 'active',
        ]);
        self::assertDatabaseHas('roles', [
            'tenant_id' => $tenant->id,
            'name' => 'owner',
            'is_active' => true,
        ]);
        self::assertDatabaseHas('permissions', ['name' => 'core.rbac.manage']);
        $ownerRoleId = (int) DB::table('roles')
            ->where('tenant_id', $tenant->id)
            ->where('name', 'owner')
            ->value('id');
        $permissionId = (int) DB::table('permissions')->where('name', 'core.rbac.manage')->value('id');
        self::assertDatabaseHas('permission_role', [
            'role_id' => $ownerRoleId,
            'permission_id' => $permissionId,
        ]);
        self::assertDatabaseHas('role_user', [
            'role_id' => $ownerRoleId,
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
        ]);
        self::assertDatabaseHas('core_audit_events', [
            'event' => 'core.tenant.created',
            'subject_id' => (string) $tenant->id,
            'actor_id' => $this->operator->id,
        ]);
    }

    public function test_operator_can_create_branch_add_member_and_assign_member_to_that_branch(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $tenant = $this->manager->createTenant($this->operator, 'Acme School', 'acme-school', (int) $owner->id);
        $branch = $this->manager->createBranch($this->operator, (int) $tenant->id, 'Main Campus', 'MAIN');

        $this->manager->addMember($this->operator, (int) $tenant->id, (int) $member->id);
        \DB::table('user_tenants')
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $member->id)
            ->update(['status' => 'suspended']);
        $this->manager->addMember($this->operator, (int) $tenant->id, (int) $member->id);
        self::assertDatabaseHas('user_tenants', [
            'tenant_id' => $tenant->id,
            'user_id' => $member->id,
            'status' => 'active',
        ]);
        $this->manager->assignMemberToBranch(
            $this->operator,
            (int) $tenant->id,
            (int) $branch->id,
            (int) $member->id,
        );

        self::assertDatabaseHas('branches', [
            'id' => $branch->id,
            'tenant_id' => $tenant->id,
            'code' => 'MAIN',
        ]);
        self::assertDatabaseHas('user_branches', [
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $member->id,
        ]);
        self::assertDatabaseHas('core_audit_events', ['event' => 'core.branch.member_assigned']);
    }

    public function test_member_cannot_be_assigned_to_a_branch_from_another_tenant(): void
    {
        $ownerOne = User::factory()->create();
        $ownerTwo = User::factory()->create();
        $member = User::factory()->create();
        $tenantOne = $this->manager->createTenant($this->operator, 'Tenant One', 'tenant-one', (int) $ownerOne->id);
        $tenantTwo = $this->manager->createTenant($this->operator, 'Tenant Two', 'tenant-two', (int) $ownerTwo->id);
        $branchTwo = $this->manager->createBranch($this->operator, (int) $tenantTwo->id, 'Other Campus', 'OTHER');
        $this->manager->addMember($this->operator, (int) $tenantOne->id, (int) $member->id);

        $this->expectException(InvalidArgumentException::class);
        $this->manager->assignMemberToBranch(
            $this->operator,
            (int) $tenantOne->id,
            (int) $branchTwo->id,
            (int) $member->id,
        );
    }

    public function test_suspending_tenant_disables_its_branches_and_prevents_new_branches(): void
    {
        $owner = User::factory()->create();
        $tenant = $this->manager->createTenant($this->operator, 'Acme School', 'acme-school', (int) $owner->id);
        $branch = $this->manager->createBranch($this->operator, (int) $tenant->id, 'Main Campus', 'MAIN');

        $this->manager->setTenantActive($this->operator, (int) $tenant->id, false);

        self::assertDatabaseHas('tenants', ['id' => $tenant->id, 'is_active' => false]);
        self::assertDatabaseHas('branches', ['id' => $branch->id, 'is_active' => false]);

        try {
            $this->manager->setBranchActive($this->operator, (int) $tenant->id, (int) $branch->id, true);
            self::fail('A branch must not be reactivated while its tenant is suspended.');
        } catch (InvalidArgumentException) {
            self::assertDatabaseHas('branches', ['id' => $branch->id, 'is_active' => false]);
        }

        $this->manager->setTenantActive($this->operator, (int) $tenant->id, true);
        $this->manager->setBranchActive($this->operator, (int) $tenant->id, (int) $branch->id, true);
        self::assertDatabaseHas('branches', ['id' => $branch->id, 'is_active' => true]);

        $this->manager->setTenantActive($this->operator, (int) $tenant->id, false);

        try {
            $this->manager->createBranch($this->operator, (int) $tenant->id, 'Second Campus', 'SECOND');
            self::fail('A suspended tenant must not receive new branches.');
        } catch (InvalidArgumentException) {
            self::assertDatabaseMissing('branches', ['tenant_id' => $tenant->id, 'code' => 'SECOND']);
        }
    }

    public function test_unverified_users_cannot_manage_tenants(): void
    {
        $unverified = User::factory()->create(['email_verified_at' => null]);
        $ordinaryUser = User::factory()->create(['email_verified_at' => now()]);

        $this->expectException(AuthorizationException::class);
        $this->manager->createTenant($unverified, 'Forbidden', 'forbidden', (int) $ordinaryUser->id);
    }
    public function test_verified_non_operator_cannot_manage_tenants(): void
    {
        $ordinaryUser = User::factory()->create(['email_verified_at' => now()]);
        $owner = User::factory()->create();

        $this->expectException(AuthorizationException::class);
        $this->manager->createTenant($ordinaryUser, 'Forbidden', 'forbidden', (int) $owner->id);
    }

}
