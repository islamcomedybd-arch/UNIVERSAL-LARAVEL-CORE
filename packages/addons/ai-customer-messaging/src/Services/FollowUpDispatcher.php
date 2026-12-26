<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Services;

use Illuminate\Support\Facades\DB;
use Universal\AiMessaging\Contracts\ChannelAdapterRegistry;
use Universal\AiMessaging\DTO\OutboundMessage;

final class FollowUpDispatcher
{
    public function __construct(private readonly ChannelAdapterRegistry $channels) {}

    public function dispatchDue(int $limit = 100): int
    {
        $dueIds = DB::table('ai_messaging_followups')
            ->where('due_at', '<=', now())
            ->where(function ($query): void {
                $query->where('status', 'pending')
                    ->orWhere(function ($stale): void {
                        $stale->where('status', 'processing')->where('updated_at', '<=', now()->subMinutes(10));
                    });
            })
            ->orderBy('due_at')
            ->limit(max(1, min(500, $limit)))
            ->pluck('id');

        $sent = 0;
        foreach ($dueIds as $id) {
            $claim = DB::transaction(function () use ($id): ?object {
                $followUp = DB::table('ai_messaging_followups')->where('id', $id)->lockForUpdate()->first();
                if ($followUp === null || ! in_array($followUp->status, ['pending', 'processing'], true)
                    || ($followUp->status === 'processing' && $followUp->updated_at > now()->subMinutes(10))
                    || now()->lt($followUp->due_at)) {
                    return null;
                }

                $conversation = DB::table('ai_messaging_conversations')
                    ->where('id', $followUp->conversation_id)
                    ->where('tenant_id', $followUp->tenant_id)
                    ->first();

                if ($conversation === null || $conversation->status !== 'open'
                    || ! (bool) $conversation->follow_up_opt_in
                    || $conversation->assigned_user_id !== null
                    || ($conversation->last_customer_message_at !== null
                        && $conversation->last_customer_message_at >= now()->subHours(24))) {
                    DB::table('ai_messaging_followups')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
                    return null;
                }

                $channel = DB::table('ai_messaging_channels')
                    ->where('id', $conversation->channel_id)
                    ->where('tenant_id', $followUp->tenant_id)
                    ->where('is_enabled', true)
                    ->first();

                if ($channel === null) {
                    DB::table('ai_messaging_followups')->where('id', $id)->update([
                        'status' => 'failed', 'last_error' => 'Channel disabled or missing.', 'updated_at' => now(),
                    ]);
                    return null;
                }

                $channelSettings = json_decode($channel->settings ?? '[]', true) ?: [];
                if (! (bool) ($channelSettings['follow_up_enabled'] ?? false)) {
                    DB::table('ai_messaging_followups')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
                    return null;
                }
                if ($channel->provider === 'whatsapp' && ! is_array($channelSettings['whatsapp_follow_up_template'] ?? null)) {
                    DB::table('ai_messaging_followups')->where('id', $id)->update([
                        'status' => 'failed',
                        'last_error' => 'An approved WhatsApp follow-up template must be configured before sending outside the 24-hour customer-service window.',
                        'updated_at' => now(),
                    ]);
                    return null;
                }

                DB::table('ai_messaging_followups')->where('id', $id)->update(['status' => 'processing', 'updated_at' => now()]);

                return (object) ['followup' => $followUp, 'conversation' => $conversation, 'channel' => $channel];
            }, 3);

            if ($claim === null) {
                continue;
            }

            try {
                $adapter = $this->channels->get($claim->channel->provider);
                $credentials = json_decode(decrypt($claim->channel->credentials_ciphertext), true, 512, JSON_THROW_ON_ERROR);
                $settings = json_decode($claim->channel->settings ?? '[]', true) ?: [];
                $text = 'Hello! Just checking whether you need any more information. Reply here if our team can help.';
                $metadata = ['source' => 'automated_follow_up'];
                if ($claim->channel->provider === 'whatsapp') {
                    $metadata['whatsapp_template'] = $settings['whatsapp_follow_up_template'];
                }
                $providerId = $adapter->send($claim->conversation->external_contact_id, new OutboundMessage($text, $metadata), $credentials, $settings);

                DB::transaction(function () use ($claim, $providerId, $text): void {
                    DB::table('ai_messaging_messages')->insert([
                        'tenant_id' => $claim->followup->tenant_id,
                        'conversation_id' => $claim->conversation->id,
                        'direction' => 'outbound',
                        'provider_message_id' => $providerId,
                        'message_type' => 'text',
                        'body' => $text,
                        'delivery_status' => 'sent',
                        'sent_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    DB::table('ai_messaging_followups')->where('id', $claim->followup->id)->where('status', 'processing')->update([
                        'status' => 'sent', 'sent_at' => now(), 'updated_at' => now(),
                    ]);
                }, 3);
                $sent++;
            } catch (\Throwable $exception) {
                DB::table('ai_messaging_followups')->where('id', $claim->followup->id)->where('status', 'processing')->update([
                    'attempts' => $claim->followup->attempts + 1,
                    'status' => $claim->followup->attempts >= 2 ? 'failed' : 'pending',
                    'last_error' => mb_substr($exception->getMessage(), 0, 1000),
                    'due_at' => now()->addMinutes(15 * ($claim->followup->attempts + 1)),
                    'updated_at' => now(),
                ]);
            }
        }

        return $sent;
    }
}