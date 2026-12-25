<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;
use Universal\Core\Tenancy\RestoreTenantContext;
use Universal\Core\Tenancy\TenantContext;

final class RestoreTenantContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_context_rechecks_membership_and_restores_previous_context(): void
    {
        $user = User::factory()->create();
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Organization',
            'slug' => 'organization',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_tenants')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Main',
            'code' => 'main',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branches')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $context = app(TenantContext::class);
        $originalUser = User::factory()->create();
        $originalTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Original',
            'slug' => 'original',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $context->setTenant($originalTenantId, $originalUser);
        $context->setBranch(999);

        $result = (new RestoreTenantContext($tenantId, $user->id, $branchId))->handle(
            new \stdClass,
            function (object $job) use ($context, $tenantId, $branchId, $user): string {
                self::assertSame($tenantId, $context->tenantId());
                self::assertSame($branchId, $context->branchId());
                self::assertSame($user->id, $context->user()?->getAuthIdentifier());

                return 'processed';
            },
        );

        self::assertSame('processed', $result);
        self::assertSame($originalTenantId, $context->tenantId());
        self::assertSame(999, $context->branchId());
        self::assertSame($originalUser->id, $context->user()?->getAuthIdentifier());
    }

    public function test_failed_job_restores_context_and_inactive_membership_is_rejected(): void
    {
        $user = User::factory()->create();
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Organization',
            'slug' => 'organization',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_tenants')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $context = app(TenantContext::class);
        $context->setTenant(55, $user);
        $middleware = new RestoreTenantContext($tenantId, $user->id);

        try {
            $middleware->handle(new \stdClass, function (): never {
                throw new LogicException('Job failed.');
            });
            self::fail('The job exception should be propagated.');
        } catch (LogicException $exception) {
            self::assertSame('Job failed.', $exception->getMessage());
        }

        self::assertSame(55, $context->tenantId());

        DB::table('user_tenants')->where('tenant_id', $tenantId)->update(['status' => 'suspended']);

        $this->expectException(AuthorizationException::class);
        $middleware->handle(new \stdClass, fn (): string => 'must not run');
    }
}
