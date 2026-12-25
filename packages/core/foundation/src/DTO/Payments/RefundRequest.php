<?php

declare(strict_types=1);

namespace Universal\Core\DTO\Payments;

final readonly class RefundRequest
{
    public function __construct(
        public string $providerReference,
        public string $idempotencyKey,
        public ?int $amountMinor = null,
        public ?string $reason = null,
    ) {}
}
