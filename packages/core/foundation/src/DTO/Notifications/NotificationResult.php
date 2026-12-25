<?php

declare(strict_types=1);

namespace Universal\Core\DTO\Notifications;

final readonly class NotificationResult
{
    public function __construct(
        public bool $accepted,
        public ?string $providerMessageId = null,
        public ?string $failureCode = null,
    ) {}
}
