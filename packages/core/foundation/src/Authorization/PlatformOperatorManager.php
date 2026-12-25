<?php

declare(strict_types=1);

namespace Universal\Core\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Universal\Core\Audit\AuditPayloadSanitizer;

final class PlatformOperatorManager
{
    public function __construct(private readonly AuditPayloadSanitizer $sanitizer) {}

    public function grant(Authenticatable $user, ?Authenticatable $grantor = null): void
    {
        if (! $user instanceof MustVerifyEmail || ! $user->hasVerifiedEmail()) {
            throw new LogicException('Only a verified user can be a platform operator.');
        }

        DB::transaction(function () use ($user, $grantor): void {
            $inserted = DB::table('core_platform_operators')->insertOrIgnore([
                'user_id' => $user->getAuthIdentifier(),
                'granted_by' => $grantor?->getAuthIdentifier(),
                'created_at' => now(),
            ]);

            if ($inserted > 0) {
                $this->record('core.platform_operator.granted', $user, $grantor);
            }
        });
    }

    public function revoke(Authenticatable $user): void
    {
        DB::transaction(function () use ($user): void {
            $operators = DB::table('core_platform_operators')->lockForUpdate()->get(['user_id']);
            $operatorExists = $operators->contains(
                fn (object $operator): bool => (string) $operator->user_id === (string) $user->getAuthIdentifier(),
            );

            if (! $operatorExists) {
                return;
            }

            if ($operators->count() <= 1) {
                throw new LogicException('The last platform operator cannot be revoked.');
            }

            DB::table('core_platform_operators')
                ->where('user_id', $user->getAuthIdentifier())
                ->delete();

            $this->record('core.platform_operator.revoked', $user);
        });
    }

    private function record(string $event, Authenticatable $subject, ?Authenticatable $actor = null): void
    {
        DB::table('core_audit_events')->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => null,
            'branch_id' => null,
            'actor_id' => $actor === null ? null : (string) $actor->getAuthIdentifier(),
            'event' => $event,
            'subject_type' => 'user',
            'subject_id' => (string) $subject->getAuthIdentifier(),
            'metadata' => json_encode($this->sanitizer->sanitize(['source' => 'console']), JSON_THROW_ON_ERROR),
            'request_id' => null,
            'ip_address' => null,
            'user_agent' => null,
            'created_at' => now(),
        ]);
    }
}
