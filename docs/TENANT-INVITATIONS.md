# Tenant invitations

The Core foundation provides Universal\Core\Tenancy\TenantInvitationManager for tenant-scoped, one-time invitation tokens. It is registered by CoreServiceProvider.

## Create an invitation

The caller must be the authenticated user in the current TenantContext and must hold the core.rbac.manage permission. The selected role must be active in the same tenant, and the inviter must hold every permission included in that role.

~~~php
$invitation = app(TenantInvitationManager::class)->invite(
    actor: $tenantManager,
    email: 'new.member@example.com',
    roleId: $roleId,
    expiresAt: now()->addDays(7),
);

// Deliver $invitation['token'] through a configured notification channel.
// The raw token is returned once and is never stored or written to audit logs.
~~~

Invitation expiry must be in the future and no more than 30 days away. The service returns the invitation UUID, one-time raw token, and expiry timestamp. Integrations should deliver the token only to the normalized invited email address.

## Accept an invitation

Acceptance requires an authenticated user implementing Laravel's MustVerifyEmail contract, a verified email address matching the invitation, and the exact 64-character token. Acceptance is transactional and:
- Rechecks tenant and role active status.
- Rechecks a permission fingerprint captured when the invitation was issued, preventing later role-permission changes from silently increasing the invitee's access.
- Creates the tenant membership if missing.
- Rejects suspended memberships; only a tenant manager can reactivate those memberships explicitly.
- Assigns the invited tenant role and marks the invitation accepted in the same transaction.

The token is one-time. Accepted, expired, revoked, malformed, or mismatched invitations cannot be used.

## Revoke

A tenant manager can revoke an unaccepted invitation from the current tenant. Accepted invitations cannot be revoked. Repeating a revoke on an already revoked invitation is idempotent.

## Security and integration boundary

- Tokens are generated from 256 bits of cryptographic randomness; only a SHA-256 token hash is persisted.
- The raw token is never included in audit metadata.
- Role permissions are checked both when inviting and again through the stored permission fingerprint at acceptance.
- A role foreign key preserves referential integrity; the service verifies that the role belongs to the same tenant both when issuing and accepting the invitation.
- The service does not send email itself. Use the independent Core notification channel adapters to deliver the returned token.
