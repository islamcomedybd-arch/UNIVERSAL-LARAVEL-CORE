<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Services;

use Illuminate\Support\Facades\DB;
use Universal\AiMessaging\Events\InboxMessageChanged;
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
            $channel = DB::table('ai_messaging_channels')
                ->where('id', $incoming->channelId)
                ->where('tenant_id', $incoming->tenantId)
                ->where('is_enabled', true)
                ->lockForUpdate()
                ->first();

            if ($channel === null) {
                throw new RuntimeException('Messaging channel is unavailable for this tenant.');
            }

            if ($incoming->providerMessageId !== null) {
                $duplicate = DB::table('ai_messaging_messages')
                    ->where('tenant_id', $incoming->tenantId)
                    ->where('provider_message_id', $incoming->providerMessageId)
                    ->first();

                if ($duplicate !== null) {
                    $alreadyAnswered = DB::table('ai_messaging_messages')
                        ->where('tenant_id', $incoming->tenantId)
                        ->where('conversation_id', $duplicate->conversation_id)
                        ->where('direction', 'outbound')
                        ->where('id', '>', $duplicate->id)
                        ->exists();

                    return $alreadyAnswered ? null : (int) $duplicate->conversation_id;
                }
            }

            $conversation = DB::table('ai_messaging_conversations')
                ->where('tenant_id', $incoming->tenantId)
                ->where('channel_id', $incoming->channelId)
                ->where('external_contact_id', $incoming->contactId)
                ->lockForUpdate()
                ->first();

            $now = now();
            $followUpOptIn = $incoming->followUpOptOut
                ? false
                : ($incoming->followUpOptIn || (bool) ($conversation->follow_up_opt_in ?? false));

            if ($conversation === null) {
                $id = DB::table('ai_messaging_conversations')->insertGetId([
                    'tenant_id' => $incoming->tenantId,
                    'channel_id' => $incoming->channelId,
                    'external_contact_id' => $incoming->contactId,
                    'customer_name' => $incoming->customerName,
                    'status' => 'open',
                    'follow_up_opt_in' => $followUpOptIn,
                    'last_message_at' => $now,
                    'last_customer_message_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $conversation = DB::table('ai_messaging_conversations')->where('id', $id)->first();
            } else {
                DB::table('ai_messaging_conversations')->where('id', $conversation->id)->update([
                    'customer_name' => $incoming->customerName ?? $conversation->customer_name,
                    'follow_up_opt_in' => $followUpOptIn,
                    'last_message_at' => $now,
                    'last_customer_message_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $inboundId = DB::table('ai_messaging_messages')->insertGetId([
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

            if ($incoming->followUpOptOut) {
                DB::table('ai_messaging_followups')
                    ->where('tenant_id', $incoming->tenantId)
                    ->where('conversation_id', $conversation->id)
                    ->whereIn('status', ['pending', 'processing'])
                    ->update(['status' => 'cancelled', 'updated_at' => $now]);
            }

            return (int) $conversation->id;
        }, 3);

        if ($conversationId === null) {
            return ['status' => 'duplicate'];
        }

        $inboundMessageId = (int) DB::table('ai_messaging_messages')
            ->where('tenant_id', $incoming->tenantId)
            ->where('conversation_id', $conversationId)
            ->where('direction', 'inbound')
            ->orderByDesc('id')
            ->value('id');
        if ($inboundMessageId > 0) {
            event(new InboxMessageChanged($incoming->tenantId, $conversationId, $inboundMessageId, 'message.inbound'));
        }

        $channel = DB::table('ai_messaging_channels')
            ->where('id', $incoming->channelId)
            ->where('tenant_id', $incoming->tenantId)
            ->where('is_enabled', true)
            ->first();

        if ($channel === null) {
            return ['status' => 'channel_disabled', 'conversation_id' => $conversationId];
        }

        $channelSettings = json_decode($channel->settings ?? '[]', true) ?: [];
        if (! (bool) config('ai-messaging.enabled', false) || ! (bool) ($channelSettings['ai_enabled'] ?? false)) {
            return ['status' => 'automation_disabled', 'conversation_id' => $conversationId];
        }

        $claimed = DB::table('ai_messaging_conversations')
            ->where('id', $conversationId)
            ->where('tenant_id', $incoming->tenantId)
            ->where('status', 'open')
            ->whereNull('assigned_user_id')
            ->where(function ($query): void {
                $query->whereNull('ai_processing_until')->orWhere('ai_processing_until', '<=', now());
            })
            ->update(['ai_processing_until' => now()->addMinutes(2), 'updated_at' => now()]);

        if ($claimed !== 1) {
            return ['status' => 'already_processing_or_human_assigned', 'conversation_id' => $conversationId];
        }

        try {
            $conversation = DB::table('ai_messaging_conversations')
                ->where('id', $conversationId)
                ->where('tenant_id', $incoming->tenantId)
                ->first();

            $recentAiReplies = DB::table('ai_messaging_messages')
                ->where('tenant_id', $incoming->tenantId)
                ->where('conversation_id', $conversationId)
                ->where('direction', 'outbound')
                ->where('created_at', '>=', now()->subHour())
                ->count();

            if ($recentAiReplies >= (int) config('ai-messaging.automation.max_ai_replies_per_conversation_per_hour', 30)) {
                $this->releaseClaim($incoming->tenantId, $conversationId);
                return ['status' => 'rate_limited', 'conversation_id' => $conversationId];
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

            // Respect a human takeover that may have happened while the AI provider was responding.
            $stillAutomated = DB::table('ai_messaging_conversations')
                ->where('id', $conversationId)
                ->where('tenant_id', $incoming->tenantId)
                ->where('status', 'open')
                ->whereNull('assigned_user_id')
                ->where('ai_processing_until', '>', now())
                ->exists();

            if (! $stillAutomated) {
                $this->releaseClaim($incoming->tenantId, $conversationId);
                return ['status' => 'human_takeover', 'conversation_id' => $conversationId];
            }

            $adapter = $this->channels->get($channel->provider);
            $credentials = json_decode(decrypt($channel->credentials_ciphertext), true, 512, JSON_THROW_ON_ERROR);
            $settings = json_decode($channel->settings ?? '[]', true) ?: [];
            $windowExpiresAt = $conversation->last_customer_message_at !== null
                ? \Illuminate\Support\Carbon::parse($conversation->last_customer_message_at)->addHours(24)->toIso8601String()
                : null;
            $providerMessageId = $adapter->send($incoming->contactId, new OutboundMessage($reply, [
                'customer_service_window_expires_at' => $windowExpiresAt,
                'source' => 'ai_automation',
            ]), $credentials, $settings);

            DB::transaction(function () use ($incoming, $conversationId, $providerMessageId, $reply, $conversation, $channelSettings): void {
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
                        'ai_processing_until' => null,
                        'updated_at' => now(),
                    ]);

                if ((bool) $conversation->follow_up_opt_in && (bool) ($channelSettings['follow_up_enabled'] ?? false)) {
                    $this->scheduleFollowUp($incoming->tenantId, $conversationId);
                }
            }, 3);

            $outboundMessageId = (int) DB::table('ai_messaging_messages')
                ->where('tenant_id', $incoming->tenantId)
                ->where('conversation_id', $conversationId)
                ->where('direction', 'outbound')
                ->orderByDesc('id')
                ->value('id');
            if ($outboundMessageId > 0) {
                event(new InboxMessageChanged($incoming->tenantId, $conversationId, $outboundMessageId, 'message.ai_reply'));
            }

            return ['status' => 'replied', 'conversation_id' => $conversationId];
        } catch (\Throwable $exception) {
            $this->releaseClaim($incoming->tenantId, $conversationId);
            throw $exception;
        }
    }

    private function releaseClaim(int $tenantId, int $conversationId): void
    {
        DB::table('ai_messaging_conversations')
            ->where('id', $conversationId)
            ->where('tenant_id', $tenantId)
            ->update(['ai_processing_until' => null, 'updated_at' => now()]);
    }

    private function systemPrompt(array $products): string
    {
        $catalog = json_encode($products, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';

        return 'You are the customer support assistant for this business. Reply in the customer\'s language, briefly and politely. '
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