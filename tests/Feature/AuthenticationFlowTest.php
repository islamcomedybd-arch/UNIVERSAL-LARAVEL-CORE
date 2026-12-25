<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class AuthenticationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_is_not_public_and_dashboard_requires_verified_authentication(): void
    {
        $this->get('/register')->assertNotFound();
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_verified_invited_user_can_sign_in_and_sign_out(): void
    {
        $user = User::factory()->create([
            'email' => 'member@example.test',
            'password' => 'correct horse battery staple',
        ]);

        $this->post(route('login.store'), [
            'email' => strtoupper($user->email),
            'password' => 'correct horse battery staple',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->get(route('dashboard'))->assertOk();

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_unverified_invited_user_is_sent_to_email_verification(): void
    {
        $user = User::factory()->unverified()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    }

    public function test_invitation_command_creates_user_and_sends_setup_and_verification_links(): void
    {
        Notification::fake();

        $this->artisan('core:user:invite', [
            'email' => 'invite@example.test',
            '--name' => 'Invited User',
        ])->assertExitCode(0);

        $user = User::query()->where('email', 'invite@example.test')->firstOrFail();

        self::assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_tenant_bootstrap_creates_an_isolated_owner_with_core_permissions(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.test']);

        $unrelatedPermissionId = DB::table('permissions')->insertGetId([
            'name' => 'orders.delete',
            'label' => 'Delete orders',
            'group' => 'orders',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('core:tenant:bootstrap', [
            'name' => 'Example Organization',
            'slug' => 'example-organization',
            'ownerEmail' => $owner->email,
        ])->assertExitCode(0);

        $tenantId = (int) DB::table('tenants')
            ->where('slug', 'example-organization')
            ->value('id');
        $roleId = (int) DB::table('roles')
            ->where('tenant_id', $tenantId)
            ->where('name', 'owner')
            ->value('id');

        self::assertGreaterThan(0, $tenantId);
        self::assertDatabaseHas('user_tenants', [
            'tenant_id' => $tenantId,
            'user_id' => $owner->id,
            'status' => 'active',
        ]);
        self::assertDatabaseHas('role_user', [
            'role_id' => $roleId,
            'user_id' => $owner->id,
            'tenant_id' => $tenantId,
        ]);
        self::assertDatabaseHas('permissions', ['name' => 'core.rbac.manage']);
        self::assertDatabaseMissing('permission_role', [
            'role_id' => $roleId,
            'permission_id' => $unrelatedPermissionId,
        ]);
    }

    public function test_password_reset_link_changes_password_without_exposing_account_existence(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'reset@example.test']);

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPassword::class);

        $notification = Notification::sent($user, ResetPassword::class)->first();
        $this->post(route('password.update'), [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'new secure password',
            'password_confirmation' => 'new secure password',
        ])->assertRedirect(route('login'));

        self::assertTrue(Hash::check('new secure password', $user->fresh()->password));

        $this->post(route('password.email'), ['email' => 'unknown@example.test'])
            ->assertRedirect()
            ->assertSessionHas('status');
    }

    public function test_login_attempts_are_rate_limited_by_email_and_ip(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('login.store'), [
                'email' => 'unknown@example.test',
                'password' => 'wrong password',
            ])->assertRedirect();
        }

        $this->post(route('login.store'), [
            'email' => 'unknown@example.test',
            'password' => 'wrong password',
        ])->assertStatus(429);
    }
}
