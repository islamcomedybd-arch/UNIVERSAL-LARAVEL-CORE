<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class TenantRoleMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_global_roles_are_split_by_tenant_during_upgrade(): void
    {
        $relationshipMigration = require base_path('packages/core/foundation/database/migrations/2026_12_25_000007_enforce_tenant_relationships.php');
        $roleMigration = require base_path('packages/core/foundation/database/migrations/2026_12_25_000006_scope_roles_to_tenants.php');

        $relationshipMigration->down();
        $roleMigration->down();

        $firstTenantId = DB::table('tenants')->insertGetId([
            'name' => 'First',
            'slug' => 'first',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $secondTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Second',
            'slug' => 'second',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $roleId = DB::table('roles')->insertGetId([
            'name' => 'manager',
            'label' => 'Manager',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permissionId = DB::table('permissions')->insertGetId([
            'name' => 'orders.view',
            'label' => 'View orders',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('permission_role')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
        DB::table('role_user')->insert([
            [
                'role_id' => $roleId,
                'user_id' => 100,
                'tenant_id' => $firstTenantId,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'role_id' => $roleId,
                'user_id' => 200,
                'tenant_id' => $secondTenantId,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        self::assertSame(2, DB::table('role_user')->where('role_id', $roleId)->count());

        $roleMigration->up();

        $roles = DB::table('roles')->where('name', 'manager')->orderBy('tenant_id')->get();
        self::assertCount(2, $roles, $roles->toJson());
        self::assertSame([$firstTenantId, $secondTenantId], $roles->pluck('tenant_id')->all());
        self::assertSame(2, DB::table('permission_role')->count());
        self::assertSame(
            0,
            DB::table('role_user')
                ->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->whereColumn('roles.tenant_id', '!=', 'role_user.tenant_id')
                ->count(),
        );

        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $firstTenantId,
            'name' => 'Main',
            'code' => 'main',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branches')->insert([
            'tenant_id' => $firstTenantId,
            'branch_id' => $branchId,
            'user_id' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $relationshipMigration->up();
        self::assertSame(1, DB::table('user_branches')->count());
        self::assertSame(2, DB::table('role_user')->count());
        self::assertSame(2, DB::table('permission_role')->count());

        $relationshipMigration->down();
        $roleMigration->down();
        self::assertSame(1, DB::table('user_branches')->count());
        self::assertSame(2, DB::table('role_user')->count());
        self::assertSame(1, DB::table('permission_role')->count());

        $roleMigration->up();
        self::assertSame(2, DB::table('roles')->where('name', 'manager')->count());
        self::assertSame(2, DB::table('role_user')->count());
        self::assertSame(2, DB::table('permission_role')->count());
        $relationshipMigration->up();
    }
    public function test_rollback_refuses_to_merge_same_name_roles_with_different_permission_grants(): void
    {
        $firstTenantId = DB::table('tenants')->insertGetId([
            'name' => 'First rollback tenant',
            'slug' => 'first-rollback-tenant',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $secondTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Second rollback tenant',
            'slug' => 'second-rollback-tenant',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $firstRoleId = DB::table('roles')->insertGetId([
            'tenant_id' => $firstTenantId,
            'name' => 'manager',
            'label' => 'Manager',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $secondRoleId = DB::table('roles')->insertGetId([
            'tenant_id' => $secondTenantId,
            'name' => 'manager',
            'label' => 'Manager',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $firstPermissionId = DB::table('permissions')->insertGetId([
            'name' => 'orders.view',
            'label' => 'View orders',
            'group' => 'orders',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $secondPermissionId = DB::table('permissions')->insertGetId([
            'name' => 'orders.refund',
            'label' => 'Refund orders',
            'group' => 'orders',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('permission_role')->insert([
            ['role_id' => $firstRoleId, 'permission_id' => $firstPermissionId],
            ['role_id' => $secondRoleId, 'permission_id' => $secondPermissionId],
        ]);

        $migration = require base_path('packages/core/foundation/database/migrations/2026_12_25_000006_scope_roles_to_tenants.php');

        try {
            $migration->down();
            self::fail('Rollback must refuse to merge roles with different permission grants.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('different permissions or access state', $exception->getMessage());
        }

        self::assertSame(2, DB::table('roles')->where('name', 'manager')->count());
        self::assertSame(2, DB::table('permission_role')->count());
        self::assertSame(
            [$firstTenantId, $secondTenantId],
            DB::table('roles')->where('name', 'manager')->orderBy('tenant_id')->pluck('tenant_id')->all(),
        );
    }

}
