<?php

declare(strict_types=1);

namespace Universal\Core\DTO\Payments;

final readonly class PaymentAttempt
{
    public function __construct(
        public string $provider,
        public string $status,
        public ?string $redirectUrl = null,
        public ?string $providerReference = null,
        public ?\DateTimeImmutable $expiresAt = null,
    ) {}
}
