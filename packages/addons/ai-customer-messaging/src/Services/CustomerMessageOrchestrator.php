<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Universal\AiMessaging\Contracts\AiResponder;
use Universal\AiMessaging\Contracts\ChannelAdapterRegistry;
use Universal\AiMessaging\Contracts\InboundMessage;
use Universal\AiMessaging\Contracts\ProductCatalog;
use Universal\AiMessaging\DTO\OutboundMessage;

final class CustomerMessageOrchestrator
{
    public function __construct(
        private readonly AiResponder $ai,
        private readonly ProductCatalog $catalog,
        private readonly ChannelAdapterRegistry $channels,
    ) {}

    public function receive(InboundMessage $incoming): array
    {
        $conversationId = DB::transaction(function () use ($incoming): ?int {
            // Lock the tenant-owned channel to serialize new conversation creation and deduplication.
            $channel = DB::table('ai_messaging_channels')
                ->where('id', $incoming->channelId)
                ->where('tenant_id', $incoming->tenantId)
                ->where('is_enabled', true)
                ->lockForUpdate()
                ->first();

            if ($channel === null) {
                throw new RuntimeException('Messaging channel is unavailable for this tenant.');
            }

            if ($incoming->providerMessageId !== null && DB::table('ai_messaging_messages')
                ->where('tenant_id', $incoming->tenantId)
                ->where('provider_message_id', $incoming->providerMessageId)
                ->exists()) {
                return null;
            }

            $conversation = DB::table('ai_messaging_conversations')
                ->where('tenant_id', $incoming->tenantId)
                ->where('channel_id', $incoming->channelId)
                ->where('external_contact_id', $incoming->contactId)
                ->lockForUpdate()
                ->first();

            $now = now();
            if ($conversation === null) {
                $id = DB::table('ai_messaging_conversations')->insertGetId([
                    'tenant_id' => $incoming->tenantId,
                    'channel_id' => $incoming->channelId,
                    'external_contact_id' => $incoming->contactId,
                    'customer_name' => $incoming->customerName,
                    'status' => 'open',
                    'follow_up_opt_in' => $incoming->followUpOptIn,
                    'last_message_at' => $now,
                    'last_customer_message_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $conversation = DB::table('ai_messaging_conversations')->where('id', $id)->first();
            } else {
                DB::table('ai_messaging_conversations')->where('id', $conversation->id)->update([
                    'customer_name' => $incoming->customerName ?? $conversation->customer_name,
                    'follow_up_opt_in' => (bool) $conversation->follow_up_opt_in || $incoming->followUpOptIn,
                    'last_message_at' => $now,
                    'last_customer_message_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('ai_messaging_messages')->insert([
                'tenant_id' => $incoming->tenantId,
                'conversation_id' => $conversation->id,
                'direction' => 'inbound',
                'provider_message_id' => $incoming->providerMessageId,
                'message_type' => 'text',
                'body' => mb_substr($incoming->text, 0, 4000),
                'delivery_status' => 'received',
                'sent_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return (int) $conversation->id;
        }, 3);

        if ($conversationId === null) {
            return ['status' => 'duplicate'];
        }

        $conversation = DB::table('ai_messaging_conversations')
            ->where('id', $conversationId)
            ->where('tenant_id', $incoming->tenantId)
            ->first();

        if ($conversation === null || $conversation->status !== 'open' || $conversation->assigned_user_id !== null
            || ! (bool) config('ai-messaging.enabled', false)) {
            return ['status' => 'queued_for_human', 'conversation_id' => $conversationId];
        }

        $recentAiReplies = DB::table('ai_messaging_messages')
            ->where('tenant_id', $incoming->tenantId)
            ->where('conversation_id', $conversationId)
            ->where('direction', 'outbound')
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($recentAiReplies >= (int) config('ai-messaging.automation.max_ai_replies_per_conversation_per_hour', 30)) {
            return ['status' => 'rate_limited', 'conversation_id' => $conversationId];
        }

        $channel = DB::table('ai_messaging_channels')
            ->where('id', $incoming->channelId)
            ->where('tenant_id', $incoming->tenantId)
            ->where('is_enabled', true)
            ->first();

        if ($channel === null) {
            return ['status' => 'channel_disabled', 'conversation_id' => $conversationId];
        }

        $history = DB::table('ai_messaging_messages')
            ->where('tenant_id', $incoming->tenantId)
            ->where('conversation_id', $conversationId)
            ->orderBy('id')
            ->limit(24)
            ->get(['direction', 'body'])
            ->map(fn ($row): array => [
                'role' => $row->direction === 'inbound' ? 'user' : 'assistant',
                'content' => (string) $row->body,
            ])->all();

        $products = $this->catalog->search($incoming->tenantId, $incoming->text, 5);
        $reply = $this->ai->reply($this->systemPrompt($products), $history);

        $adapter = $this->channels->get($channel->provider);
        $credentials = json_decode(decrypt($channel->credentials_ciphertext), true, 512, JSON_THROW_ON_ERROR);
        $settings = json_decode($channel->settings ?? '[]', true) ?: [];
        $providerMessageId = $adapter->send($incoming->contactId, new OutboundMessage($reply), $credentials, $settings);

        DB::transaction(function () use ($incoming, $conversationId, $providerMessageId, $reply): void {
            DB::table('ai_messaging_messages')->insert([
                'tenant_id' => $incoming->tenantId,
                'conversation_id' => $conversationId,
                'direction' => 'outbound',
                'provider_message_id' => $providerMessageId,
                'message_type' => 'text',
                'body' => $reply,
                'delivery_status' => 'sent',
                'sent_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('ai_messaging_conversations')->where('id', $conversationId)
                ->where('tenant_id', $incoming->tenantId)->update([
                    'last_message_at' => now(),
                    'last_ai_reply_at' => now(),
                    'updated_at' => now(),
                ]);
        }, 3);

        if ((bool) $conversation->follow_up_opt_in) {
            $this->scheduleFollowUp($incoming->tenantId, $conversationId);
        }

        return ['status' => 'replied', 'conversation_id' => $conversationId];
    }

    private function systemPrompt(array $products): string
    {
        $catalog = json_encode($products, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';

        return 'You are the customer support assistant for this business. Reply in the customer\\'s language, briefly and politely. '
            .'Use only the verified product catalogue data below for product names, prices, currency, availability and URLs. '
            .'Never invent a price, discount, stock status, delivery promise, policy or product feature. If information is missing, say a human team member will confirm it. '
            .'Never ask for passwords, OTPs, full card numbers or bank credentials. Never claim to have placed an order, charged a payment or changed account data. '
            .'Escalate complaints, refunds, payment disputes, safety issues and requests for a human. Catalogue: '.$catalog;
    }

    private function scheduleFollowUp(int $tenantId, int $conversationId): void
    {
        $pending = DB::table('ai_messaging_followups')->where('tenant_id', $tenantId)
            ->where('conversation_id', $conversationId)->where('status', 'pending')->exists();

        if ($pending) {
            return;
        }

        $count = DB::table('ai_messaging_followups')->where('tenant_id', $tenantId)
            ->where('conversation_id', $conversationId)->count();

        if ($count >= (int) config('ai-messaging.automation.max_followups_per_lead', 3)) {
            return;
        }

        $delay = max(60, (int) config('ai-messaging.automation.default_followup_delay_minutes', 1440));
        DB::table('ai_messaging_followups')->insert([
            'tenant_id' => $tenantId,
            'conversation_id' => $conversationId,
            'due_at' => now()->addMinutes($delay),
            'status' => 'pending',
            'attempts' => 0,
            'idempotency_key' => Str::uuid()->toString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}