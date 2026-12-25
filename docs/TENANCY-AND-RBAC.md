# Core tenancy and authorization foundation

## Middleware

The package registers two middleware aliases:

- `core.tenant`: requires an authenticated user, validates `X-Tenant-ID`, and checks an active row in `user_tenants` against an active tenant.
- `core.branch`: requires tenant context, validates `X-Branch-ID`, and checks the branch belongs to the selected tenant and the user is assigned in `user_branches`.

Apply them after authentication, in this order:

```php
Route::middleware(['auth', 'core.tenant', 'core.branch'])->group(function () {
    // Tenant- and branch-scoped endpoints.
});
```

Branch middleware is optional for endpoints that operate at tenant scope. Never accept tenant or branch identifiers from request bodies as a substitute for these checks.

## User model integration

Add `Universal\\Core\\Concerns\\HasCoreTenancy` to the host application's authenticatable user model to expose the `coreTenants()` relationship for application UI and tenant selection. The middleware itself checks the pivot tables directly and does not require this trait.

The platform scaffold uses Laravel session authentication, disables public registration, and exposes `core:user:invite {email} --name="..."` for operator-created accounts. Invitees receive password setup and email-verification links; the dashboard requires a verified email. Configure a real mail transport before inviting users. After invitation, run `core:tenant:bootstrap {name} {slug} {ownerEmail}` to create the organization and grant its first owner tenant-scoped management permissions.

## Authorization

Inject `Universal\\Core\\Authorization\\CoreAccess` and call `hasRole($user, 'role-name')` or `allows($user, 'permission.name')`. Both methods require an established tenant context and evaluate tenant-owned roles and assignments within that tenant. Permission definitions are shared; role definitions, permission grants, and user-role assignments are tenant-scoped. `TenantRoleManager` provides tenant-scoped role creation, permission synchronization, assignment, revocation, and deletion; callers need `core.rbac.manage`, may only grant permissions they already hold, and every successful change is audited. The last active tenant manager role cannot be removed.

## Data isolation responsibilities

Use `Universal\\Core\\Concerns\\BelongsToCoreTenant` on each tenant-owned Eloquent model. It scopes reads, updates, and deletes to the current tenant, denies queries when no tenant context exists, assigns the active tenant on create, and rejects attempts to create or move a record under another tenant. Use `Universal\\Core\\Concerns\\BelongsToCoreBranch` for branch-owned models; it requires both contexts and scopes records by both tenant and branch.

These traits do not scope raw query-builder or bulk operations, exports, or scheduled tasks. Those entry points must establish a verified tenant/branch context and include the relevant keys explicitly. For queued jobs, add `new Universal\\Core\\Tenancy\\RestoreTenantContext($tenantId, $actorId, $branchId)` to the job's `middleware()` list. It reloads the actor and rechecks active tenant/branch membership for every attempt, then restores the previous context even when the job fails. Do not serialize request headers or trust client-supplied tenant identifiers when dispatching jobs. Do not treat middleware or model scopes as a replacement for authorization tests.

## Migration

The service provider loads the Core migration automatically. It creates tenant, branch, membership, role, and permission tables. The host application's user table is intentionally not modified.
