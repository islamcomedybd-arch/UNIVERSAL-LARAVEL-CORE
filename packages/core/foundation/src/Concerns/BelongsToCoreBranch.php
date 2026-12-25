<?php

declare(strict_types=1);

namespace Universal\Core\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Universal\Core\Tenancy\TenantContext;

trait BelongsToCoreBranch
{
    use BelongsToCoreTenant;

    public static function bootBelongsToCoreBranch(): void
    {
        static::addGlobalScope('core_branch', function (Builder $builder): void {
            $context = app(TenantContext::class);
            $tenantId = $context->tenantId();
            $branchId = $context->branchId();

            if ($tenantId === null || $branchId === null) {
                $builder->whereRaw('1 = 0');

                return;
            }

            $model = $builder->getModel();
            $builder
                ->where($model->qualifyColumn('tenant_id'), $tenantId)
                ->where($model->qualifyColumn('branch_id'), $branchId);
        });

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);
            $tenantId = $context->tenantId();
            $branchId = $context->branchId();

            if ($tenantId === null || $branchId === null) {
                throw new LogicException('A tenant and branch context are required to create branch-owned records.');
            }

            $recordBranchId = $model->getAttribute('branch_id');

            if ($recordBranchId !== null && (int) $recordBranchId !== $branchId) {
                throw new LogicException('The record branch must match the current branch context.');
            }

            $model->setAttribute('branch_id', $branchId);
        });

        static::updating(function (Model $model): void {
            $context = app(TenantContext::class);
            $tenantId = $context->tenantId();
            $branchId = $context->branchId();

            if (
                $tenantId === null
                || $branchId === null
                || (int) $model->getOriginal('tenant_id') !== $tenantId
                || (int) $model->getAttribute('tenant_id') !== $tenantId
                || (int) $model->getOriginal('branch_id') !== $branchId
                || (int) $model->getAttribute('branch_id') !== $branchId
            ) {
                throw new LogicException('Branch-owned records cannot be moved outside the current branch context.');
            }
        });
    }
}
