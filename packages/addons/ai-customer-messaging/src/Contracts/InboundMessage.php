<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Contracts;

final readonly class InboundMessage
{
    public function __construct(
        public int $tenantId,
        public int $channelId,
        public string $contactId,
        public string $text,
        public ?string $providerMessageId = null,
        public ?string $customerName = null,
        public bool $followUpOptIn = false,
    ) {
        if ($tenantId < 1 || $channelId < 1 || trim($contactId) === '' || trim($text) === '') {
            throw new \InvalidArgumentException('Inbound message identity and text are required.');
        }
    }
}