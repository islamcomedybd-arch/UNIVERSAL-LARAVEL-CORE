<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Universal\Core\Authorization\CoreAccess;
use Universal\Core\Models\Tenant;
use Universal\Core\Tenancy\TenantContext;

final class CoreAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_and_permission_checks_are_isolated_by_tenant(): void
    {
        $firstTenant = Tenant::query()->create(['name' => 'First', 'slug' => 'first']);
        $secondTenant = Tenant::query()->create(['name' => 'Second', 'slug' => 'second']);
        $roleId = DB::table('roles')->insertGetId([
            'tenant_id' => $firstTenant->id,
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
        DB::table('permission_role')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
        ]);
        DB::table('user_tenants')->insert([
            'tenant_id' => $firstTenant->id,
            'user_id' => 100,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('role_user')->insert([
            'role_id' => $roleId,
            'user_id' => 100,
            'tenant_id' => $firstTenant->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = new class implements Authenticatable
        {
            public function getAuthIdentifierName(): string
            {
                return 'id';
            }

            public function getAuthIdentifier(): mixed
            {
                return 100;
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
        $context = app(TenantContext::class);
        $access = app(CoreAccess::class);

        $context->setTenant((int) $firstTenant->id, $user);
        self::assertTrue($access->hasRole($user, 'manager'));
        self::assertTrue($access->allows($user, 'orders.view'));

        $context->setTenant((int) $secondTenant->id, $user);
        self::assertFalse($access->hasRole($user, 'manager'));
        self::assertFalse($access->allows($user, 'orders.view'));

        $context->setTenant((int) $firstTenant->id, $user);
        DB::table('tenants')->where('id', $firstTenant->id)->update(['is_active' => false]);
        self::assertFalse($access->hasRole($user, 'manager'));
        self::assertFalse($access->allows($user, 'orders.view'));

        DB::table('tenants')->where('id', $firstTenant->id)->update(['is_active' => true]);
        DB::table('user_tenants')->where('tenant_id', $firstTenant->id)->where('user_id', 100)->update(['status' => 'suspended']);
        self::assertFalse($access->hasRole($user, 'manager'));
        self::assertFalse($access->allows($user, 'orders.view'));
    }

    public function test_database_rejects_branch_and_role_memberships_crossing_tenants(): void
    {
        $firstTenant = Tenant::query()->create(['name' => 'First', 'slug' => 'first']);
        $secondTenant = Tenant::query()->create(['name' => 'Second', 'slug' => 'second']);
        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $firstTenant->id,
            'name' => 'Main',
            'code' => 'main',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $roleId = DB::table('roles')->insertGetId([
            'tenant_id' => $firstTenant->id,
            'name' => 'manager',
            'label' => 'Manager',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            DB::table('user_branches')->insert([
                'tenant_id' => $secondTenant->id,
                'branch_id' => $branchId,
                'user_id' => 100,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            self::fail('A branch membership cannot cross tenant boundaries.');
        } catch (QueryException) {
            self::assertDatabaseCount('user_branches', 0);
        }

        $this->expectException(QueryException::class);
        DB::table('role_user')->insert([
            'role_id' => $roleId,
            'user_id' => 100,
            'tenant_id' => $secondTenant->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
