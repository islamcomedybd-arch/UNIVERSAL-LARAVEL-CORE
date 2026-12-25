<?php

declare(strict_types=1);

namespace Universal\Core\DTO\Payments;

final readonly class WebhookVerification
{
    public function __construct(
        public bool $valid,
        public string $eventId,
        public string $eventType,
        public string $paymentReference,
        public string $status,
        public int $amountMinor,
        public string $currency,
    ) {}
}
