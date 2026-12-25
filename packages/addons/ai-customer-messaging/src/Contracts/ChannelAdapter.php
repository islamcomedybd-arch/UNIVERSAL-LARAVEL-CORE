<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Contracts;

use Universal\AiMessaging\DTO\OutboundMessage;

interface ChannelAdapter
{
    public function key(): string;

    public function send(string $recipientId, OutboundMessage $message, array $credentials, array $settings = []): string;
}