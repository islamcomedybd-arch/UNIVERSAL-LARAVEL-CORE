<?php

declare(strict_types=1);

namespace Universal\Core\Audit;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Universal\Core\Tenancy\TenantContext;

final class AuditLogger
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditPayloadSanitizer $sanitizer,
    ) {}

    public function record(
        string $event,
        ?string $subjectType = null,
        string|int|null $subjectId = null,
        array $metadata = [],
        ?Request $request = null,
    ): string {
        $request ??= app()->bound('request') ? app('request') : null;
        $id = (string) Str::uuid();

        DB::table('core_audit_events')->insert([
            'id' => $id,
            'tenant_id' => $this->context->tenantId(),
            'branch_id' => $this->context->branchId(),
            'actor_id' => $this->context->user()?->getAuthIdentifier(),
            'event' => $event,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId === null ? null : (string) $subjectId,
            'metadata' => json_encode($this->sanitizer->sanitize($metadata), JSON_THROW_ON_ERROR),
            'request_id' => $request?->headers->get('X-Request-ID'),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'created_at' => now(),
        ]);

        return $id;
    }
}
