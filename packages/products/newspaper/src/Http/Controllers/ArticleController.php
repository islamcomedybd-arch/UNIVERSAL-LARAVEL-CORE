<?php

declare(strict_types=1);

namespace Universal\Newspaper\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use LogicException;
use Universal\Newspaper\Editorial\EditorialWorkflowManager;
use Universal\Newspaper\Models\Article;
use Universal\Newspaper\Models\ArticleRevision;
use Universal\Newspaper\Models\Section;

final class ArticleController
{
    public function create(): View
    {
        return view('newspaper::newsroom.form', [
            'article' => new Article(),
            'sections' => Section::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'editing' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $article = Article::query()->create([
            ...$data,
            'author_id' => $request->user()->getAuthIdentifier(),
            'slug' => $this->uniqueSlug($data['title']),
            'status' => 'draft',
        ]);

        return to_route('newspaper.articles.edit', $article)->with('status', 'Draft article created.');
    }

    public function edit(string $articleId): View
    {
        $article = $this->findArticle($articleId);
        $this->assertEditable($article);

        return view('newspaper::newsroom.form', [
            'article' => $article,
            'sections' => Section::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'editing' => true,
        ]);
    }

    public function update(Request $request, string $articleId): RedirectResponse
    {
        $article = $this->findArticle($articleId);
        $this->assertEditable($article);
        $data = $this->validated($request);

        $changeNote = $request->validate(['change_note' => ['nullable', 'string', 'max:500']])['change_note'] ?? null;

        DB::transaction(function () use ($article, $request, $data, $changeNote): void {
            $lockedArticle = Article::query()->lockForUpdate()->findOrFail($article->getKey());
            $this->assertEditable($lockedArticle);

            ArticleRevision::query()->create([
                'article_id' => $lockedArticle->getKey(),
                'editor_id' => $request->user()->getAuthIdentifier(),
                'title' => $lockedArticle->title,
                'subtitle' => $lockedArticle->subtitle,
                'excerpt' => $lockedArticle->excerpt,
                'body' => $lockedArticle->body,
                'change_note' => $changeNote,
            ]);

            $lockedArticle->update([
                ...$data,
                'slug' => $this->uniqueSlug($data['title'], (int) $lockedArticle->getKey()),
            ]);
        });

        return to_route('newspaper.articles.edit', $article)->with('status', 'Article updated and previous content saved as a revision.');
    }

    public function submit(Request $request, string $articleId, EditorialWorkflowManager $workflow): RedirectResponse
    {
        $article = $this->findArticle($articleId);
        $workflow->submit($request->user(), (int) $article->getKey());

        return to_route('newspaper.newsroom')->with('status', 'Article submitted to the editor.');
    }

    public function review(Request $request, string $articleId, EditorialWorkflowManager $workflow): RedirectResponse
    {
        $article = $this->findArticle($articleId);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'change_note' => ['nullable', 'string', 'max:500'],
        ]);
        $workflow->review($request->user(), (int) $article->getKey(), $data['decision'], $data['change_note'] ?? null);

        return to_route('newspaper.newsroom')->with('status', 'Editorial decision saved.');
    }

    public function schedule(Request $request, string $articleId, EditorialWorkflowManager $workflow): RedirectResponse
    {
        $article = $this->findArticle($articleId);
        $data = $request->validate(['publish_at' => ['required', 'date', 'after:now']]);
        $workflow->schedule($request->user(), (int) $article->getKey(), Carbon::parse($data['publish_at']));

        return to_route('newspaper.newsroom')->with('status', 'Article scheduled for publication.');
    }

    public function publish(Request $request, string $articleId, EditorialWorkflowManager $workflow): RedirectResponse
    {
        $article = $this->findArticle($articleId);
        $workflow->publish($request->user(), (int) $article->getKey());

        return to_route('newspaper.newsroom')->with('status', 'Article published.');
    }

    public function archive(Request $request, string $articleId, EditorialWorkflowManager $workflow): RedirectResponse
    {
        $article = $this->findArticle($articleId);
        $workflow->archive($request->user(), (int) $article->getKey());

        return to_route('newspaper.newsroom')->with('status', 'Article archived.');
    }

    private function findArticle(string $articleId): Article
    {
        if (! ctype_digit($articleId) || (int) $articleId < 1) {
            abort(404);
        }

        return Article::query()->findOrFail((int) $articleId);
    }

    private function validated(Request $request): array
    {
        $tenantId = app(\Universal\Core\Tenancy\TenantContext::class)->tenantId();

        $data = $request->validate([
            'section_id' => [
                'required',
                'integer',
                Rule::exists('newspaper_sections', 'id')->where(fn ($query) => $query
                    ->where('tenant_id', $tenantId)
                    ->where('is_active', true)),
            ],
            'title' => ['required', 'string', 'max:220'],
            'subtitle' => ['nullable', 'string', 'max:300'],
            'excerpt' => ['nullable', 'string', 'max:10000'],
            'body' => ['required', 'string', 'min:20', 'max:1000000'],
            'seo_title' => ['nullable', 'string', 'max:220'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'is_featured' => ['sometimes', 'boolean'],
            'comments_enabled' => ['sometimes', 'boolean'],
        ]);

        return array_merge($data, [
            'is_featured' => $request->boolean('is_featured'),
            'comments_enabled' => $request->boolean('comments_enabled', true),
        ]);
    }

    private function assertEditable(Article $article): void
    {
        if (! in_array($article->status, ['draft', 'rejected'], true)) {
            throw new LogicException('Only draft or rejected articles can be edited.');
        }
    }

    private function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title);
        $base = $base !== '' ? $base : 'news';
        $slug = Str::limit($base, 220, '');
        $suffix = 1;

        while (Article::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = Str::limit($base, 210, '').'-'.$suffix++;
        }

        return $slug;
    }
}
