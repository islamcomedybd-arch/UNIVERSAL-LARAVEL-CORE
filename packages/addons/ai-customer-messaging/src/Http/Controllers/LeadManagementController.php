<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Universal\AiMessaging\Events\InboxMessageChanged;
use Universal\Core\Authorization\CoreAccess;
use Universal\Core\Tenancy\TenantContext;

final class LeadManagementController
{
    private const STAGES = ['new', 'qualified', 'proposal', 'negotiation', 'won', 'lost', 'nurture'];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly CoreAccess $access,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request, 'ai-messaging.leads.view');
        $filters = $request->validate([
            'stage' => ['sometimes', 'string', Rule::in(self::STAGES)],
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
                'conversations.lead_stage', 'conversations.lead_source', 'conversations.lead_value',
                'conversations.lead_currency', 'conversations.lead_notes',
                'conversations.lead_converted_at', 'conversations.lead_lost_at',
                'channels.provider', 'channels.label as channel_label',
            ]);

        if (isset($filters['stage'])) {
            $query->where('conversations.lead_stage', $filters['stage']);
        }
        if (isset($filters['q'])) {
            $term = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(function ($nested) use ($term): void {
                $nested->where('conversations.customer_name', 'like', $term)
                    ->orWhere('conversations.customer_email', 'like', $term)
                    ->orWhere('conversations.external_contact_id', 'like', $term);
            });
        }

        $page = $query->orderByDesc('conversations.last_message_at')
            ->paginate((int) ($filters['per_page'] ?? 50));

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
            'stages' => self::STAGES,
        ]);
    }

    public function analytics(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request, 'ai-messaging.analytics.view');

        $stageCounts = DB::table('ai_messaging_conversations')
            ->where('tenant_id', $tenantId)
            ->select('lead_stage', DB::raw('COUNT(*) as total'))
            ->groupBy('lead_stage')
            ->pluck('total', 'lead_stage');

        $won = (int) ($stageCounts['won'] ?? 0);
        $lost = (int) ($stageCounts['lost'] ?? 0);
        $closed = $won + $lost;
        $pipelineValues = DB::table('ai_messaging_conversations')
            ->where('tenant_id', $tenantId)
            ->whereNotIn('lead_stage', ['won', 'lost'])
            ->whereNotNull('lead_value')
            ->select('lead_currency', DB::raw('SUM(lead_value) as total_value'))
            ->groupBy('lead_currency')
            ->get()
            ->map(fn ($row): array => ['currency' => $row->lead_currency, 'value' => (float) $row->total_value])
            ->all();

        $wonValues = DB::table('ai_messaging_conversations')
            ->where('tenant_id', $tenantId)
            ->where('lead_stage', 'won')
            ->whereNotNull('lead_value')
            ->select('lead_currency', DB::raw('SUM(lead_value) as total_value'))
            ->groupBy('lead_currency')
            ->get()
            ->map(fn ($row): array => ['currency' => $row->lead_currency, 'value' => (float) $row->total_value])
            ->all();

        $followUps = DB::table('ai_messaging_followups')
            ->where('tenant_id', $tenantId)
            ->where('status', 'pending')
            ->selectRaw('COUNT(*) as pending, SUM(CASE WHEN due_at < ? THEN 1 ELSE 0 END) as overdue', [now()])
            ->first();

        return response()->json([
            'data' => [
                'total_leads' => array_sum(array_map('intval', $stageCounts->all())),
                'stage_counts' => $stageCounts,
                'won' => $won,
                'lost' => $lost,
                'win_rate_percent' => $closed > 0 ? round(($won / $closed) * 100, 1) : null,
                'open_pipeline_value' => $pipelineValues,
                'won_value' => $wonValues,
                'pending_follow_ups' => (int) ($followUps->pending ?? 0),
                'overdue_follow_ups' => (int) ($followUps->overdue ?? 0),
            ],
        ]);
    }

    public function update(int $conversation, Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request, 'ai-messaging.leads.manage');
        $data = $request->validate([
            'stage' => ['sometimes', 'required', 'string', Rule::in(self::STAGES)],
            'source' => ['sometimes', 'nullable', 'string', 'max:64'],
            'value' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'currency' => ['sometimes', 'required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'activity_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $result = DB::transaction(function () use ($tenantId, $conversation, $request, $data): array {
            $record = DB::table('ai_messaging_conversations')
                ->where('tenant_id', $tenantId)->where('id', $conversation)
                ->lockForUpdate()->first();
            abort_if($record === null, 404);

            $newStage = $data['stage'] ?? $record->lead_stage;
            $newValue = array_key_exists('value', $data) ? $data['value'] : $record->lead_value;
            $now = now();
            $updates = ['updated_at' => $now];

            if (array_key_exists('stage', $data)) {
                $updates['lead_stage'] = $newStage;
                $updates['lead_converted_at'] = $newStage === 'won' ? ($record->lead_stage === 'won' ? $record->lead_converted_at : $now) : null;
                $updates['lead_lost_at'] = $newStage === 'lost' ? ($record->lead_stage === 'lost' ? $record->lead_lost_at : $now) : null;
            }
            if (array_key_exists('source', $data)) $updates['lead_source'] = $data['source'];
            if (array_key_exists('value', $data)) $updates['lead_value'] = $data['value'];
            if (array_key_exists('currency', $data)) $updates['lead_currency'] = $data['currency'];
            if (array_key_exists('notes', $data)) $updates['lead_notes'] = $data['notes'];

            DB::table('ai_messaging_conversations')
                ->where('tenant_id', $tenantId)->where('id', $conversation)->update($updates);

            $stageChanged = $newStage !== $record->lead_stage;
            $valueChanged = (string) $newValue !== (string) $record->lead_value;
            if ($stageChanged || $valueChanged || isset($data['activity_note'])) {
                DB::table('ai_messaging_lead_activities')->insert([
                    'tenant_id' => $tenantId,
                    'conversation_id' => $conversation,
                    'actor_user_id' => $request->user()->getAuthIdentifier(),
                    'activity_type' => $stageChanged ? 'stage_changed' : ($valueChanged ? 'value_changed' : 'lead_updated'),
                    'previous_stage' => $record->lead_stage,
                    'new_stage' => $newStage,
                    'previous_value' => $record->lead_value,
                    'new_value' => $newValue,
                    'note' => $data['activity_note'] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return (array) DB::table('ai_messaging_conversations')
                ->where('tenant_id', $tenantId)->where('id', $conversation)->first();
        }, 3);

        event(new InboxMessageChanged($tenantId, $conversation, null, 'lead.updated'));

        return response()->json(['status' => 'updated', 'data' => $result]);
    }

    public function activities(int $conversation, Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request, 'ai-messaging.leads.view');
        abort_unless(DB::table('ai_messaging_conversations')
            ->where('tenant_id', $tenantId)->where('id', $conversation)->exists(), 404);

        $page = DB::table('ai_messaging_lead_activities')
            ->where('tenant_id', $tenantId)->where('conversation_id', $conversation)
            ->orderByDesc('id')->paginate(50);

        return response()->json(['data' => $page->items(), 'meta' => [
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(), 'total' => $page->total(),
        ]]);
    }

    public function addNote(int $conversation, Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request, 'ai-messaging.leads.manage');
        $data = $request->validate(['note' => ['required', 'string', 'min:1', 'max:5000']]);
        abort_unless(DB::table('ai_messaging_conversations')
            ->where('tenant_id', $tenantId)->where('id', $conversation)->exists(), 404);

        $id = DB::table('ai_messaging_lead_activities')->insertGetId([
            'tenant_id' => $tenantId,
            'conversation_id' => $conversation,
            'actor_user_id' => $request->user()->getAuthIdentifier(),
            'activity_type' => 'note_added',
            'note' => trim($data['note']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        event(new InboxMessageChanged($tenantId, $conversation, null, 'lead.note_added'));

        return response()->json(['status' => 'created', 'activity_id' => $id], 201);
    }

    private function authorize(Request $request, string $permission): void
    {
        $user = $request->user();
        abort_unless($user !== null && $this->access->allows($user, $permission), 403, 'The required tenant permission is missing.');
    }

    private function tenantId(Request $request): int
    {
        $tenantId = $this->tenantContext->tenantId();
        abort_if($tenantId === null, 403, 'An authenticated tenant context is required.');
        $member = DB::table('user_tenants')->where('tenant_id', $tenantId)
            ->where('user_id', $request->user()->getAuthIdentifier())->where('status', 'active')->exists();
        abort_unless($member, 403, 'Tenant membership is required.');

        return $tenantId;
    }
}
