<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;
use Universal\Core\Authorization\CoreAccess;
use Universal\Core\Authorization\TenantRoleManager;
use Universal\Core\Models\Tenant;
use Universal\Core\Tenancy\TenantContext;

final class TenantRoleManagerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Authenticatable $actor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::query()->create(['name' => 'First', 'slug' => 'first']);
        $this->actor = $this->user(100);

        DB::table('user_tenants')->insert([
            'tenant_id' => $this->tenant->id,
            'user_id' => 100,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(TenantContext::class)->setTenant((int) $this->tenant->id, $this->actor);

        $managerRoleId = $this->role('owner');
        $this->grantPermission($managerRoleId, 'core.rbac.manage');
        $this->grantPermission($managerRoleId, 'orders.view');
        DB::table('role_user')->insert([
            'role_id' => $managerRoleId,
            'user_id' => 100,
            'tenant_id' => $this->tenant->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_tenant_manager_can_create_and_assign_only_permissions_they_hold(): void
    {
        $targetUserId = 200;
        DB::table('user_tenants')->insert([
            'tenant_id' => $this->tenant->id,
            'user_id' => $targetUserId,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->permission('orders.delete');

        $manager = app(TenantRoleManager::class);
        $roleId = $manager->createRole($this->actor, 'analyst', 'Analyst');
        $manager->syncPermissions($this->actor, $roleId, ['orders.view']);
        $manager->assignRole($this->actor, $targetUserId, $roleId);

        $context = app(TenantContext::class);
        $access = app(CoreAccess::class);
        self::assertTrue($access->allows($this->user($targetUserId), 'orders.view'));

        try {
            $manager->syncPermissions($this->actor, $roleId, ['orders.delete']);
            self::fail('A role manager must not grant permissions they do not have.');
        } catch (AuthorizationException) {
            self::assertTrue($access->allows($this->user($targetUserId), 'orders.view'));
        }

        $manager->revokeRole($this->actor, $targetUserId, $roleId);

        self::assertFalse($access->allows($this->user($targetUserId), 'orders.view'));
        self::assertDatabaseHas('core_audit_events', [
            'tenant_id' => $this->tenant->id,
            'actor_id' => 100,
            'event' => 'core.rbac.role_revoked',
        ]);
        self::assertSame((int) $this->tenant->id, $context->tenantId());
    }

    public function test_last_tenant_rbac_manager_cannot_remove_their_management_permission(): void
    {
        $ownerRoleId = (int) DB::table('roles')->where('tenant_id', $this->tenant->id)->where('name', 'owner')->value('id');

        $this->expectException(LogicException::class);
        app(TenantRoleManager::class)->syncPermissions($this->actor, $ownerRoleId, ['orders.view']);
    }

    public function test_last_manager_role_cannot_be_deleted_but_other_roles_can(): void
    {
        $manager = app(TenantRoleManager::class);
        $ownerRoleId = (int) DB::table('roles')->where('tenant_id', $this->tenant->id)->where('name', 'owner')->value('id');

        try {
            $manager->deleteRole($this->actor, $ownerRoleId);
            self::fail('The last tenant manager role must be retained.');
        } catch (LogicException) {
            self::assertDatabaseHas('roles', ['id' => $ownerRoleId]);
        }

        $roleId = $manager->createRole($this->actor, 'analyst', 'Analyst');
        $manager->deleteRole($this->actor, $roleId);

        self::assertDatabaseMissing('roles', ['id' => $roleId]);
    }

    private function role(string $name): int
    {
        return DB::table('roles')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'name' => $name,
            'label' => ucfirst($name),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function grantPermission(int $roleId, string $name): void
    {
        $permissionId = $this->permission($name);

        DB::table('permission_role')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
        ]);
    }

    private function permission(string $name): int
    {
        $existing = DB::table('permissions')->where('name', $name)->value('id');

        if ($existing !== null) {
            return (int) $existing;
        }

        return DB::table('permissions')->insertGetId([
            'name' => $name,
            'label' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function user(int $id): Authenticatable
    {
        return new class($id) implements Authenticatable
        {
            public function __construct(private readonly int $id) {}

            public function getAuthIdentifierName(): string
            {
                return 'id';
            }

            public function getAuthIdentifier(): mixed
            {
                return $this->id;
            }

            public function getAuthPasswordName(): string
            {
                return 'password';
            }

            public function getAuthPassword(): ?string
            {
                return null;
            }

            public function getRememberToken(): ?string
            {
                return null;
            }

            public function setRememberToken($value): void {}

            public function getRememberTokenName(): string
            {
                return 'remember_token';
            }
        };
    }
}
