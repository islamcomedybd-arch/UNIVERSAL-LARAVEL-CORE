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
        public bool $followUpOptOut = false,
    ) {
        if ($tenantId < 1 || $channelId < 1 || trim($contactId) === '' || trim($text) === ''
            || mb_strlen($contactId) > 190 || mb_strlen($text) > 4000) {
            throw new \InvalidArgumentException('Inbound message identity and text are required and must fit provider limits.');
        }
    }
}