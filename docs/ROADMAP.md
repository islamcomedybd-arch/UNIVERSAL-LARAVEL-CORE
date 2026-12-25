# Roadmap and Release Gates

## Phase 0 — Architecture foundation

- [x] Establish product vision and architectural boundaries.
- [x] Define dependency direction and package ownership.
- [x] Define extension lifecycle and quality expectations.
- [x] Select Laravel 13 and PHP 8.3+ as the initial baseline.
- [x] Select monorepo-first Composer package topology.
- [ ] Approve remaining architecture decisions for tenancy, RBAC, and frontend.

## Phase 1 — Runnable Laravel foundation

- [x] Add the initial Laravel 13 application scaffold (CI/install verification pending).
- [x] Add Composer path repository for the first Core package; product/addon repositories will be added with their first packages.
- [x] Add environment example and initial PHP CI/test matrix; static analysis and formatting gates remain to be added.
- [x] Enable Laravel's /up health route and structured logging configuration.
- [x] Configure SQLite in-memory database tests.

**Gate:** clean install, CI green, documented supported runtime, no secrets committed.

## Phase 2 — Identity and authorization

- [ ] Authentication, account recovery, MFA-ready interfaces.
- [ ] Roles, permissions, policies, and permission seeding.
- [ ] Platform operator and tenant membership boundaries.

**Gate:** authorization matrix and privilege-escalation tests pass.

## Phase 3 — Tenancy and branches

- [ ] Tenant lifecycle and tenant context.
- [ ] Branch lifecycle and branch context.
- [ ] Tenant-scoped repositories/queries and database constraints.
- [ ] Optional database-per-tenant connection strategy.

**Gate:** cross-tenant and cross-branch access tests pass for reads, writes, exports, jobs, and APIs.

## Phase 4 — Extension manager

- [ ] Manifest schema and validator.
- [ ] Dependency resolver and cycle detection.
- [ ] Install/enable/disable/upgrade/uninstall state machine.
- [ ] Migration registry, locking, rollback/recovery, and audit events.
- [ ] Extension settings and navigation/permission registration.

**Gate:** lifecycle and failure-injection tests pass; disable never deletes data.

## Phase 5 — Shared services

- [ ] Payment orchestration and provider adapter contract.
- [ ] Notifications and delivery channels.
- [ ] Media metadata and storage adapters.
- [ ] Audit/security events.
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

## Release policy

No phase is considered complete because its files or UI exist. Completion requires automated tests, security review, operational evidence, and documentation. Never label a release production-ready before installation, upgrade, rollback, backup, restore, and isolation gates pass.
