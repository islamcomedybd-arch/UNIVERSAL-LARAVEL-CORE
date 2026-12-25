<?php

declare(strict_types=1);

namespace Universal\\Core\\Concerns;

use Illuminate\\Database\\Eloquent\\Relations\\BelongsToMany;

trait HasCoreTenancy
{
    public function coreTenants(): BelongsToMany
    {
        return $this->belongsToMany(\\Universal\\Core\\Models\\Tenant::class, 'user_tenants')
            ->withPivot('status')
            ->withTimestamps()
            ->wherePivot('status', 'active');
    }
}