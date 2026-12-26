<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Adapters;

use Illuminate\Support\Str;
use Universal\AiMessaging\Contracts\ChannelAdapter;
use Universal\AiMessaging\DTO\OutboundMessage;

final class WebsiteChatAdapter implements ChannelAdapter
{
    public function key(): string { return 'website'; }

    public function send(string $recipientId, OutboundMessage $message, array $credentials, array $settings = []): string
    {
        // Website clients retrieve persisted outbound messages from the authenticated polling endpoint.
        return 'webchat:'.Str::uuid()->toString();
    }
}