<?php

declare(strict_types=1);

namespace Universal\\Core\\Tests\\Unit;

use PHPUnit\\Framework\\TestCase;
use Universal\\Core\\Tenancy\\TenantContext;

final class TenantContextTest extends TestCase
{
    public function test_branch_cannot_be_selected_before_tenant(): void
    {
        $this->expectException(\\LogicException::class);
        (new TenantContext())->setBranch(1);
    }

    public function test_selecting_a_new_tenant_clears_previous_branch(): void
    {
        $user = new class implements \\Illuminate\\Contracts\\Auth\\Authenticatable {
            public function getAuthIdentifierName(): string { return 'id'; }
            public function getAuthIdentifier(): mixed { return 1; }
            public function getAuthPasswordName(): string { return 'password'; }
            public function getAuthPassword(): ?string { return null; }
            public function getRememberToken(): ?string { return null; }
            public function setRememberToken($value): void {}
            public function getRememberTokenName(): string { return 'remember_token'; }
        };

        $context = new TenantContext();
        $context->setTenant(10, $user);
        $context->setBranch(4);
        $context->setTenant(11, $user);

        self::assertSame(11, $context->tenantId());
        self::assertNull($context->branchId());
    }
}