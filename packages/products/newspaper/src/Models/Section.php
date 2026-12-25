<?php

declare(strict_types=1);

namespace Universal\Newspaper\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Universal\Core\Concerns\BelongsToCoreTenant;

final class Section extends Model
{
    use BelongsToCoreTenant;

    protected $table = 'newspaper_sections';
    protected $fillable = ['parent_id', 'name', 'slug', 'description', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class, 'section_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
