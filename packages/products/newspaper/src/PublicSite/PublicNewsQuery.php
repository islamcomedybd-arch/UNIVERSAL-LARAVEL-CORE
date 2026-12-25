<?php

declare(strict_types=1);

namespace Universal\Newspaper\PublicSite;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Universal\Core\Tenancy\TenantContext;
use Universal\Newspaper\Models\Article;

final class PublicNewsQuery
{
    public function __construct(private readonly TenantContext $context) {}

    public function latest(int $perPage = 20): LengthAwarePaginator
    {
        return $this->publishedQuery()->orderByDesc('published_at')->paginate($this->perPage($perPage));
    }

    public function featured(int $perPage = 12): LengthAwarePaginator
    {
        return $this->publishedQuery()
            ->where('is_featured', true)
            ->orderByDesc('published_at')
            ->paginate($this->perPage($perPage));
    }

    public function bySection(string $sectionSlug, int $perPage = 20): LengthAwarePaginator
    {
        $sectionSlug = $this->slug($sectionSlug);

        return $this->publishedQuery()
            ->whereHas('section', fn (Builder $query) => $query
                ->where('slug', $sectionSlug)
                ->where('is_active', true))
            ->orderByDesc('published_at')
            ->paginate($this->perPage($perPage));
    }

    public function search(string $term, int $perPage = 20): LengthAwarePaginator
    {
        $term = trim($term);

        if ($term === '' || mb_strlen($term) > 120) {
            throw new InvalidArgumentException('Search terms must contain between 1 and 120 characters.');
        }

        return $this->publishedQuery()
            ->where(function (Builder $query) use ($term): void {
                $query->where('title', 'like', '%'.$term.'%')
                    ->orWhere('subtitle', 'like', '%'.$term.'%')
                    ->orWhere('excerpt', 'like', '%'.$term.'%');
            })
            ->orderByDesc('published_at')
            ->paginate($this->perPage($perPage));
    }

    public function findBySlug(string $slug): ?Article
    {
        $slug = $this->slug($slug);

        return $this->publishedQuery()
            ->where('slug', $slug)
            ->first();
    }

    public function rssItems(int $limit = 50): Collection
    {
        if ($limit < 1 || $limit > 100) {
            throw new InvalidArgumentException('RSS item limits must be between 1 and 100.');
        }

        return $this->publishedQuery()
            ->orderByDesc('published_at')
            ->limit($limit)
            ->get();
    }

    private function publishedQuery(): Builder
    {
        if ($this->context->tenantId() === null) {
            throw new \LogicException('A tenant context is required to read public newspaper content.');
        }

        return Article::query()
            ->with(['section', 'tags'])
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->whereHas('section', fn (Builder $query) => $query->where('is_active', true));
    }

    private function perPage(int $perPage): int
    {
        if ($perPage < 1 || $perPage > 100) {
            throw new InvalidArgumentException('Page size must be between 1 and 100.');
        }

        return $perPage;
    }

    private function slug(string $slug): string
    {
        $slug = trim($slug);

        if (! preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)) {
            throw new InvalidArgumentException('Article and section slugs must be lowercase URL-safe identifiers.');
        }

        return $slug;
    }
}
