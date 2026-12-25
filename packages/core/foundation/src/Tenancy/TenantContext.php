<?php

declare(strict_types=1);

namespace Universal\Core\Tenancy;

use Illuminate\Contracts\Auth\Authenticatable;
use LogicException;

final class TenantContext
{
    private ?int $tenantId = null;

    private ?int $branchId = null;

    private ?Authenticatable $user = null;

    public function setTenant(int $tenantId, Authenticatable $user): void
    {
        if ($tenantId < 1) {
            throw new LogicException('A valid tenant ID is required.');
        }

        $this->tenantId = $tenantId;
        $this->user = $user;
        $this->branchId = null;
    }

    public function setBranch(int $branchId): void
    {
        if ($this->tenantId === null || $branchId < 1) {
            throw new LogicException('A tenant must be selected before a branch.');
        }

        $this->branchId = $branchId;
    }

    /**
     * @return array{tenantId: ?int, branchId: ?int, user: ?Authenticatable}
     */
    public function snapshot(): array
    {
        return [
            'tenantId' => $this->tenantId,
            'branchId' => $this->branchId,
            'user' => $this->user,
        ];
    }

    /**
     * @param  array{tenantId: ?int, branchId: ?int, user: ?Authenticatable}  $snapshot
     */
    public function restore(array $snapshot): void
    {
        $this->tenantId = $snapshot['tenantId'];
        $this->branchId = $snapshot['branchId'];
        $this->user = $snapshot['user'];
    }

    public function clear(): void
    {
        $this->tenantId = null;
        $this->branchId = null;
        $this->user = null;
    }

    public function tenantId(): ?int
    {
        return $this->tenantId;
    }

    public function branchId(): ?int
    {
        return $this->branchId;
    }

    public function user(): ?Authenticatable
    {
        return $this->user;
    }

    public function hasTenant(): bool
    {
        return $this->tenantId !== null;
    }

    public function hasBranch(): bool
    {
        return $this->branchId !== null;
    }
}
