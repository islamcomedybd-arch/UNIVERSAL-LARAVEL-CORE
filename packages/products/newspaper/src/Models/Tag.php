<?php

declare(strict_types=1);

namespace Universal\Newspaper\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Universal\Core\Concerns\BelongsToCoreTenant;

final class Tag extends Model
{
    use BelongsToCoreTenant;

    protected $table = 'newspaper_tags';
    protected $fillable = ['name', 'slug'];

    public function articles(): BelongsToMany
    {
        $tenantId = app(TenantContext::class)->tenantId();

        if ($tenantId === null) {
            throw new LogicException('A tenant context is required to access newspaper article tags.');
        }

        return $this->belongsToMany(Article::class, 'newspaper_article_tag', 'tag_id', 'article_id')
            ->withPivot('tenant_id')
            ->withPivotValue('tenant_id', $tenantId);
    }
}
