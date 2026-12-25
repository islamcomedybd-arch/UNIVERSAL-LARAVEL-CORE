# Tenant lifecycle operations

The Core foundation exposes `Universal\\Core\\Tenancy\\TenantLifecycleManager` for platform-level tenant and branch provisioning. The manager is registered by `CoreServiceProvider`.

Every operation requires an authenticated actor that implements Laravel's `MustVerifyEmail` contract, has a verified email address, and is present in `core_platform_operators`. Tenant and branch operations are transactional and emit Core audit events.

## Provision a tenant

```php
$tenant = app(TenantLifecycleManager::class)->createTenant(
    actor: $platformOperator,
    name: 'Acme School',
    slug: 'acme-school',
    ownerId: $owner->getAuthIdentifier(),
);
```

Provisioning creates:
- An active tenant with an empty settings object.
- An active tenant membership for the designated owner.
- A tenant-scoped `owner` role with only `core.rbac.manage`.
- An assignment of that role to the designated owner.

The service deliberately does not grant product-specific permissions.

## Branches and membership

Use `createBranch` to create an active branch under an active tenant. Use `addMember` to create an active tenant membership. Use `assignMemberToBranch` to attach an active tenant member to a branch belonging to that same tenant.

All branch assignments validate both the tenant/branch relationship and the active membership before writing. The database's composite tenant foreign keys remain the final integrity boundary.

## Suspension and reactivation

`setTenantActive($actor, $tenantId, false)` suspends a tenant and deactivates all its branches. Reactivating a tenant does not silently reactivate branches. An operator must explicitly reactivate each desired branch with `setBranchActive`. A branch cannot be activated while its tenant is suspended.

## Security boundaries

- Tenant IDs supplied by callers are always reloaded and checked; caller-provided tenant/branch pairs are never trusted.
- Owner role creation is tenant-scoped and starts with only the Core RBAC management permission.
- Membership and branch assignment operations are idempotent.
- Tenant and branch state changes are recorded in `core_audit_events`.
- The manager does not delete tenants or memberships; destructive lifecycle operations require a separately reviewed retention and data-erasure policy.
