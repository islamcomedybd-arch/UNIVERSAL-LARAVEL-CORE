<?php

declare(strict_types=1);

namespace Universal\Newspaper\Models;

use Illuminate\Database\Eloquent\Model;
use Universal\Core\Concerns\BelongsToCoreTenant;

final class ArticleRevision extends Model
{
    use BelongsToCoreTenant;

    protected $table = 'newspaper_article_revisions';
    protected $fillable = ['article_id', 'editor_id', 'title', 'subtitle', 'excerpt', 'body', 'change_note'];
}
