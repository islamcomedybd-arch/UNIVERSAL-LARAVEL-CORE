<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;
use Universal\Core\Tenancy\TenantContext;
use Universal\Newspaper\Editorial\EditorialWorkflowManager;
use Universal\Newspaper\Models\Article;
use Universal\Newspaper\Models\Tag;
use Universal\Newspaper\PublicSite\PublicNewsQuery;

require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/Editorial/EditorialWorkflowManager.php';
require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/Models/Section.php';
require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/Models/Article.php';
require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/Models/Tag.php';
require_once dirname(__DIR__, 2).'/packages/products/newspaper/src/PublicSite/PublicNewsQuery.php';

final class NewspaperEditorialWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private int $tenantId;

    private int $authorId = 1101;

    private int $editorId = 1102;

    private int $articleId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Newsroom',
            'slug' => 'newsroom',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$this->authorId, $this->editorId] as $userId) {
            DB::table('user_tenants')->insert([
                'tenant_id' => $this->tenantId,
                'user_id' => $userId,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->grant($this->authorId, 'newspaper.articles.submit');
        $this->grant($this->editorId, 'newspaper.articles.review');
        $this->grant($this->editorId, 'newspaper.articles.publish');
        $this->grant($this->editorId, 'newspaper.articles.archive');

        $migration = require dirname(__DIR__, 2).'/packages/products/newspaper/database/migrations/2026_12_25_000001_create_newspaper_editorial_tables.php';
        $migration->up();

        $sectionId = DB::table('newspaper_sections')->insertGetId([
            'tenant_id' => $this->tenantId,
            'name' => 'National',
            'slug' => 'national',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->articleId = DB::table('newspaper_articles')->insertGetId([
            'tenant_id' => $this->tenantId,
            'section_id' => $sectionId,
            'author_id' => $this->authorId,
            'title' => 'Test headline',
            'slug' => 'test-headline',
            'body' => 'A sufficiently long test article body.',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_article_must_follow_author_review_schedule_publish_and_archive_flow(): void
    {
        $workflow = app(EditorialWorkflowManager::class);

        $this->asUser($this->authorId);
        $workflow->submit($this->user($this->authorId), $this->articleId);
        self::assertDatabaseHas('newspaper_articles', ['id' => $this->articleId, 'status' => 'submitted']);

        $this->asUser($this->editorId);
        try {
            $workflow->review($this->user($this->editorId), $this->articleId, 'approved');
        } catch (\Throwable $exception) {
            self::fail('A different authorized editor should be able to approve the article: '.$exception->getMessage());
        }
        self::assertDatabaseHas('newspaper_articles', [
            'id' => $this->articleId,
            'status' => 'approved',
            'editor_id' => $this->editorId,
        ]);

        $publishAt = now()->addHour();
        $workflow->schedule($this->user($this->editorId), $this->articleId, $publishAt);
        self::assertDatabaseHas('newspaper_articles', ['id' => $this->articleId, 'status' => 'scheduled']);

        try {
            $workflow->publish($this->user($this->editorId), $this->articleId);
            self::fail('A scheduled article must not publish before its scheduled time.');
        } catch (LogicException) {
            self::assertDatabaseHas('newspaper_articles', ['id' => $this->articleId, 'status' => 'scheduled']);
        }

        Carbon::setTestNow($publishAt);
        $workflow->publish($this->user($this->editorId), $this->articleId);
        self::assertDatabaseHas('newspaper_articles', ['id' => $this->articleId, 'status' => 'published']);
        $workflow->archive($this->user($this->editorId), $this->articleId);
        self::assertDatabaseHas('newspaper_articles', ['id' => $this->articleId, 'status' => 'archived']);
        Carbon::setTestNow();
    }

    public function test_author_cannot_review_or_approve_their_own_article(): void
    {
        $workflow = app(EditorialWorkflowManager::class);
        $this->asUser($this->authorId);
        $workflow->submit($this->user($this->authorId), $this->articleId);

        $this->expectException(AuthorizationException::class);
        $workflow->review($this->user($this->authorId), $this->articleId, 'approved');
    }

    public function test_invalid_review_decisions_and_cross_tenant_article_ids_are_rejected(): void
    {
        $workflow = app(EditorialWorkflowManager::class);
        $this->asUser($this->editorId);

        try {
            $workflow->review($this->user($this->editorId), $this->articleId, 'published');
            self::fail('Invalid review decisions must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertDatabaseHas('newspaper_articles', ['id' => $this->articleId, 'status' => 'draft']);
        }

        $this->expectException(InvalidArgumentException::class);
        $workflow->publish($this->user($this->editorId), $this->articleId + 9999);
    }

    public function test_article_tag_pivot_automatically_includes_the_active_tenant(): void
    {
        $this->asUser($this->authorId);
        $article = Article::query()->findOrFail($this->articleId);
        $tag = Tag::query()->create(['name' => 'Politics', 'slug' => 'politics']);

        $article->tags()->attach($tag->getKey());

        self::assertDatabaseHas('newspaper_article_tag', [
            'tenant_id' => $this->tenantId,
            'article_id' => $this->articleId,
            'tag_id' => $tag->getKey(),
        ]);
        self::assertSame(1, $article->tags()->count());
    }

    public function test_database_rejects_an_article_author_from_another_tenant(): void
    {
        $otherTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Other Newsroom',
            'slug' => 'other-newsroom',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_tenants')->insert([
            'tenant_id' => $otherTenantId,
            'user_id' => 2201,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $sectionId = (int) DB::table('newspaper_articles')->where('id', $this->articleId)->value('section_id');

        $this->expectException(QueryException::class);
        DB::table('newspaper_articles')->insert([
            'tenant_id' => $this->tenantId,
            'section_id' => $sectionId,
            'author_id' => 2201,
            'title' => 'Cross-tenant author',
            'slug' => 'cross-tenant-author',
            'body' => 'This insert must be rejected by the composite membership foreign key.',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_database_rejects_an_article_section_from_another_tenant(): void
    {
        $otherTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Second Newsroom',
            'slug' => 'second-newsroom',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherSectionId = DB::table('newspaper_sections')->insertGetId([
            'tenant_id' => $otherTenantId,
            'name' => 'Foreign Section',
            'slug' => 'foreign-section',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(QueryException::class);
        DB::table('newspaper_articles')->insert([
            'tenant_id' => $this->tenantId,
            'section_id' => $otherSectionId,
            'author_id' => $this->authorId,
            'title' => 'Cross-tenant section',
            'slug' => 'cross-tenant-section',
            'body' => 'This insert must be rejected by the composite section foreign key.',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_public_queries_expose_only_published_news_and_support_section_search_and_rss(): void
    {
        $this->asUser($this->authorId);
        DB::table('newspaper_articles')->where('id', $this->articleId)->update([
            'status' => 'published',
            'published_at' => now()->subMinute(),
            'is_featured' => true,
            'excerpt' => 'A sample national news report.',
        ]);

        $public = app(PublicNewsQuery::class);

        self::assertSame($this->articleId, $public->findBySlug('test-headline')?->getKey());
        self::assertSame(1, $public->latest()->total());
        self::assertSame(1, $public->featured()->total());
        self::assertSame(1, $public->bySection('national')->total());
        self::assertSame(1, $public->search('national')->total());
        self::assertCount(1, $public->rssItems());
        self::assertNull($public->findBySlug('not-published'));
    }

    public function test_public_queries_never_return_another_tenants_published_articles(): void
    {
        $otherTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Private Newsroom',
            'slug' => 'private-newsroom',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_tenants')->insert([
            'tenant_id' => $otherTenantId,
            'user_id' => 3301,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $sectionId = DB::table('newspaper_sections')->insertGetId([
            'tenant_id' => $otherTenantId,
            'name' => 'Private',
            'slug' => 'private',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('newspaper_articles')->insert([
            'tenant_id' => $otherTenantId,
            'section_id' => $sectionId,
            'author_id' => 3301,
            'title' => 'Private tenant article',
            'slug' => 'private-tenant-article',
            'body' => 'This must never be visible in another tenant public query.',
            'status' => 'published',
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->asUser($this->authorId);
        $public = app(PublicNewsQuery::class);

        self::assertSame(0, $public->latest()->total());
        self::assertNull($public->findBySlug('private-tenant-article'));
    }

    public function test_actor_without_editorial_permission_cannot_submit(): void
    {
        $workflow = app(EditorialWorkflowManager::class);
        $this->asUser($this->editorId);

        $this->expectException(AuthorizationException::class);
        $workflow->submit($this->user($this->editorId), $this->articleId);
    }

    private function grant(int $userId, string $permission): void
    {
        $roleId = DB::table('roles')->insertGetId([
            'tenant_id' => $this->tenantId,
            'name' => 'news-'.$userId.'-'.str_replace('.', '-', $permission),
            'label' => $permission,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permissionId = DB::table('permissions')->insertGetId([
            'name' => $permission,
            'label' => $permission,
            'group' => 'newspaper',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('permission_role')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
        DB::table('role_user')->insert([
            'role_id' => $roleId,
            'user_id' => $userId,
            'tenant_id' => $this->tenantId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function asUser(int $userId): void
    {
        app(TenantContext::class)->setTenant($this->tenantId, $this->user($userId));
    }

    private function user(int $id): Authenticatable
    {
        return new class($id) implements Authenticatable
        {
            public function __construct(private readonly int $id) {}

            public function getAuthIdentifierName(): string { return 'id'; }
            public function getAuthIdentifier(): mixed { return $this->id; }
            public function getAuthPasswordName(): string { return 'password'; }
            public function getAuthPassword(): ?string { return null; }
            public function getRememberToken(): ?string { return null; }
            public function setRememberToken($value): void {}
            public function getRememberTokenName(): string { return 'remember_token'; }
        };
    }
}
