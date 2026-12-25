<?php

declare(strict_types=1);

namespace Universal\Core\DTO\Payments;

final readonly class RefundResult
{
    public function __construct(
        public string $status,
        public ?string $providerRefundReference = null,
        public ?string $failureCode = null,
    ) {}
}
