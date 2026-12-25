<?php

declare(strict_types=1);

namespace Universal\Core\Audit;

use Illuminate\Http\Request;
use InvalidArgumentException;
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
        if (! preg_match('/^[a-z0-9][a-z0-9._:-]{0,159}$/', $event)) {
            throw new InvalidArgumentException('Audit event names must be lowercase and no longer than 160 characters.');
        }
        if (($subjectType !== null && strlen($subjectType) > 255)
            || ($subjectId !== null && strlen((string) $subjectId) > 100)) {
            throw new InvalidArgumentException('Audit subject identifiers exceed the supported length.');
        }

        $request ??= app()->bound('request') ? app('request') : null;
        $requestId = $request?->headers->get('X-Request-ID');
        $requestId = is_string($requestId) ? substr((string) preg_replace('/[^A-Za-z0-9._:-]/', '', $requestId), 0, 100) : null;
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
            'request_id' => $requestId,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'created_at' => now(),
        ]);

        return $id;
    }
}
