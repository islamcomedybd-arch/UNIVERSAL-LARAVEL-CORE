<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Adapters;

use Illuminate\Support\Carbon;
use RuntimeException;
use Universal\AiMessaging\DTO\OutboundMessage;

final class WhatsAppCloudAdapter extends MetaGraphChannelAdapter
{
    public function key(): string { return 'whatsapp'; }

    protected function endpointId(array $credentials): string { return (string) ($credentials['phone_number_id'] ?? ''); }

    protected function payload(string $recipientId, OutboundMessage $message): array
    {
        $template = $message->metadata['whatsapp_template'] ?? null;
        if (is_array($template)) {
            $name = (string) ($template['name'] ?? '');
            $language = (string) ($template['language'] ?? '');
            if (preg_match('/^[a-z0-9_]{1,512}$/', $name) !== 1
                || preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/', $language) !== 1) {
                throw new RuntimeException('A valid approved WhatsApp template name and language are required.');
            }

            $payload = [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $recipientId,
                'type' => 'template',
                'template' => [
                    'name' => $name,
                    'language' => ['code' => $language],
                ],
            ];

            $components = $template['components'] ?? [];
            if (! is_array($components)) {
                throw new RuntimeException('WhatsApp template components must be an array.');
            }
            if ($components !== []) {
                $payload['template']['components'] = $components;
            }

            return $payload;
        }

        $expiresAt = $message->metadata['customer_service_window_expires_at'] ?? null;
        if (! is_string($expiresAt) || $expiresAt === '') {
            throw new RuntimeException('WhatsApp free-form messages require a verified customer-service-window expiry; use an approved template outside the 24-hour window.');
        }

        try {
            $windowExpiresAt = Carbon::parse($expiresAt);
        } catch (\Throwable) {
            throw new RuntimeException('The WhatsApp customer-service-window expiry is invalid.');
        }

        if (now()->greaterThanOrEqualTo($windowExpiresAt)) {
            throw new RuntimeException('The WhatsApp 24-hour customer-service window has expired; use an approved template message.');
        }

        return [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $recipientId,
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $message->text],
        ];
    }
}
