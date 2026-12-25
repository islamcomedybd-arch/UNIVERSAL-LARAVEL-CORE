<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use LogicException;
use Tests\TestCase;
use Universal\Core\Authorization\PlatformOperatorManager;

final class PlatformOperatorAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $temporaryPaths = [];

    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/core/operator', fn () => response()->noContent())
            ->middleware(['auth', 'core.operator']);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryPaths as $path) {
            if (is_dir($path)) {
                File::deleteDirectory($path);
            }
        }

        parent::tearDown();
    }

    public function test_only_verified_platform_operators_can_pass_the_operator_boundary(): void
    {
        $member = User::factory()->create();
        $operator = User::factory()->create();
        app(PlatformOperatorManager::class)->grant($operator);

        $this->actingAs($member)->get('/_test/core/operator')->assertForbidden();
        $this->actingAs($operator)->get('/_test/core/operator')->assertNoContent();

        $unverified = User::factory()->unverified()->create();
        DB::table('core_platform_operators')->insert([
            'user_id' => $unverified->id,
            'granted_by' => null,
            'created_at' => now(),
        ]);
        $this->actingAs($unverified)->get('/_test/core/operator')->assertForbidden();
    }

    public function test_console_management_requires_verified_users_and_cannot_revoke_last_operator(): void
    {
        $unverified = User::factory()->unverified()->create();

        $this->artisan('core:operator', ['action' => 'grant', 'email' => $unverified->email])
            ->assertExitCode(1);
        self::assertDatabaseMissing('core_platform_operators', ['user_id' => $unverified->id]);

        $operator = User::factory()->create();
        $this->artisan('core:operator', ['action' => 'grant', 'email' => $operator->email])
            ->assertExitCode(0);
        $this->artisan('core:operator', ['action' => 'revoke', 'email' => $operator->email])
            ->assertExitCode(1);

        self::assertDatabaseHas('core_platform_operators', ['user_id' => $operator->id]);
        self::assertDatabaseHas('core_audit_events', [
            'event' => 'core.platform_operator.granted',
            'subject_id' => (string) $operator->id,
        ]);
    }

    public function test_manager_refuses_unverified_users_and_revoke_is_idempotent_for_non_operators(): void
    {
        $manager = app(PlatformOperatorManager::class);
        $unverified = User::factory()->unverified()->create();

        try {
            $manager->grant($unverified);
            self::fail('Unverified users must not be granted operator access.');
        } catch (LogicException $exception) {
            self::assertSame('Only a verified user can be a platform operator.', $exception->getMessage());
        }

        $manager->revoke($unverified);
        self::assertDatabaseMissing('core_platform_operators', ['user_id' => $unverified->id]);
    }

    public function test_extension_manager_page_and_archive_upload_require_platform_operator_access(): void
    {
        $member = User::factory()->create();
        $this->actingAs($member)->get(route('extensions.index'))->assertForbidden();

        $operator = User::factory()->create();
        app(PlatformOperatorManager::class)->grant($operator);

        $this->actingAs($operator)
            ->get(route('extensions.index'))
            ->assertOk()
            ->assertSee('Install a signed ZIP')
            ->assertSee('Registered extensions');

        $stagingPath = storage_path('framework/testing/operator-staging-'.bin2hex(random_bytes(6)));
        $installPath = storage_path('framework/testing/operator-installed-'.bin2hex(random_bytes(6)));
        $this->temporaryPaths = [$stagingPath, $installPath];
        config([
            'universal-core.extensions.staging_path' => $stagingPath,
            'universal-core.extensions.install_path' => $installPath,
            'universal-core.extensions.public_keys' => [],
        ]);

        $this->actingAs($operator)
            ->post(route('extensions.store'), [
                'archive' => UploadedFile::fake()->create('unknown.zip', 2, 'application/zip'),
                'signature_envelope' => json_encode([
                    'key_id' => 'untrusted',
                    'sha256' => str_repeat('a', 64),
                    'signature' => 'AAAA',
                ], JSON_THROW_ON_ERROR),
            ])
            ->assertSessionHasErrors('archive');
    }
    public function test_backup_restore_gate_ability_is_limited_to_verified_platform_operators(): void
    {
        $member = User::factory()->create();
        $operator = User::factory()->create();
        app(PlatformOperatorManager::class)->grant($operator);

        $unverifiedOperator = User::factory()->unverified()->create();
        DB::table('core_platform_operators')->insert([
            'user_id' => $unverifiedOperator->id,
            'granted_by' => null,
            'created_at' => now(),
        ]);

        self::assertFalse(Gate::forUser($member)->allows('core.backups.restore', ['backup-1']));
        self::assertTrue(Gate::forUser($operator)->allows('core.backups.restore', ['backup-1']));
        self::assertFalse(Gate::forUser($unverifiedOperator)->allows('core.backups.restore', ['backup-1']));
    }

}
