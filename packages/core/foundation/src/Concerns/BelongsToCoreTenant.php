<?php

declare(strict_types=1);

namespace Universal\Core\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Universal\Core\Tenancy\TenantContext;

trait BelongsToCoreTenant
{
    public static function bootBelongsToCoreTenant(): void
    {
        static::addGlobalScope('core_tenant', function (Builder $builder): void {
            $tenantId = app(TenantContext::class)->tenantId();

            if ($tenantId === null) {
                $builder->whereRaw('1 = 0');

                return;
            }

            $builder->where($builder->getModel()->qualifyColumn('tenant_id'), $tenantId);
        });

        static::creating(function (Model $model): void {
            $tenantId = app(TenantContext::class)->tenantId();

            if ($tenantId === null) {
                throw new LogicException('A tenant context is required to create tenant-owned records.');
            }

            $recordTenantId = $model->getAttribute('tenant_id');

            if ($recordTenantId !== null && (int) $recordTenantId !== $tenantId) {
                throw new LogicException('The record tenant must match the current tenant context.');
            }

            $model->setAttribute('tenant_id', $tenantId);
        });

        static::updating(function (Model $model): void {
            $tenantId = app(TenantContext::class)->tenantId();

            if (
                $tenantId === null
                || (int) $model->getOriginal('tenant_id') !== $tenantId
                || (int) $model->getAttribute('tenant_id') !== $tenantId
            ) {
                throw new LogicException('Tenant-owned records cannot be moved outside the current tenant context.');
            }
        });
    }
}
