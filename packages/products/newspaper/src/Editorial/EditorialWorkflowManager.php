<?php

declare(strict_types=1);

namespace Universal\Newspaper\Editorial;

use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Universal\Core\Audit\AuditLogger;
use Universal\Core\Authorization\CoreAccess;
use Universal\Core\Tenancy\TenantContext;

final class EditorialWorkflowManager
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly CoreAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    public function submit(Authenticatable $actor, int $articleId): void
    {
        $tenantId = $this->authorize($actor, 'newspaper.articles.submit');

        DB::transaction(function () use ($actor, $articleId, $tenantId): void {
            $article = $this->lockArticle($articleId, $tenantId);

            if ((int) $article->author_id !== (int) $actor->getAuthIdentifier()) {
                throw new AuthorizationException('Only the assigned author can submit this article.');
            }

            if (! in_array($article->status, ['draft', 'rejected'], true)) {
                throw new LogicException('Only draft or rejected articles can be submitted.');
            }

            DB::table('newspaper_articles')->where('id', $articleId)->where('tenant_id', $tenantId)->update([
                'status' => 'submitted',
                'submitted_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record('newspaper.article_submitted', 'newspaper_article', $articleId);
        });
    }

    public function review(Authenticatable $actor, int $articleId, string $decision, ?string $changeNote = null): void
    {
        $tenantId = $this->authorize($actor, 'newspaper.articles.review');

        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw new InvalidArgumentException('Editorial review decision must be approved or rejected.');
        }

        $changeNote = $changeNote === null ? null : trim($changeNote);
        if ($changeNote !== null && mb_strlen($changeNote) > 500) {
            throw new InvalidArgumentException('Editorial review notes cannot exceed 500 characters.');
        }

        DB::transaction(function () use ($actor, $articleId, $tenantId, $decision, $changeNote): void {
            $article = $this->lockArticle($articleId, $tenantId);

            if ((int) $article->author_id === (int) $actor->getAuthIdentifier()) {
                throw new AuthorizationException('Authors cannot review or approve their own articles.');
            }

            if (! in_array($article->status, ['submitted', 'in_review'], true)) {
                throw new LogicException('Only submitted articles can be reviewed.');
            }

            DB::table('newspaper_articles')->where('id', $articleId)->where('tenant_id', $tenantId)->update([
                'status' => $decision,
                'editor_id' => $actor->getAuthIdentifier(),
                'reviewed_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record('newspaper.article_'.$decision, 'newspaper_article', $articleId, [
                'change_note' => $changeNote,
            ]);
        });
    }

    public function schedule(Authenticatable $actor, int $articleId, DateTimeInterface $publishAt): void
    {
        $tenantId = $this->authorize($actor, 'newspaper.articles.publish');

        if ($publishAt <= now()) {
            throw new InvalidArgumentException('Scheduled publication must be in the future.');
        }

        DB::transaction(function () use ($actor, $articleId, $tenantId, $publishAt): void {
            $article = $this->lockArticle($articleId, $tenantId);

            if ($article->status !== 'approved') {
                throw new LogicException('Only approved articles can be scheduled.');
            }

            DB::table('newspaper_articles')->where('id', $articleId)->where('tenant_id', $tenantId)->update([
                'status' => 'scheduled',
                'scheduled_at' => $publishAt,
                'updated_at' => now(),
            ]);

            $this->audit->record('newspaper.article_scheduled', 'newspaper_article', $articleId, [
                'scheduled_at' => $publishAt->format(DATE_ATOM),
            ]);
        });
    }

    public function publish(Authenticatable $actor, int $articleId): void
    {
        $tenantId = $this->authorize($actor, 'newspaper.articles.publish');

        DB::transaction(function () use ($articleId, $tenantId): void {
            $article = $this->lockArticle($articleId, $tenantId);

            if (! in_array($article->status, ['approved', 'scheduled'], true)) {
                throw new LogicException('Only approved or scheduled articles can be published.');
            }

            if ($article->status === 'scheduled' && $article->scheduled_at !== null && now()->lt($article->scheduled_at)) {
                throw new LogicException('The scheduled publication time has not arrived.');
            }

            DB::table('newspaper_articles')->where('id', $articleId)->where('tenant_id', $tenantId)->update([
                'status' => 'published',
                'published_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record('newspaper.article_published', 'newspaper_article', $articleId);
        });
    }

    public function archive(Authenticatable $actor, int $articleId): void
    {
        $tenantId = $this->authorize($actor, 'newspaper.articles.archive');

        DB::transaction(function () use ($articleId, $tenantId): void {
            $article = $this->lockArticle($articleId, $tenantId);

            if ($article->status !== 'published') {
                throw new LogicException('Only published articles can be archived.');
            }

            DB::table('newspaper_articles')->where('id', $articleId)->where('tenant_id', $tenantId)->update([
                'status' => 'archived',
                'archived_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record('newspaper.article_archived', 'newspaper_article', $articleId);
        });
    }

    private function authorize(Authenticatable $actor, string $permission): int
    {
        $tenantId = $this->context->tenantId();
        $contextUser = $this->context->user();

        if (
            $tenantId === null
            || $contextUser === null
            || (string) $contextUser->getAuthIdentifier() !== (string) $actor->getAuthIdentifier()
        ) {
            throw new AuthorizationException('Editorial actions require the authenticated tenant-context user.');
        }

        if (! $this->access->allows($actor, $permission)) {
            throw new AuthorizationException('The actor does not hold the required editorial permission.');
        }

        return $tenantId;
    }

    private function lockArticle(int $articleId, int $tenantId): object
    {
        $article = DB::table('newspaper_articles')
            ->where('id', $articleId)
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->lockForUpdate()
            ->first();

        if ($article === null) {
            throw new InvalidArgumentException('The article does not exist in the current tenant.');
        }

        return $article;
    }
}
