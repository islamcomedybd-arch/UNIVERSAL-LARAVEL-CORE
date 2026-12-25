<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;
use Universal\Core\Concerns\BelongsToCoreBranch;
use Universal\Core\Concerns\BelongsToCoreTenant;
use Universal\Core\Tenancy\TenantContext;

final class CoreTenantScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tenant_scoped_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('tenant_scoped_records');

        parent::tearDown();
    }

    public function test_queries_without_a_tenant_context_return_no_records(): void
    {
        DB::table('tenant_scoped_records')->insert([
            'tenant_id' => 10,
            'name' => 'hidden',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        self::assertSame(0, TenantScopedRecord::query()->count());
    }

    public function test_records_are_assigned_to_and_scoped_by_the_current_tenant(): void
    {
        $this->selectTenant(10);
        $tenantTenRecord = TenantScopedRecord::query()->create(['name' => 'tenant ten']);

        $this->selectTenant(20);
        $tenantTwentyRecord = TenantScopedRecord::query()->create(['name' => 'tenant twenty']);

        self::assertSame(10, $tenantTenRecord->tenant_id);
        self::assertSame(20, $tenantTwentyRecord->tenant_id);
        self::assertSame(['tenant twenty'], TenantScopedRecord::query()->pluck('name')->all());
    }

    public function test_clients_cannot_create_or_move_records_into_another_tenant(): void
    {
        $this->selectTenant(10);

        try {
            TenantScopedRecord::query()->create(['tenant_id' => 20, 'name' => 'forged']);
            self::fail('A record for another tenant must be rejected.');
        } catch (LogicException) {
            self::assertSame(0, TenantScopedRecord::withoutGlobalScopes()->count());
        }

        $record = TenantScopedRecord::query()->create(['name' => 'owned']);
        $record->tenant_id = 20;

        $this->expectException(LogicException::class);
        $record->save();
    }

    public function test_branch_owned_records_are_scoped_and_assigned_to_the_current_branch(): void
    {
        $this->selectTenantAndBranch(10, 100);
        $branchOneRecord = BranchScopedRecord::query()->create(['name' => 'branch one']);

        $this->selectTenantAndBranch(10, 200);
        $branchTwoRecord = BranchScopedRecord::query()->create(['name' => 'branch two']);

        self::assertSame(100, $branchOneRecord->branch_id);
        self::assertSame(200, $branchTwoRecord->branch_id);
        self::assertSame(['branch two'], BranchScopedRecord::query()->pluck('name')->all());
    }

    private function selectTenant(int $tenantId): void
    {
        $user = new class implements Authenticatable
        {
            public function getAuthIdentifierName(): string
            {
                return 'id';
            }

            public function getAuthIdentifier(): mixed
            {
                return 1;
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

        app(TenantContext::class)->setTenant($tenantId, $user);
    }

    private function selectTenantAndBranch(int $tenantId, int $branchId): void
    {
        $this->selectTenant($tenantId);
        app(TenantContext::class)->setBranch($branchId);
    }
}

final class TenantScopedRecord extends Model
{
    use BelongsToCoreTenant;

    protected $table = 'tenant_scoped_records';

    protected $guarded = [];
}

final class BranchScopedRecord extends Model
{
    use BelongsToCoreBranch;

    protected $table = 'tenant_scoped_records';

    protected $guarded = [];
}
