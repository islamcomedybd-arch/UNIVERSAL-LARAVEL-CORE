<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Adapters;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Universal\AiMessaging\Contracts\ChannelAdapter;
use Universal\AiMessaging\DTO\OutboundMessage;

abstract class MetaGraphChannelAdapter implements ChannelAdapter
{
    abstract protected function endpointId(array $credentials): string;

    abstract protected function payload(string $recipientId, OutboundMessage $message): array;

    public function send(string $recipientId, OutboundMessage $message, array $credentials, array $settings = []): string
    {
        $token = (string) ($credentials['access_token'] ?? '');
        $endpointId = $this->endpointId($credentials);
        if ($token === '' || $endpointId === '') {
            throw new RuntimeException('Meta channel access token or account identifier is missing.');
        }

        $version = (string) config('ai-messaging.channels.meta_graph_version', 'v22.0');
        $response = Http::withToken($token)->acceptJson()->asJson()->timeout(15)
            ->post("https://graph.facebook.com/{$version}/{$endpointId}/messages", $this->payload($recipientId, $message));

        if (! $response->successful()) {
            throw new RuntimeException('Meta Graph message delivery failed with HTTP '.$response->status().'.');
        }

        $id = $response->json('message_id') ?? $response->json('messages.0.id');
        if (! is_string($id) || $id === '') {
            throw new RuntimeException('Meta Graph API did not return a message identifier.');
        }

        return $id;
    }
}