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

## Authorization

Inject `Universal\\Core\\Authorization\\CoreAccess` and call `hasRole($user, 'role-name')` or `allows($user, 'permission.name')`. Both methods require an established tenant context and evaluate assignments within that tenant. Permission definitions are shared; role assignments are tenant-scoped.

## Data isolation responsibilities

This package establishes tenant and branch context and validates membership. It cannot automatically scope arbitrary product queries. Every tenant-owned model, repository, queued job, export, and scheduled task must explicitly apply the tenant key and propagate the context. Do not treat middleware alone as a complete isolation guarantee.

## Migration

The service provider loads the Core migration automatically. It creates tenant, branch, membership, role, and permission tables. The host application's user table is intentionally not modified.
