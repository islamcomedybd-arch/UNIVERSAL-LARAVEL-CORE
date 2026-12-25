# plan(tenancy): enforce raw query, export and scheduled-job isolation

> Draft implementation PR scope. The checklist is not a completion claim; implementation commits and passing tests are required.

## Goal
Close tenant isolation gaps beyond Eloquent model scopes.

## Acceptance criteria
- [ ] Inventory raw query-builder, DB facade, bulk operations, reports and exports.
- [ ] Require explicit tenant/branch context in CLI and scheduled tasks.
- [ ] Propagate and revalidate tenant context in every queued job and retry.
- [ ] Add database-per-tenant connection strategy behind a tenancy contract or record a justified deferral ADR.
- [ ] Add automated isolation tests for reads, writes, deletes, exports and background work.

## Required tests
- [ ] Raw SQL and bulk update/delete isolation tests.
- [ ] Queue retry/chained job/scheduler/CLI context tests.
- [ ] Shared DB and optional tenant connection contract tests.

## Dependencies
Parent workstream: #20. Shared contracts and existing Core foundation must be inspected before implementation.

## Definition of done
- [ ] Production implementation included.
- [ ] Supported CI matrix passes.
- [ ] Security review and docs completed.
- [ ] No unresolved critical/high findings.
