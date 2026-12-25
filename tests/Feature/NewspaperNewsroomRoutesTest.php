<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;
use Universal\Core\Models\Tenant;

require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/Http/Middleware/EnsureNewspaperPermission.php';
require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/Http/Middleware/EnsureNewspaperTenant.php';
require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/Http/Controllers/TenantSelectionController.php';
require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/Models/Section.php';
require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/Models/Article.php';
require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/Models/ArticleRevision.php';
require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/Models/Tag.php';
require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/Editorial/EditorialWorkflowManager.php';
require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/Http/Controllers/NewsroomController.php';
require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/Http/Controllers/ArticleController.php';

final class NewspaperNewsroomRoutesTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $reporter;

    private int $sectionId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['router']->aliasMiddleware(
            'newspaper.tenant',
            \Universal\Newspaper\Http\Middleware\EnsureNewspaperTenant::class,
        );
        $this->app['router']->aliasMiddleware(
            'newspaper.permission',
            \Universal\Newspaper\Http\Middleware\EnsureNewspaperPermission::class,
        );
        $this->app['view']->addNamespace(
            'newspaper',
            dirname(__DIR__, 2).'/packages/products/newspaper/resources/views',
        );

        require dirname(__DIR__, 2).'/packages/products/newspaper/routes/web.php';
        self::assertTrue(Route::has('newspaper.tenant.select.store'));

        $this->tenant = Tenant::query()->create(['name' => 'Newsroom UI', 'slug' => 'newsroom-ui']);
        $this->reporter = User::factory()->create();

        DB::table('user_tenants')->insert([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->reporter->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = DB::table('roles')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'name' => 'newsroom-reporter',
            'label' => 'Newsroom Reporter',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permissions = [
            'newspaper.editorial.view',
            'newspaper.articles.create',
            'newspaper.articles.edit',
            'newspaper.articles.submit',
            'newspaper.articles.review',
            'newspaper.articles.publish',
            'newspaper.articles.archive',
        ];
        foreach ($permissions as $permission) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => $permission,
                'label' => $permission,
                'group' => 'newspaper',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('permission_role')->insert([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }
        DB::table('role_user')->insert([
            'role_id' => $roleId,
            'user_id' => $this->reporter->id,
            'tenant_id' => $this->tenant->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require dirname(__DIR__, 2).'/packages/products/newspaper/database/migrations/2026_12_25_000001_create_newspaper_editorial_tables.php';
        $migration->up();

        $this->sectionId = DB::table('newspaper_sections')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'name' => 'National',
            'slug' => 'national',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_reporter_can_open_newsroom_and_create_a_tenant_scoped_draft(): void
    {
        $this->actingAs($this->reporter)
            ->post(route('newspaper.tenant.select.store'), ['tenant_id' => $this->tenant->id])
            ->assertRedirect(route('newspaper.newsroom'));

        $this->get(route('newspaper.newsroom'))
            ->assertOk()
            ->assertSee('Editorial desk');

        $this->post(route('newspaper.articles.store'), [
                'section_id' => $this->sectionId,
                'title' => 'A new local headline',
                'subtitle' => 'Newsroom test',
                'excerpt' => 'A short summary.',
                'body' => str_repeat('A detailed news story. ', 4),
                'seo_title' => 'Local headline',
                'seo_description' => 'A test news description.',
                'is_featured' => '1',
                'comments_enabled' => '1',
            ])
            ->assertRedirect();

        self::assertDatabaseHas('newspaper_articles', [
            'tenant_id' => $this->tenant->id,
            'author_id' => $this->reporter->id,
            'section_id' => $this->sectionId,
            'slug' => 'a-new-local-headline',
            'status' => 'draft',
            'is_featured' => true,
        ]);
    }

    public function test_reporter_edits_create_a_revision_before_updating_the_article(): void
    {
        $articleId = DB::table('newspaper_articles')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'section_id' => $this->sectionId,
            'author_id' => $this->reporter->id,
            'title' => 'Original headline',
            'slug' => 'original-headline',
            'body' => str_repeat('Original article text. ', 4),
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->reporter)
            ->post(route('newspaper.tenant.select.store'), ['tenant_id' => $this->tenant->id])
            ->assertRedirect(route('newspaper.newsroom'));

        $this->put(route('newspaper.articles.update', $articleId), [
                'section_id' => $this->sectionId,
                'title' => 'Updated headline',
                'excerpt' => 'Updated summary.',
                'body' => str_repeat('Updated article text. ', 4),
                'change_note' => 'Corrected headline and copy.',
            ])
            ->assertRedirect();

        self::assertDatabaseHas('newspaper_article_revisions', [
            'tenant_id' => $this->tenant->id,
            'article_id' => $articleId,
            'editor_id' => $this->reporter->id,
            'title' => 'Original headline',
        ]);
        self::assertDatabaseHas('newspaper_articles', [
            'id' => $articleId,
            'title' => 'Updated headline',
            'slug' => 'updated-headline',
        ]);
    }

    public function test_article_create_rejects_a_section_from_another_tenant(): void
    {
        $otherTenant = Tenant::query()->create(['name' => 'Foreign newsroom', 'slug' => 'foreign-newsroom']);
        $otherSectionId = DB::table('newspaper_sections')->insertGetId([
            'tenant_id' => $otherTenant->id,
            'name' => 'Foreign',
            'slug' => 'foreign',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->reporter)
            ->post(route('newspaper.tenant.select.store'), ['tenant_id' => $this->tenant->id])
            ->assertRedirect(route('newspaper.newsroom'));

        $this->post(route('newspaper.articles.store'), [
                'section_id' => $otherSectionId,
                'title' => 'Should not be created',
                'body' => str_repeat('This article should be rejected. ', 3),
            ])
            ->assertSessionHasErrors('section_id');

        self::assertDatabaseMissing('newspaper_articles', ['slug' => 'should-not-be-created']);
    }

    public function test_tenant_member_without_newsroom_permission_is_forbidden(): void
    {
        $viewer = User::factory()->create();
        DB::table('user_tenants')->insert([
            'tenant_id' => $this->tenant->id,
            'user_id' => $viewer->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($viewer)
            ->post(route('newspaper.tenant.select.store'), ['tenant_id' => $this->tenant->id])
            ->assertRedirect(route('newspaper.newsroom'));

        $this->get(route('newspaper.newsroom'))
            ->assertForbidden();
    }

    public function test_selected_tenant_is_revalidated_on_every_newsroom_request(): void
    {
        $this->actingAs($this->reporter)
            ->post(route('newspaper.tenant.select.store'), ['tenant_id' => $this->tenant->id])
            ->assertRedirect(route('newspaper.newsroom'));

        DB::table('user_tenants')
            ->where('tenant_id', $this->tenant->id)
            ->where('user_id', $this->reporter->id)
            ->update(['status' => 'suspended']);

        $this->get(route('newspaper.newsroom'))
            ->assertRedirect(route('newspaper.tenant.select'));
    }

    public function test_user_cannot_select_a_tenant_without_active_membership(): void
    {
        $otherTenant = Tenant::query()->create(['name' => 'Unjoined newsroom', 'slug' => 'unjoined-newsroom']);

        $this->actingAs($this->reporter)
            ->post(route('newspaper.tenant.select.store'), ['tenant_id' => $otherTenant->id])
            ->assertSessionHasErrors('tenant_id');

        $this->get(route('newspaper.newsroom'))
            ->assertRedirect(route('newspaper.tenant.select'));
    }

    public function test_unverified_user_cannot_access_newsroom(): void
    {
        $unverified = User::factory()->unverified()->create();
        DB::table('user_tenants')->insert([
            'tenant_id' => $this->tenant->id,
            'user_id' => $unverified->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($unverified)
            ->get(route('newspaper.newsroom'))
            ->assertRedirect(route('verification.notice'));
    }
}
