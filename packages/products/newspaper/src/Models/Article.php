<?php

declare(strict_types=1);

namespace Universal\Newspaper\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;
use Universal\Core\Tenancy\TenantContext;
use Universal\Core\Concerns\BelongsToCoreTenant;

final class Article extends Model
{
    use BelongsToCoreTenant;
    use SoftDeletes;

    protected $table = 'newspaper_articles';
    protected $fillable = [
        'section_id', 'author_id', 'editor_id', 'title', 'slug', 'subtitle',
        'excerpt', 'body', 'status', 'featured_image', 'seo_title',
        'seo_description', 'is_featured', 'comments_enabled', 'submitted_at',
        'reviewed_at', 'scheduled_at', 'published_at', 'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'comments_enabled' => 'boolean',
            'submitted_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'scheduled_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ArticleRevision::class, 'article_id')->latest();
    }

    public function tags(): BelongsToMany
    {
        $tenantId = app(TenantContext::class)->tenantId();

        if ($tenantId === null) {
            throw new LogicException('A tenant context is required to access newspaper article tags.');
        }

        return $this->belongsToMany(Tag::class, 'newspaper_article_tag', 'article_id', 'tag_id')
            ->withPivot('tenant_id')
            ->withPivotValue('tenant_id', $tenantId);
    }
}
