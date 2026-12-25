<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $invalidBranchMembership = DB::table('user_branches')
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'user_branches.branch_id')
                    ->on('branches.tenant_id', '=', 'user_branches.tenant_id');
            })
            ->whereNull('branches.id')
            ->exists();

        if ($invalidBranchMembership) {
            throw new RuntimeException('Cannot add tenant constraints: user_branches contains a branch from another tenant.');
        }

        $invalidRoleAssignment = DB::table('role_user')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where(function ($query): void {
                $query->whereNull('roles.tenant_id')
                    ->orWhereColumn('roles.tenant_id', '!=', 'role_user.tenant_id');
            })
            ->exists();

        if ($invalidRoleAssignment) {
            throw new RuntimeException('Cannot add tenant constraints: role_user contains a role from another tenant.');
        }

        $pivots = $this->snapshotPivots();

        Schema::table('branches', function (Blueprint $table): void {
            $table->unique(['id', 'tenant_id'], 'branches_id_tenant_id_unique');
        });

        Schema::table('user_branches', function (Blueprint $table): void {
            $table->dropForeign(['branch_id']);
            $table->foreign(['branch_id', 'tenant_id'], 'user_branches_branch_tenant_foreign')
                ->references(['id', 'tenant_id'])
                ->on('branches')
                ->cascadeOnDelete();
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->unique(['id', 'tenant_id'], 'roles_id_tenant_id_unique');
        });

        Schema::table('role_user', function (Blueprint $table): void {
            $table->dropForeign(['role_id']);
            $table->foreign(['role_id', 'tenant_id'], 'role_user_role_tenant_foreign')
                ->references(['id', 'tenant_id'])
                ->on('roles')
                ->cascadeOnDelete();
        });

        $this->restorePivots($pivots);
    }

    public function down(): void
    {
        $pivots = $this->snapshotPivots();

        Schema::table('role_user', function (Blueprint $table): void {
            $table->dropForeign(['role_id', 'tenant_id']);
            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropUnique('roles_id_tenant_id_unique');
        });

        Schema::table('user_branches', function (Blueprint $table): void {
            $table->dropForeign(['branch_id', 'tenant_id']);
            $table->foreign('branch_id')->references('id')->on('branches')->cascadeOnDelete();
        });

        Schema::table('branches', function (Blueprint $table): void {
            $table->dropUnique('branches_id_tenant_id_unique');
        });

        $this->restorePivots($pivots);
    }

    private function snapshotPivots(): array
    {
        return [
            'user_branches' => DB::table('user_branches')->get()->map(fn (object $row): array => (array) $row)->all(),
            'role_user' => DB::table('role_user')->get()->map(fn (object $row): array => (array) $row)->all(),
            'permission_role' => DB::table('permission_role')->get()->map(fn (object $row): array => (array) $row)->all(),
        ];
    }

    private function restorePivots(array $pivots): void
    {
        foreach ($pivots as $table => $rows) {
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table($table)->insertOrIgnore($chunk);
            }

            if (DB::table($table)->count() < count($rows)) {
                throw new RuntimeException("Pivot data restoration failed for {$table}.");
            }
        }
    }
};
