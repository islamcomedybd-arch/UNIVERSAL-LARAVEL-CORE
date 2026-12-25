<?php

declare(strict_types=1);

namespace Universal\Core\DTO\Notifications;

final readonly class NotificationMessage
{
    public function __construct(
        public string $recipient,
        public string $subject,
        public string $body,
        public string $locale = 'en',
        public array $metadata = [],
    ) {}
}
