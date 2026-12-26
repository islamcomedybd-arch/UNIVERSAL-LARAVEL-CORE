<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Universal\AiMessaging\Contracts\ChannelAdapterRegistry;
use Universal\AiMessaging\Events\InboxMessageChanged;
use Universal\AiMessaging\DTO\OutboundMessage;
use Universal\Core\Tenancy\TenantContext;
use Universal\Core\Authorization\CoreAccess;

final class InboxController
{
    public function __construct(private readonly TenantContext $tenantContext, private readonly CoreAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId();
        $this->authorize($request, 'ai-messaging.inbox.view');
        $filters = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['open', 'pending', 'closed'])],
            'channel_id' => ['sometimes', 'integer', 'min:1'],
            'assigned' => ['sometimes', 'string', Rule::in(['mine', 'unassigned', 'all'])],
            'q' => ['sometimes', 'string', 'max:120'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = DB::table('ai_messaging_conversations as conversations')
            ->join('ai_messaging_channels as channels', function ($join): void {
                $join->on('channels.id', '=', 'conversations.channel_id')
                    ->on('channels.tenant_id', '=', 'conversations.tenant_id');
            })
            ->where('conversations.tenant_id', $tenantId)
            ->select([
                'conversations.id', 'conversations.channel_id', 'conversations.external_contact_id',
                'conversations.customer_name', 'conversations.customer_email', 'conversations.status',
                'conversations.assigned_user_id', 'conversations.last_message_at',
                'conversations.last_customer_message_at', 'channels.provider', 'channels.label as channel_label',
            ]);

        if (isset($filters['status'])) {
            $query->where('conversations.status', $filters['status']);
        }
        if (isset($filters['channel_id'])) {
            $query->where('conversations.channel_id', $filters['channel_id']);
        }
        if (($filters['assigned'] ?? 'all') === 'mine') {
            $query->where('conversations.assigned_user_id', $request->user()->getAuthIdentifier());
        } elseif (($filters['assigned'] ?? null) === 'unassigned') {
            $query->whereNull('conversations.assigned_user_id');
        }
        if (isset($filters['q'])) {
            $term = '%'.addcslashes($filters['q'], '%_\').'%';
            $query->where(function ($nested) use ($term): void {
                $nested->where('conversations.customer_name', 'like', $term)
                    ->orWhere('conversations.customer_email', 'like', $term)
                    ->orWhere('conversations.external_contact_id', 'like', $term);
            });
        }

        $page = $query->orderByDesc('conversations.last_message_at')
            ->paginate((int) ($filters['per_page'] ?? 30));

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(int $conversation, Request $request): JsonResponse
    {
        $tenantId = $this->tenantId();
        $this->authorize($request, 'ai-messaging.inbox.view');
        $record = DB::table('ai_messaging_conversations as conversations')
            ->join('ai_messaging_channels as channels', function ($join): void {
                $join->on('channels.id', '=', 'conversations.channel_id')
                    ->on('channels.tenant_id', '=', 'conversations.tenant_id');
            })
            ->where('conversations.tenant_id', $tenantId)
            ->where('conversations.id', $conversation)
            ->select('conversations.*', 'channels.provider as channel_provider')
            ->first();

        abort_if($record === null, 404);

        $messages = DB::table('ai_messaging_messages')
            ->where('tenant_id', $tenantId)->where('conversation_id', $conversation)
            ->orderByDesc('id')->paginate(50);
        $messageRows = $messages->items();
        $attachmentRows = DB::table('ai_messaging_attachments')
            ->where('tenant_id', $tenantId)
            ->whereIn('message_id', collect($messageRows)->pluck('id')->all())
            ->get(['id', 'message_id', 'original_name', 'mime_type', 'size_bytes']);
        $attachmentsByMessage = $attachmentRows->groupBy('message_id');
        foreach ($messageRows as $messageRow) {
            $messageRow->attachments = ($attachmentsByMessage->get($messageRow->id) ?? collect())
                ->map(fn ($attachment): array => [
                    'id' => (int) $attachment->id,
                    'name' => $attachment->original_name,
                    'mime_type' => $attachment->mime_type,
                    'size_bytes' => (int) $attachment->size_bytes,
                    'download_url' => route('ai-messaging.inbox.attachments.download', ['attachment' => $attachment->id]),
                ])->values();
        }

        return response()->json([
            'data' => $record,
            'messages' => $messageRows,
            'meta' => [
                'current_page' => $messages->currentPage(),
                'last_page' => $messages->lastPage(),
                'per_page' => $messages->perPage(),
                'total' => $messages->total(),
            ],
        ]);
    }

    public function assign(int $conversation, Request $request): JsonResponse
    {
        $tenantId = $this->tenantId();
        $this->authorize($request, 'ai-messaging.inbox.assign');
        $data = $request->validate(['user_id' => ['nullable', 'integer', 'min:1']]);
        $assignee = $data['user_id'] ?? null;

        if ($assignee !== null) {
            $member = DB::table('user_tenants')->where('tenant_id', $tenantId)
                ->where('user_id', $assignee)->where('status', 'active')->exists();
            abort_unless($member, 422, 'The selected user is not a member of this tenant.');
        }

        $updated = DB::table('ai_messaging_conversations')->where('tenant_id', $tenantId)
            ->where('id', $conversation)->update([
                'assigned_user_id' => $assignee,
                'ai_processing_until' => null,
                'updated_at' => now(),
            ]);
        abort_if($updated === 0 && ! DB::table('ai_messaging_conversations')->where('tenant_id', $tenantId)->where('id', $conversation)->exists(), 404);

        return response()->json(['status' => 'assigned', 'assigned_user_id' => $assignee]);
    }

    public function setStatus(int $conversation, Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'string', Rule::in(['open', 'pending', 'closed'])]]);
        $tenantId = $this->tenantId();
        $this->authorize($request, 'ai-messaging.inbox.manage');
        $updated = DB::table('ai_messaging_conversations')->where('tenant_id', $tenantId)
            ->where('id', $conversation)->update([
                'status' => $data['status'],
                'ai_processing_until' => null,
                'updated_at' => now(),
            ]);
        abort_if($updated === 0 && ! DB::table('ai_messaging_conversations')->where('tenant_id', $tenantId)->where('id', $conversation)->exists(), 404);

        return response()->json(['status' => $data['status']]);
    }

    public function reply(int $conversation, Request $request, ChannelAdapterRegistry $adapters): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'min:1', 'max:4000'],
            'template' => ['sometimes', 'array'],
            'template.name' => ['required_with:template', 'string', 'regex:/^[a-z0-9_]{1,512}$/'],
            'template.language' => ['required_with:template', 'string', 'regex:/^[a-z]{2,3}(?:_[A-Z]{2})?$/'],
            'template.components' => ['sometimes', 'array', 'max:10'],
            'template.components.*' => ['array']);
        $tenantId = $this->tenantId();
        $this->authorize($request, 'ai-messaging.inbox.reply');
        $record = DB::table('ai_messaging_conversations')
            ->where('tenant_id', $tenantId)->where('id', $conversation)->first();
        abort_if($record === null, 404);
        abort_if($record->status === 'closed', 409, 'Reopen the conversation before replying.');

        $channel = DB::table('ai_messaging_channels')->where('tenant_id', $tenantId)
            ->where('id', $record->channel_id)->where('is_enabled', true)->first();
        abort_if($channel === null, 409, 'The channel is disabled.');

        $credentials = $channel->credentials_ciphertext
            ? json_decode(decrypt($channel->credentials_ciphertext), true, 512, JSON_THROW_ON_ERROR)
            : [];
        abort_if($credentials === [], 409, 'The channel has no configured credentials.');

        $settings = json_decode($channel->settings ?? '[]', true) ?: [];
        abort_if(isset($data['template']) && $channel->provider !== 'whatsapp', 422, 'WhatsApp templates can only be sent through a WhatsApp channel.');
        $windowExpiresAt = $record->last_customer_message_at !== null
            ? \Illuminate\Support\Carbon::parse($record->last_customer_message_at)->addHours(24)->toIso8601String()
            : null;
        $metadata = ['source' => 'human_inbox', 'customer_service_window_expires_at' => $windowExpiresAt];
        if (isset($data['template'])) {
            $metadata['whatsapp_template'] = $data['template'];
        }
        $providerMessageId = $adapters->get($channel->provider)->send(
            $record->external_contact_id,
            new OutboundMessage(trim($data['message']), $metadata),
            $credentials,
            $settings,
        );

        $messageId = DB::transaction(function () use ($tenantId, $conversation, $request, $providerMessageId, $data): int {
            $now = now();
            $id = DB::table('ai_messaging_messages')->insertGetId([
                'tenant_id' => $tenantId,
                'conversation_id' => $conversation,
                'direction' => 'outbound',
                'provider_message_id' => $providerMessageId,
                'message_type' => 'text',
                'body' => trim($data['message']),
                'metadata' => json_encode(['source' => 'human_inbox'], JSON_THROW_ON_ERROR),
                'delivery_status' => 'sent',
                'sent_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('ai_messaging_conversations')->where('tenant_id', $tenantId)->where('id', $conversation)
                ->update([
                    'assigned_user_id' => $request->user()->getAuthIdentifier(),
                    'last_message_at' => $now,
                    'status' => 'open',
                    'ai_processing_until' => null,
                    'updated_at' => $now,
                ]);

            return $id;
        }, 3);

        event(new InboxMessageChanged($tenantId, $conversation, $messageId, 'message.human_reply'));

        return response()->json(['status' => 'sent', 'message_id' => $messageId], 201);
    }

    private function authorize(Request $request, string $permission): void
    {
        $user = $request->user();
        abort_unless($user !== null && $this->access->allows($user, $permission), 403, 'The required tenant permission is missing.');
    }

    private function tenantId(): int
    {
        $tenantId = $this->tenantContext->tenantId();
        abort_if($tenantId === null, 403, 'An authenticated tenant context is required.');

        $member = DB::table('user_tenants')->where('tenant_id', $tenantId)
            ->where('user_id', auth()->id())->where('status', 'active')->exists();
        abort_unless($member, 403, 'Tenant membership is required.');

        return $tenantId;
    }
}
