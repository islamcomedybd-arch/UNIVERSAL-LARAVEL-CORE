<?php

declare(strict_types=1);

namespace Universal\AiMessaging\DTO;

final readonly class OutboundMessage
{
    public function __construct(
        public string $text,
        public array $metadata = [],
    ) {
        if (trim($text) === '' || mb_strlen($text) > 4000) {
            throw new \InvalidArgumentException('Outbound message must contain 1–4000 characters.');
        }
    }
}