<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Universal\Core\Models\Tenant;

final class BootstrapTenantCommand extends Command
{
    protected $signature = 'core:tenant:bootstrap {name} {slug} {ownerEmail}';

    protected $description = 'Create a tenant and assign its first owner';

    public function handle(): int
    {
        $name = trim((string) $this->argument('name'));
        $slug = strtolower(trim((string) $this->argument('slug')));
        $ownerEmail = Str::lower(trim((string) $this->argument('ownerEmail')));

        if ($name === '' || ! preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)) {
            throw new InvalidArgumentException('A tenant name and a lowercase hyphenated slug are required.');
        }

        $owner = User::query()->whereRaw('LOWER(email) = ?', [$ownerEmail])->first();

        if ($owner === null) {
            $this->components->error('Invite the owner account before bootstrapping the tenant.');

            return self::FAILURE;
        }

        if (Tenant::query()->where('slug', $slug)->exists()) {
            $this->components->error('A tenant with that slug already exists.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $slug, $owner): void {
            $tenant = Tenant::query()->create([
                'name' => $name,
                'slug' => $slug,
                'is_active' => true,
            ]);

            $permissions = [
                ['name' => 'core.rbac.manage', 'label' => 'Manage roles and permissions', 'group' => 'core'],
                ['name' => 'core.tenants.manage', 'label' => 'Manage tenant settings', 'group' => 'core'],
                ['name' => 'core.branches.manage', 'label' => 'Manage branches', 'group' => 'core'],
                ['name' => 'core.audit.view', 'label' => 'View audit events', 'group' => 'core'],
                ['name' => 'core.extensions.manage', 'label' => 'Manage extensions', 'group' => 'core'],
                ['name' => 'core.settings.manage', 'label' => 'Manage system settings', 'group' => 'core'],
            ];

            foreach ($permissions as $permission) {
                DB::table('permissions')->updateOrInsert(
                    ['name' => $permission['name']],
                    [...$permission, 'created_at' => now(), 'updated_at' => now()],
                );
            }

            $roleId = DB::table('roles')->insertGetId([
                'tenant_id' => $tenant->id,
                'name' => 'owner',
                'label' => 'Owner',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $permissionIds = DB::table('permissions')
                ->whereIn('name', array_column($permissions, 'name'))
                ->pluck('id');
            DB::table('permission_role')->insert(
                $permissionIds->map(fn (int $permissionId): array => [
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ])->all(),
            );

            DB::table('user_tenants')->insert([
                'tenant_id' => $tenant->id,
                'user_id' => $owner->getAuthIdentifier(),
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('role_user')->insert([
                'role_id' => $roleId,
                'user_id' => $owner->getAuthIdentifier(),
                'tenant_id' => $tenant->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->components->info('Tenant created and the first owner role was assigned.');

        return self::SUCCESS;
    }
}
