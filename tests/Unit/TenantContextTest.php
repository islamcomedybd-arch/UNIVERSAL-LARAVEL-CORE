<?php

declare(strict_types=1);

namespace Tests\\Unit;

use Illuminate\\Contracts\\Auth\\Authenticatable;
use LogicException;
use PHPUnit\\Framework\\TestCase;
use Universal\\Core\\Tenancy\\TenantContext;

final class TenantContextTest extends TestCase
{
    private function user(): Authenticatable
    {
        return new class implements Authenticatable {
            public function getAuthIdentifierName(): string { return 'id'; }
            public function getAuthIdentifier(): mixed { return 1; }
            public function getAuthPasswordName(): string { return 'password'; }
            public function getAuthPassword(): ?string { return null; }
            public function getRememberToken(): ?string { return null; }
            public function setRememberToken($value): void {}
            public function getRememberTokenName(): string { return 'remember_token'; }
        };
    }

    public function test_branch_requires_a_tenant_context(): void
    {
        $this->expectException(LogicException::class);
        (new TenantContext())->setBranch(1);
    }

    public function test_switching_tenant_clears_branch_context(): void
    {
        $context = new TenantContext();
        $user = $this->user();

        $context->setTenant(10, $user);
        $context->setBranch(4);
        $context->setTenant(11, $user);

        self::assertSame(11, $context->tenantId());
        self::assertNull($context->branchId());
        self::assertSame($user, $context->user());
    }
}