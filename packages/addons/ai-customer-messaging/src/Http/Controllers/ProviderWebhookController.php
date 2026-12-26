<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Universal\AiMessaging\Contracts\InboundMessage;
use Universal\AiMessaging\Services\CustomerMessageOrchestrator;

final class ProviderWebhookController
{
    public function verify(Request $request, int $channel): Response
    {
        $record = $this->channel($channel, false);
        abort_unless(in_array($record->provider, ['messenger', 'instagram', 'whatsapp'], true), 404);
        $credentials = $this->credentials($record);
        $mode = (string) $request->query('hub_mode', $request->query('hub.mode', ''));
        $token = (string) $request->query('hub_verify_token', $request->query('hub.verify_token', ''));
        $challenge = (string) $request->query('hub_challenge', $request->query('hub.challenge', ''));
        $expected = (string) ($credentials['webhook_verify_token'] ?? '');

        abort_unless($mode === 'subscribe' && $expected !== '' && hash_equals($expected, $token) && $challenge !== '', 403);

        DB::table('ai_messaging_channels')->where('id', $channel)->update([
            'last_verified_at' => now(),
            'updated_at' => now(),
        ]);

        return response($challenge, Response::HTTP_OK)->header('Content-Type', 'text/plain');
    }

    public function handle(Request $request, int $channel, CustomerMessageOrchestrator $orchestrator): JsonResponse
    {
        $record = $this->channel($channel);
        $credentials = $this->credentials($record);
        $raw = $request->getContent();

        if ($record->provider === 'telegram') {
            $secret = (string) ($credentials['telegram_webhook_secret'] ?? '');
            $provided = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');
            abort_unless($secret !== '' && $provided !== '' && hash_equals($secret, $provided), 401, 'Invalid Telegram webhook secret.');
        } else {
            $secret = (string) ($credentials['app_secret'] ?? '');
            $provided = (string) $request->header('X-Hub-Signature-256', '');
            abort_unless($secret !== '' && preg_match('/^sha256=[a-f0-9]{64}$/i', $provided) === 1, 401, 'Invalid Meta webhook signature.');
            $expected = 'sha256='.hash_hmac('sha256', $raw, $secret);
            abort_unless(hash_equals($expected, strtolower($provided)), 401, 'Invalid Meta webhook signature.');
        }

        $payload = json_decode($raw, true);
        abort_unless(is_array($payload), 400, 'Invalid webhook payload.');

        $messages = match ($record->provider) {
            'telegram' => $this->telegramMessages($payload, $channel),
            'whatsapp' => $this->whatsappMessages($payload, $channel, $credentials),
            'messenger', 'instagram' => $this->metaMessages($payload, $channel, $record->provider, $credentials),
            default => [],
        };
        $statusesUpdated = match ($record->provider) {
            'whatsapp' => $this->processWhatsAppStatuses($payload, (int) $record->tenant_id, $credentials),
            'messenger', 'instagram' => $this->processMetaReceipts($payload, (int) $record->tenant_id, $channel, $record->provider, $credentials),
            default => 0,
        };

        $accepted = 0;
        foreach ($messages as $message) {
            $orchestrator->receive(new InboundMessage(
                (int) $record->tenant_id,
                $channel,
                $message['contact_id'],
                $message['text'],
                $message['provider_message_id'],
                $message['customer_name'],
            ));
            $accepted++;
        }

        return response()->json([
            'status' => 'accepted',
            'accepted' => $accepted,
            'ignored' => max(0, $this->eventCount($payload, $record->provider) - $accepted - $statusesUpdated),
            'statuses_updated' => $statusesUpdated,
        ], Response::HTTP_ACCEPTED);
    }

    private function channel(int $channel, bool $requireEnabled = true): object
    {
        $query = DB::table('ai_messaging_channels')
            ->where('id', $channel)
            ->whereIn('provider', ['messenger', 'instagram', 'whatsapp', 'telegram']);
        if ($requireEnabled) {
            $query->where('is_enabled', true);
        }
        $record = $query->first();

        abort_if($record === null || ! is_string($record->credentials_ciphertext), 404, 'Provider channel not found.');
        return $record;
    }

