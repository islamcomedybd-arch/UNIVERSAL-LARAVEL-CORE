# Tenant and branch management

> Planning/scope PR. This document defines implementation work and acceptance criteria; it does not claim the feature implementation is complete.

## Goal
Make tenant and branch boundaries enforceable across every data access path, not only model scopes.

## Dependencies
TenantContext, tenant-scoped RBAC and queue context restoration already on main.

## Implementation acceptance criteria
- [ ] Provide tenant and branch create, update, suspend, reactivate, archive and deletion workflows with ownership safeguards.
- [ ] Introduce a single documented tenant/branch context contract for HTTP, API, CLI, scheduled commands and queued jobs.
- [ ] Audit and protect raw query-builder calls, bulk updates/deletes, exports, reports, search indexes and file/media access.
- [ ] Add tenant-aware database constraints and indexes where supported; document safe cross-tenant platform operations.
- [ ] Evaluate optional database-per-tenant adapter without coupling products to a specific tenancy strategy.
- [ ] Add tenant-switch authorization, audit trail, context leakage detection and safe failure when context is missing.

## Required automated and operational tests
- [ ] Cross-tenant read/write/delete/export/API tests.
- [ ] Queue retry, chained job, scheduled task and CLI context tests.
- [ ] Raw query and bulk-operation isolation tests.
- [ ] Tenant suspension, deletion and branch hierarchy tests.

## Definition of done
- [ ] Implementation committed in this workstream or linked implementation PRs.
- [ ] Tests run on supported CI matrix and results are green.
- [ ] Security review completed for relevant trust boundaries.
- [ ] Documentation and upgrade/rollback behavior updated.
- [ ] No unresolved critical/high findings; no unsupported completion claims.
