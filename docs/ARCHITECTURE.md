# Architecture

## 1. Purpose

Universal Laravel Core is a shared Laravel foundation for independently deployable business products. It is not a monolithic ERP and does not own the business workflows of its products.

## 2. Logical layers

### Layer A — Laravel runtime foundation

Laravel application lifecycle, configuration, service container, database connections, queues, cache, filesystem, scheduler, logging, validation, and automated test infrastructure.

### Layer B — Universal Core

Core capabilities that are genuinely common across products:

- Identity and authentication adapters
- Authorization primitives (roles, permissions, policies)
- Tenant context and tenant lifecycle
- Branch context and branch-scoped access
- Extension registry and lifecycle orchestration
- Shared payment orchestration contracts (not product checkout rules)
- Notification delivery contracts and channel adapters
- Media metadata and storage abstraction
- Audit events and security event recording
- API authentication, versioning conventions, and webhook infrastructure
- Installer, updater, backup, and restore orchestration

### Layer C — Product packages

Each product owns its domain and user experience. Examples include E-commerce, LMS, School, Hospital, HRM, CRM, ERP, Hotel, POS, and Booking. A product may depend on Core contracts and explicitly declared shared packages, but not on another product.

### Layer D — Addons

Addons extend a product or Core through a declared contract. Each addon declares its identifier, version, compatibility, dependencies, permissions, routes, migrations, settings, and lifecycle hooks. Addons must not import another addon’s internal implementation.

## 3. Deployment model

The first implementation should support a single Laravel deployment with one selected product and optional compatible addons. Multiple products may coexist only when explicitly declared compatible and isolated by their package boundaries.

The accepted commercial delivery model supports both vendor-hosted SaaS and self-hosted downloadable licenses. Product packages remain independent of the delivery mode. SaaS product deployments run in a vendor-operated data plane with enforced tenant isolation; self-hosted product deployments store business data in customer-controlled infrastructure. A separate vendor control plane manages editions, billing, subscriptions, licenses, support, and signed releases. Deployment mode is explicit configuration and must never be inferred from untrusted request data. See [ADR 0004](adr/0004-dual-product-delivery-model.md).

Database-per-tenant must remain an architectural option. The initial tenancy implementation may use shared-database row isolation, provided every tenant-owned record is scoped and authorization is enforced on the server. The tenancy strategy must be configurable behind contracts rather than embedded in product code.

Branch isolation is an additional scope inside a tenant. A user’s effective access is the intersection of tenant membership, role/permission, and branch access. Platform operators may have explicitly audited cross-tenant capabilities.

## 4. Dependency direction

Allowed dependency direction:

`Laravel runtime -> Core contracts/services -> Product packages -> Product addons`

An addon may depend on its declared host contract and compatible shared packages. Core must never depend on a product. Product A must never depend on Product B. Circular dependencies are forbidden.

## 5. Extension isolation

- Discover extensions from trusted, registered locations; do not execute arbitrary uploaded PHP during discovery.
- Validate manifest schema, signature/trust policy, package identity, version, and compatibility before installation.
- Run migrations through a controlled lifecycle with locking and recorded migration state.
- Deactivation must stop routes, scheduled work, listeners, and UI registration without deleting data.
- Uninstallation must require an explicit data-retention decision and a verified backup.
- Failed activation or upgrade must leave the previous working state recoverable.
- Never allow an extension to silently modify Core-owned tables.

## 6. Database ownership

Core owns only Core tables. Each product and addon owns namespaced tables and migrations. Every tenant-owned table must have a documented isolation strategy, normally a non-null tenant key plus appropriate indexes and foreign-key constraints. Global reference data must be explicitly classified as global.

Do not use product-specific columns in Core tables. Cross-domain communication uses stable contracts and events, not direct table coupling.

## 7. Integration patterns

Use interfaces, events, queues, and versioned APIs for cross-boundary communication. Events must have documented payload schemas and delivery semantics. Handlers should be idempotent where retries are possible. Webhooks must be authenticated, replay-protected, and observable.

## 8. Operational architecture

Installation, updates, backups, restores, health checks, queue recovery, and maintenance mode are first-class product capabilities. Long-running or destructive operations must be observable, authorized, and recoverable. Shared hosting support must be validated against actual PHP extensions, file permissions, execution limits, and database versions before release claims are made.

## 9. Decisions intentionally deferred

The following decisions require compatibility verification before being frozen:

- Exact Laravel and PHP support matrix
- Shared-database versus database-per-tenant rollout sequence
- Frontend stack and admin component system
- License activation frequency, offline grace period, and revocation latency
- SaaS data residency, tenant isolation tiers, and service-level commitments
- Payment provider selection and PCI responsibility boundaries

These choices must be recorded as Architecture Decision Records (ADRs), with alternatives and migration implications.
