<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Adapters;

use Universal\AiMessaging\DTO\OutboundMessage;

final class InstagramAdapter extends MetaGraphChannelAdapter
{
    public function key(): string { return 'instagram'; }

    protected function endpointId(array $credentials): string { return (string) ($credentials['instagram_business_account_id'] ?? ''); }

    protected function payload(string $recipientId, OutboundMessage $message): array
    {
        return ['recipient' => ['id' => $recipientId], 'message' => ['text' => $message->text]];
    }
}