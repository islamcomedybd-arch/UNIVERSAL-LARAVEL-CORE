<?php

declare(strict_types=1);

namespace Universal\Core\Tenancy;

use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Universal\Core\Audit\AuditPayloadSanitizer;
use Universal\Core\Authorization\CoreAccess;

final class TenantInvitationManager
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly CoreAccess $access,
        private readonly AuditPayloadSanitizer $sanitizer,
    ) {}

    /**
     * @return array{id: string, token: string, expires_at: DateTimeInterface}
     */
    public function invite(
        Authenticatable $actor,
        string $email,
        int $roleId,
        DateTimeInterface $expiresAt,
    ): array {
        $tenantId = $this->authorizeTenantManager($actor);
        $email = strtolower(trim($email));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
            throw new InvalidArgumentException('A valid invitation email address is required.');
        }

        $expiry = \Illuminate\Support\Carbon::instance($expiresAt);
        if ($expiry->lessThanOrEqualTo(now()) || $expiry->greaterThan(now()->addDays(30))) {
            throw new InvalidArgumentException('Invitation expiry must be in the future and no more than 30 days away.');
        }

        $role = DB::table('roles')
            ->where('id', $roleId)
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->first();

        if ($role === null) {
            throw new InvalidArgumentException('The invitation role must be active in the current tenant.');
        }

        $permissionNames = DB::table('permission_role')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('permission_role.role_id', $roleId)
            ->pluck('permissions.name');

        $normalizedPermissions = $permissionNames->map(static fn ($name): string => (string) $name)
            ->sort()
            ->values()
            ->all();

        foreach ($normalizedPermissions as $permissionName) {
            if (! $this->access->allows($actor, $permissionName)) {
                throw new AuthorizationException('The inviter cannot assign a role containing permissions they do not hold.');
            }
        }

        $permissionsHash = hash('sha256', json_encode($normalizedPermissions, JSON_THROW_ON_ERROR));
        $token = bin2hex(random_bytes(32));
        $id = (string) Str::uuid();

        DB::transaction(function () use ($actor, $email, $roleId, $expiry, $token, $id, $tenantId, $permissionsHash): void {
            DB::table('core_tenant_invitations')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'role_id' => $roleId,
                'role_permissions_hash' => $permissionsHash,
                'email' => $email,
                'token_hash' => hash('sha256', $token),
                'invited_by' => (string) $actor->getAuthIdentifier(),
                'expires_at' => $expiry,
                'accepted_at' => null,
                'revoked_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->record($tenantId, $actor, 'core.tenant.invitation_created', $id, [
                'email' => $email,
                'role_id' => $roleId,
                'expires_at' => $expiry->toIso8601String(),
            ]);
        });

        return ['id' => $id, 'token' => $token, 'expires_at' => $expiry];
    }

    public function accept(Authenticatable&MustVerifyEmail $invitee, string $token): string
    {
        if (! $invitee->hasVerifiedEmail()) {
            throw new AuthorizationException('A verified email address is required to accept a tenant invitation.');
        }

        if (! preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            throw new InvalidArgumentException('The invitation token is invalid.');
        }

        $email = strtolower(trim($invitee->getEmailForVerification()));
        $tokenHash = hash('sha256', $token);

        return DB::transaction(function () use ($invitee, $email, $tokenHash): string {
            $invitation = DB::table('core_tenant_invitations')
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (
                $invitation === null
                || $invitation->accepted_at !== null
                || $invitation->revoked_at !== null
                || now()->greaterThanOrEqualTo($invitation->expires_at)
            ) {
                throw new InvalidArgumentException('The invitation is invalid, expired, revoked or already used.');
            }

            if (! hash_equals(strtolower((string) $invitation->email), $email)) {
                throw new AuthorizationException('This invitation was issued to a different email address.');
            }

            $tenant = DB::table('tenants')
                ->where('id', $invitation->tenant_id)
                ->where('is_active', true)
                ->first();
            $role = DB::table('roles')
                ->where('id', $invitation->role_id)
                ->where('tenant_id', $invitation->tenant_id)
                ->where('is_active', true)
                ->first();

            if ($tenant === null || $role === null) {
                throw new InvalidArgumentException('The invited tenant or role is no longer active.');
            }

            $currentPermissions = DB::table('permission_role')
                ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
                ->where('permission_role.role_id', $invitation->role_id)
                ->pluck('permissions.name')
                ->map(static fn ($name): string => (string) $name)
                ->sort()
                ->values()
                ->all();

            $currentPermissionsHash = hash('sha256', json_encode($currentPermissions, JSON_THROW_ON_ERROR));
            if (! hash_equals((string) $invitation->role_permissions_hash, $currentPermissionsHash)) {
                throw new InvalidArgumentException('The invited role permissions changed; request a new invitation.');
            }

            $membership = DB::table('user_tenants')
                ->where('tenant_id', $invitation->tenant_id)
                ->where('user_id', $invitee->getAuthIdentifier())
                ->lockForUpdate()
                ->first();

            if ($membership === null) {
                DB::table('user_tenants')->insert([
                    'tenant_id' => $invitation->tenant_id,
                    'user_id' => $invitee->getAuthIdentifier(),
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } elseif ($membership->status !== 'active') {
                throw new AuthorizationException('A suspended tenant membership must be reactivated by a tenant administrator before accepting invitations.');
            }

            DB::table('role_user')->insertOrIgnore([
                'role_id' => $invitation->role_id,
                'user_id' => $invitee->getAuthIdentifier(),
                'tenant_id' => $invitation->tenant_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('core_tenant_invitations')
                ->where('id', $invitation->id)
                ->update(['accepted_at' => now(), 'updated_at' => now()]);

            $this->record((int) $invitation->tenant_id, $invitee, 'core.tenant.invitation_accepted', (string) $invitation->id, [
                'role_id' => (int) $invitation->role_id,
            ]);

            return (string) $invitation->id;
        });
    }

    public function revoke(Authenticatable $actor, string $invitationId): void
    {
        $tenantId = $this->authorizeTenantManager($actor);

        DB::transaction(function () use ($actor, $tenantId, $invitationId): void {
            $invitation = DB::table('core_tenant_invitations')
                ->where('id', $invitationId)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();

            if ($invitation === null) {
                throw new InvalidArgumentException('The invitation does not belong to the current tenant.');
            }

            if ($invitation->accepted_at !== null) {
                throw new LogicException('An accepted invitation cannot be revoked.');
            }

            if ($invitation->revoked_at !== null) {
                return;
            }

            DB::table('core_tenant_invitations')
                ->where('id', $invitationId)
                ->update(['revoked_at' => now(), 'updated_at' => now()]);

            $this->record($tenantId, $actor, 'core.tenant.invitation_revoked', $invitationId, [
                'email' => $invitation->email,
            ]);
        });
    }

    private function authorizeTenantManager(Authenticatable $actor): int
    {
        $tenantId = $this->context->tenantId();
        $contextUser = $this->context->user();

        if ($tenantId === null) {
            throw new LogicException('A tenant context is required to manage invitations.');
        }

        if (
            $contextUser === null
            || (string) $contextUser->getAuthIdentifier() !== (string) $actor->getAuthIdentifier()
        ) {
            throw new AuthorizationException('Invitation management must use the authenticated tenant-context user.');
        }

        if (! $this->access->allows($actor, 'core.rbac.manage')) {
            throw new AuthorizationException('The actor cannot manage tenant invitations.');
        }

        return $tenantId;
    }

    private function record(int $tenantId, Authenticatable $actor, string $event, string $subjectId, array $metadata): void
    {
        DB::table('core_audit_events')->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'branch_id' => null,
            'actor_id' => (string) $actor->getAuthIdentifier(),
            'event' => $event,
            'subject_type' => 'tenant_invitation',
            'subject_id' => $subjectId,
            'metadata' => json_encode($this->sanitizer->sanitize($metadata), JSON_THROW_ON_ERROR),
            'request_id' => null,
            'ip_address' => null,
            'user_agent' => null,
            'created_at' => now(),
        ]);
    }
}
