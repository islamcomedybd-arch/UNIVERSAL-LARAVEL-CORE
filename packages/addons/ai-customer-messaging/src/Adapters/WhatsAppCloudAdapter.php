<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Adapters;

use Universal\AiMessaging\DTO\OutboundMessage;

final class WhatsAppCloudAdapter extends MetaGraphChannelAdapter
{
    public function key(): string { return 'whatsapp'; }

    protected function endpointId(array $credentials): string { return (string) ($credentials['phone_number_id'] ?? ''); }

    protected function payload(string $recipientId, OutboundMessage $message): array
    {
        return [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $recipientId,
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $message->text],
        ];
    }
}