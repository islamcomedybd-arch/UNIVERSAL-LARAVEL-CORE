# ADR 0003: Identity, authorization, and tenant context

## Status
Accepted for the first shared-database implementation.

## Decision
Core owns tenant and branch records, memberships, role assignments, and permission definitions. Product packages continue to own their users' business profiles and domain authorization. Core tenant selection is explicit per request and is never inferred from an untrusted host or query parameter.

Authenticated requests select a tenant with the X-Tenant-ID header. The middleware verifies an active membership before setting request-scoped TenantContext. Branch selection is a second, optional middleware step using X-Branch-ID; it verifies tenant ownership and active user membership. APIs and web routes must apply the middleware explicitly.

Role assignments are tenant-scoped. Permission names are stable strings and are evaluated through CoreAccess. No implicit super-admin bypass is provided. Platform-wide operator access must be separately designed, audited, and tested.

## Consequences
- Tenant context is request-scoped to avoid cross-request leakage in long-lived workers.
- Product-owned tables still require explicit tenant predicates or a future tenant-scoped repository contract.
- The first migration deliberately avoids modifying the host application's users table.
- Applications must add the HasCoreTenancy trait to their authenticatable user model to enable tenant middleware.
- This is a foundation, not a complete isolation guarantee; every tenant-owned query and background job must propagate context.
