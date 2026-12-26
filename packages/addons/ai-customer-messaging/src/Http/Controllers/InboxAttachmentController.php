<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Universal\AiMessaging\Events\InboxMessageChanged;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Universal\Core\Authorization\CoreAccess;
use Universal\Core\Tenancy\TenantContext;

final class InboxAttachmentController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly CoreAccess $access,
    ) {}

    public function store(int $conversation, Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request, 'ai-messaging.inbox.reply');
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.(int) config('ai-messaging.attachments.max_kilobytes', 10240), 'mimes:pdf,jpg,jpeg,png,webp,txt,csv,docx,xlsx'],
            'caption' => ['nullable', 'string', 'max:1000'],
        ]);

        $record = DB::table('ai_messaging_conversations')
            ->where('tenant_id', $tenantId)->where('id', $conversation)->first();
        abort_if($record === null, 404);
        abort_if($record->status === 'closed', 409, 'Reopen the conversation before adding an attachment.');

        $file = $data['file'];
        $mime = (string) $file->getMimeType();
        $allowed = [
            'application/pdf', 'image/jpeg', 'image/png', 'image/webp',
            'text/plain', 'text/csv', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ];
        abort_unless(in_array($mime, $allowed, true), 422, 'The detected file type is not allowed.');

        $disk = Storage::build([
            'driver' => 'local',
            'root' => (string) config('ai-messaging.attachments.root', storage_path('app/private/ai-messaging')),
            'visibility' => 'private',
            'throw' => true,
        ]);
        $directory = $tenantId.'/'.$conversation;
        $filename = Str::uuid()->toString().'.'.strtolower($file->guessExtension() ?: 'bin');
        // Write directly to the add-on's dedicated private root, never a public disk.
        $privatePath = $directory.'/'.$filename;
        $storedPath = $disk->putFileAs($directory, $file, $filename);
        abort_unless(is_string($storedPath), 500, 'The attachment could not be stored.');

        try {
            $messageId = DB::transaction(function () use ($tenantId, $conversation, $request, $data, $file, $mime, $privatePath): int {
                $now = now();
                $messageId = DB::table('ai_messaging_messages')->insertGetId([
                    'tenant_id' => $tenantId,
                    'conversation_id' => $conversation,
                    'direction' => 'outbound',
                    'message_type' => 'file',
                    'body' => $data['caption'] ?? null,
                    'metadata' => json_encode(['source' => 'internal_inbox_attachment'], JSON_THROW_ON_ERROR),
                    'delivery_status' => 'internal',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('ai_messaging_attachments')->insert([
                    'tenant_id' => $tenantId,
                    'conversation_id' => $conversation,
                    'message_id' => $messageId,
                    'disk' => 'local',
                    'path' => $privatePath,
                    'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
                    'mime_type' => $mime,
                    'size_bytes' => $file->getSize(),
                    'sha256' => hash_file('sha256', $file->getRealPath()),
                    'uploaded_by' => $request->user()->getAuthIdentifier(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('ai_messaging_conversations')->where('tenant_id', $tenantId)->where('id', $conversation)
                    ->update(['last_message_at' => $now, 'updated_at' => $now]);

                return $messageId;
            }, 3);
        } catch (\Throwable $exception) {
            $disk->delete($privatePath);
            throw $exception;
        }

        event(new InboxMessageChanged($tenantId, $conversation, $messageId, 'attachment.internal'));

        return response()->json([
            'status' => 'stored_internal_only',
            'message_id' => $messageId,
            'notice' => 'This file is stored in the private inbox timeline; it has not been sent to the customer.',
        ], 201);
    }

    public function download(int $attachment, Request $request): StreamedResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request, 'ai-messaging.inbox.view');
        $record = DB::table('ai_messaging_attachments')
            ->where('tenant_id', $tenantId)
            ->where('id', $attachment)
            ->first();
        abort_if($record === null, 404);

        $disk = Storage::build([
            'driver' => 'local',
            'root' => storage_path('app/private/ai-messaging'),
            'visibility' => 'private',
            'throw' => true,
        ]);
        abort_unless($disk->exists($record->path), 404);
        $safeName = str_replace(["\r", "\n", '"'], '', basename($record->original_name));

        return $disk->download($record->path, $safeName, [
            'Content-Type' => $record->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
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