    private function credentials(object $record): array
    {
        try {
            $credentials = json_decode(Crypt::decrypt($record->credentials_ciphertext), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            abort(401, 'Provider credentials are unavailable.');
        }

        abort_unless(is_array($credentials), 401, 'Provider credentials are unavailable.');
        return $credentials;
    }

    private function telegramMessages(array $payload, int $channel): array
    {
        $event = $payload['message'] ?? $payload['edited_message'] ?? null;
        if (! is_array($event) || ! is_array($event['chat'] ?? null) || ! is_string($event['text'] ?? null)) {
            return [];
        }

        $chatId = (string) ($event['chat']['id'] ?? '');
        $nativeId = (string) ($event['message_id'] ?? '');
        if ($chatId === '' || $nativeId === '' || trim($event['text']) === '' || mb_strlen($event['text']) > 4000) {
            return [];
        }

        return [$this->normalized('telegram', $channel, $chatId, $nativeId, $event['text'], $event['from']['first_name'] ?? null)];
    }

    private function whatsappMessages(array $payload, int $channel, array $credentials): array
    {
        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return [];
        }

        $messages = [];
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = $change['value'] ?? [];
                $phoneId = (string) ($value['metadata']['phone_number_id'] ?? '');
                if (isset($credentials['phone_number_id']) && ! hash_equals((string) $credentials['phone_number_id'], $phoneId)) {
                    continue;
                }
                $names = [];
                foreach ((array) ($value['contacts'] ?? []) as $contact) {
                    if (isset($contact['wa_id'], $contact['profile']['name'])) {
                        $names[(string) $contact['wa_id']] = (string) $contact['profile']['name'];
                    }
                }
                foreach ((array) ($value['messages'] ?? []) as $message) {
                    $text = $message['text']['body'] ?? null;
                    $contact = (string) ($message['from'] ?? '');
                    $nativeId = (string) ($message['id'] ?? '');
                    if (! is_string($text) || trim($text) === '' || mb_strlen($text) > 4000 || $contact === '' || $nativeId === '') {
                        continue;
                    }
                    $messages[] = $this->normalized('whatsapp', $channel, $contact, $nativeId, $text, $names[$contact] ?? null);
                }
            }
        }

        return $messages;
    }

    private function metaMessages(array $payload, int $channel, string $provider, array $credentials): array
    {
        $expectedObject = $provider === 'instagram' ? 'instagram' : 'page';
        if (($payload['object'] ?? null) !== $expectedObject) {
            return [];
        }

        $messages = [];
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['messaging'] ?? []) as $event) {
                $message = $event['message'] ?? [];
                if (! is_array($message) || isset($message['is_echo']) || ! is_string($message['text'] ?? null)) {
                    continue;
                }
                $recipient = (string) ($event['recipient']['id'] ?? '');
                $expectedAccount = (string) ($provider === 'instagram'
                    ? ($credentials['instagram_business_account_id'] ?? '')
                    : ($credentials['page_id'] ?? ''));
                if ($expectedAccount !== '' && ! hash_equals($expectedAccount, $recipient)) {
                    continue;
                }
                $contact = (string) ($event['sender']['id'] ?? '');
                $nativeId = (string) ($message['mid'] ?? '');
                $text = $message['text'];
                if ($contact === '' || $nativeId === '' || trim($text) === '' || mb_strlen($text) > 4000) {
                    continue;
                }
                $messages[] = $this->normalized($provider, $channel, $contact, $nativeId, $text, null);
            }
        }

        return $messages;
    }

    private function processMetaReceipts(array $payload, int $tenantId, int $channelId, string $provider, array $credentials): int
    {
        $expectedObject = $provider === 'instagram' ? 'instagram' : 'page';
        if (($payload['object'] ?? null) !== $expectedObject) {
            return 0;
        }

        $updated = 0;
        $expectedAccount = (string) ($provider === 'instagram'
            ? ($credentials['instagram_business_account_id'] ?? '')
            : ($credentials['page_id'] ?? ''));

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['messaging'] ?? []) as $event) {
                if (! is_array($event)) {
                    continue;
                }
                $contactId = (string) ($event['sender']['id'] ?? '');
                $recipientId = (string) ($event['recipient']['id'] ?? '');
                if ($contactId === '' || ($expectedAccount !== '' && ! hash_equals($expectedAccount, $recipientId))) {
                    continue;
                }

                $delivery = is_array($event['delivery'] ?? null) ? $event['delivery'] : [];
                $mids = array_values(array_filter((array) ($delivery['mids'] ?? []), 'is_string'));
                foreach ($mids as $messageId) {
                    $updated += $this->updateMetaReceipt($tenantId, $channelId, $contactId, $messageId, 'delivered', $delivery['watermark'] ?? null);
                }
                if ($mids === [] && isset($delivery['watermark']) && is_numeric($delivery['watermark'])) {
                    $updated += $this->updateMetaReceipt($tenantId, $channelId, $contactId, null, 'delivered', $delivery['watermark']);
                }

                $read = is_array($event['read'] ?? null) ? $event['read'] : [];
                if (isset($read['watermark']) && is_numeric($read['watermark'])) {
                    $updated += $this->updateMetaReceipt($tenantId, $channelId, $contactId, null, 'read', $read['watermark']);
                }
            }
        }

        return $updated;
    }

    private function updateMetaReceipt(
        int $tenantId,
        int $channelId,
        string $contactId,
        ?string $providerMessageId,
        string $status,
        mixed $watermark,
    ): int {
        $query = DB::table('ai_messaging_messages as messages')
            ->join('ai_messaging_conversations as conversations', function ($join): void {
                $join->on('conversations.id', '=', 'messages.conversation_id')
                    ->on('conversations.tenant_id', '=', 'messages.tenant_id');
            })
            ->where('messages.tenant_id', $tenantId)
            ->where('messages.direction', 'outbound')
            ->where('conversations.channel_id', $channelId)
            ->where('conversations.external_contact_id', $contactId);

        if ($providerMessageId !== null) {
            $query->where('messages.provider_message_id', $providerMessageId);
        } elseif (is_numeric($watermark)) {
            $query->whereNotNull('messages.sent_at')
                ->where('messages.sent_at', '<=', Carbon::createFromTimestamp((int) floor(((float) $watermark) / 1000)));
        } else {
            return 0;
        }

        $rows = $query->get(['messages.id', 'messages.delivery_status', 'messages.metadata']);
        $updated = 0;
        foreach ($rows as $row) {
            $ranks = ['received' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];
            if (($ranks[$status] ?? -1) <= ($ranks[(string) $row->delivery_status] ?? 0)) {
                continue;
            }

            $metadata = json_decode((string) ($row->metadata ?? '{}'), true);
            $metadata = is_array($metadata) ? $metadata : [];
            $metadata['provider_status'] = [
                'status' => $status,
                'timestamp' => is_numeric($watermark) ? (string) $watermark : null,
                'errors' => [],
            ];
            $updated += DB::table('ai_messaging_messages')
                ->where('tenant_id', $tenantId)
                ->where('id', $row->id)
                ->where('delivery_status', $row->delivery_status)
                ->update([
                    'delivery_status' => $status,
                    'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);
        }

        return $updated;
    }

    private function processWhatsAppStatuses(array $payload, int $tenantId, array $credentials): int
    {
        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return 0;
        }

        $updated = 0;
        $ranks = ['received' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = $change['value'] ?? [];
                $phoneId = (string) ($value['metadata']['phone_number_id'] ?? '');
                if (isset($credentials['phone_number_id'])
                    && ! hash_equals((string) $credentials['phone_number_id'], $phoneId)) {
                    continue;
                }

                foreach ((array) ($value['statuses'] ?? []) as $statusEvent) {
                    $messageId = (string) ($statusEvent['id'] ?? '');
                    $status = (string) ($statusEvent['status'] ?? '');
                    if ($messageId === '' || ! in_array($status, ['sent', 'delivered', 'read', 'failed'], true)) {
                        continue;
                    }

                    $message = DB::table('ai_messaging_messages')
                        ->where('tenant_id', $tenantId)
                        ->where('provider_message_id', $messageId)
                        ->where('direction', 'outbound')
                        ->first();
                    if ($message === null) {
                        continue;
                    }

                    $current = (string) $message->delivery_status;
                    $currentRank = $ranks[$current] ?? 0;
                    $nextRank = $ranks[$status] ?? -1;
                    if ($current === 'failed' && in_array($status, ['sent', 'failed'], true)) {
                        continue;
                    }
                    if ($status === 'failed') {
                        if ($currentRank >= 2 || $current === 'failed') {
                            continue;
                        }
                    } elseif ($nextRank <= $currentRank) {
                        continue;
                    }

                    $metadata = json_decode((string) ($message->metadata ?? '{}'), true);
                    $metadata = is_array($metadata) ? $metadata : [];
                    $metadata['provider_status'] = [
                        'status' => $status,
                        'timestamp' => isset($statusEvent['timestamp']) ? (string) $statusEvent['timestamp'] : null,
                        'errors' => array_slice(is_array($statusEvent['errors'] ?? null) ? $statusEvent['errors'] : [], 0, 5),
                    ];

                    $changed = DB::table('ai_messaging_messages')
                        ->where('tenant_id', $tenantId)
                        ->where('id', $message->id)
                        ->where('delivery_status', $current)
                        ->update([
                            'delivery_status' => $status,
                            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
                            'updated_at' => now(),
                        ]);
                    $updated += $changed;
                }
            }
        }

        return $updated;
    }

    private function normalized(string $provider, int $channel, string $contact, string $nativeId, string $text, mixed $name): array
    {
        return [
            'contact_id' => mb_substr($contact, 0, 190),
            'provider_message_id' => $provider.':'.$channel.':'.mb_substr($nativeId, 0, 140),
            'text' => $text,
            'customer_name' => is_string($name) && trim($name) !== '' ? mb_substr($name, 0, 190) : null,
        ];
    }

    private function eventCount(array $payload, string $provider): int
    {
        if ($provider === 'telegram') {
            return isset($payload['message']) || isset($payload['edited_message']) ? 1 : 0;
        }

        $count = 0;
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            if ($provider === 'whatsapp') {
                foreach ((array) ($entry['changes'] ?? []) as $change) {
                    $count += count((array) ($change['value']['messages'] ?? [])) + count((array) ($change['value']['statuses'] ?? []));
                }
            } else {
                $count += count((array) ($entry['messaging'] ?? []));
            }
        }

        return $count;
    }
}
