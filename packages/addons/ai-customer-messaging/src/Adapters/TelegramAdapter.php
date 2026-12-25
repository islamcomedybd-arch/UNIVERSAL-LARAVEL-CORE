<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Adapters;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Universal\AiMessaging\Contracts\ChannelAdapter;
use Universal\AiMessaging\DTO\OutboundMessage;

final class TelegramAdapter implements ChannelAdapter
{
    public function key(): string { return 'telegram'; }

    public function send(string $recipientId, OutboundMessage $message, array $credentials, array $settings = []): string
    {
        $token = (string) ($credentials['bot_token'] ?? '');
        if ($token === '') {
            throw new RuntimeException('Telegram bot token is missing.');
        }

        $response = Http::acceptJson()->asJson()->timeout(15)
            ->post('https://api.telegram.org/bot'.$token.'/sendMessage', [
                'chat_id' => $recipientId,
                'text' => $message->text,
                'disable_web_page_preview' => true,
            ]);

        if (! $response->successful() || ! $response->json('ok')) {
            throw new RuntimeException('Telegram message delivery failed with HTTP '.$response->status().'.');
        }

        return (string) $response->json('result.message_id');
    }
}