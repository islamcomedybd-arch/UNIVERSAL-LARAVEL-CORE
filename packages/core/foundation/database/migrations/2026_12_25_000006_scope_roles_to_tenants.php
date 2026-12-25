<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        $pivots = $this->snapshotPivots();

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropUnique('roles_name_unique');
            $table->foreignId('tenant_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });
        $this->restorePivots($pivots);

        DB::table('roles')->orderBy('id')->get()->each(function (object $role): void {
            $tenantIds = DB::table('role_user')
                ->where('role_id', $role->id)
                ->distinct()
                ->orderBy('tenant_id')
                ->pluck('tenant_id');

            if ($tenantIds->isEmpty()) {
                return;
            }

            DB::table('roles')->where('id', $role->id)->update(['tenant_id' => $tenantIds->first()]);

            foreach ($tenantIds->skip(1) as $tenantId) {
                $newRoleId = DB::table('roles')->insertGetId([
                    'tenant_id' => $tenantId,
                    'name' => $role->name,
                    'label' => $role->label,
                    'is_active' => $role->is_active,
                    'created_at' => $role->created_at,
                    'updated_at' => $role->updated_at,
                ]);

                DB::table('permission_role')
                    ->where('role_id', $role->id)
                    ->get()
                    ->each(fn (object $permission): int => DB::table('permission_role')->insertOrIgnore([
                        'permission_id' => $permission->permission_id,
                        'role_id' => $newRoleId,
                    ]));

                DB::table('role_user')
                    ->where('role_id', $role->id)
                    ->where('tenant_id', $tenantId)
                    ->update(['role_id' => $newRoleId]);
            }
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'name']);
        });
    }

    public function down(): void
    {
        $this->assertRolesCanBeMergedSafely();

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropUnique('roles_tenant_id_name_unique');
        });

        DB::table('roles')
            ->orderBy('id')
            ->get()
            ->groupBy('name')
            ->each(function ($roles): void {
                $baseRole = $roles->first();

                foreach ($roles->skip(1) as $role) {
                    DB::table('permission_role')
                        ->where('role_id', $role->id)
                        ->get()
                        ->each(fn (object $permission): int => DB::table('permission_role')->insertOrIgnore([
                            'permission_id' => $permission->permission_id,
                            'role_id' => $baseRole->id,
                        ]));

                    DB::table('role_user')
                        ->where('role_id', $role->id)
                        ->update(['role_id' => $baseRole->id]);

                    DB::table('permission_role')->where('role_id', $role->id)->delete();
                    DB::table('roles')->where('id', $role->id)->delete();
                }

                DB::table('roles')->where('id', $baseRole->id)->update(['tenant_id' => null]);
            });

        $pivots = $this->snapshotPivots();

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tenant_id');
            $table->unique('name');
        });
        $this->restorePivots($pivots);
    }

    private function assertRolesCanBeMergedSafely(): void
    {
        $duplicateNames = DB::table('roles')
            ->select('name')
            ->groupBy('name')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('name');

        foreach ($duplicateNames as $name) {
            $roles = DB::table('roles')->where('name', $name)->orderBy('id')->get();
            $expected = null;

            foreach ($roles as $role) {
                $permissions = DB::table('permission_role')
                    ->where('role_id', $role->id)
                    ->orderBy('permission_id')
                    ->pluck('permission_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();

                $accessState = [
                    'permissions' => $permissions,
                    'is_active' => (bool) $role->is_active,
                    'label' => (string) $role->label,
                ];

                if ($expected === null) {
                    $expected = $accessState;
                    continue;
                }

                if ($accessState !== $expected) {
                    throw new RuntimeException(
                        "Cannot roll back tenant-scoped roles: same-name roles [{$name}] have different permissions or access state.",
                    );
                }
            }
        }
    }

    private function snapshotPivots(): array
    {
        return [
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
