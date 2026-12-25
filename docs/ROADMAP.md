# Roadmap and Release Gates

## Phase 0 — Architecture foundation

- [x] Establish product vision and architectural boundaries.
- [x] Define dependency direction and package ownership.
- [x] Define extension lifecycle and quality expectations.
- [x] Select Laravel 13 and PHP 8.3+ as the initial baseline.
- [x] Select monorepo-first Composer package topology.
- [x] Select first-party tenant-scoped RBAC and shared-database isolation as the initial strategy.
- [x] Select SaaS and self-hosted delivery for independent product packages.
- [ ] Select the admin frontend and finalize online/offline license policy.

## Phase 1 — Runnable Laravel foundation

- [x] Add the initial Laravel 13 application scaffold (CI/install verification pending).
- [x] Add Composer path repository for the first Core package; product/addon repositories will be added with their first packages.
- [x] Add environment example and initial PHP CI/test matrix; static analysis and formatting gates remain to be added.
- [x] Enable Laravel's /up health route and structured logging configuration.
- [x] Configure SQLite in-memory database tests.

**Gate:** clean install, CI green, documented supported runtime, no secrets committed.

## Phase 2 — Identity and authorization

- [x] Session authentication, password recovery, email verification, and invite-only account provisioning.
- [x] Tenant-scoped role definitions, permission assignment, access checks, and initial owner bootstrap.
- [ ] MFA, account invitation acceptance workflow, and role-management UI.
- [ ] Policies and a complete authorization matrix.
- [x] Platform operator and tenant membership boundaries.

**Gate:** authorization matrix and privilege-escalation tests pass.

## Phase 3 — Tenancy and branches

- [ ] Tenant lifecycle management.
- [x] Tenant and branch request context with membership-checking middleware.
- [x] Tenant/branch Eloquent scopes and composite database constraints for role and branch memberships.
- [x] Tenant-aware queued-job middleware that revalidates actor membership and restores prior context.
- [ ] Explicit tenant/branch scoping for raw queries, exports, scheduled tasks, and comprehensive read/write isolation tests.
- [ ] Optional database-per-tenant connection strategy.

**Gate:** cross-tenant and cross-branch access tests pass for reads, writes, exports, jobs, and APIs.

## Phase 4 — Extension manager

- [x] Metadata manifest schema and validator.
- [x] Dependency compatibility checks and cycle detection.
- [x] Metadata-only register/install/enable/disable/uninstall transitions.
- [x] Signed ZIP verification, bounded private extraction, and metadata registration without executing package code.
- [x] Platform-operator-gated extension registry and signed ZIP upload UI.
- [ ] Trusted runtime registration, migration execution, and install/upgrade rollback.
- [ ] Migration registry, locking, rollback/recovery, and audit events.
- [ ] Extension settings and navigation/permission registration.

**Gate:** lifecycle and failure-injection tests pass; disable never deletes data.

## Phase 5 — Shared services

- [x] Provider-neutral payment gateway and notification channel contracts.
- [ ] Payment orchestration, real provider adapters, and transaction management.
- [ ] Notification delivery, retries, templates, and channel adapters.
- [ ] Media metadata and storage adapters.
- [x] Explicit audit event recording and payload sanitization.
- [ ] Automatic security-event coverage and external tamper-evident shipping.
- [ ] API tokens, versioning, webhooks, idempotency.

**Gate:** provider sandbox, signature, retry, duplicate, and failure tests pass.

## Phase 6 — Operations and commercial readiness

- [ ] Installer suitable for supported hosting environments.
- [ ] Core/product updater with compatibility preflight.
- [ ] Backup, restore, integrity verification, and recovery documentation.
- [ ] Product/addon licensing and entitlement checks.
- [ ] Admin theme/navigation foundations.

**Gate:** clean installation, upgrade, rollback, backup, and restore rehearsals pass on supported environments.

## Phase 7 — Reference products

- [ ] Build a small reference product to validate product boundaries.
- [ ] Build a second product to prove Core reuse without copying product code.
- [ ] Publish product packaging and addon developer documentation.

**Gate:** both products install and test independently; removing one does not break the other.

## Phase 8 — Commercial business platform

- [ ] Pricing and Free/Basic/Pro/Enterprise edition entitlements.
- [ ] Customer portal for licenses, invoices, renewals, account management, and secure downloads.
- [ ] Product documentation and customer help center.
- [ ] Support tickets, bug reports, and measurable support SLAs.
- [ ] License agreement, terms, privacy, cancellation, and refund policies reviewed for the operating jurisdictions.
- [ ] Signed release distribution with changelogs, compatibility metadata, and provenance.
- [ ] End-to-end tests for onboarding, installation, activation, data export, renewal, cancellation, refund, and support SLA handling.

**Gate:** a customer can purchase, install, update, operate, export data from, and exit a product with documented support and privacy guarantees.

## Release policy

No phase is considered complete because its files or UI exist. Completion requires automated tests, security review, operational evidence, and documentation. Never label a release production-ready before installation, upgrade, rollback, backup, restore, and isolation gates pass.
