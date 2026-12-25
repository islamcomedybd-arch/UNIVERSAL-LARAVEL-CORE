# plan(tenancy): implement tenant and branch lifecycle management

> Draft implementation PR scope. The checklist is not a completion claim; implementation commits and passing tests are required.

## Goal
Implement complete tenant and branch administration lifecycle.

## Acceptance criteria
- [ ] Create, edit, suspend, reactivate, archive and safely delete tenants.
- [ ] Create, move, suspend, archive and delete branches with parent integrity.
- [ ] Tenant/branch onboarding, owner assignment and membership management.
- [ ] Data-retention/export and safe deletion policy before destructive operations.
- [ ] Audit tenant and branch lifecycle transitions.

## Required tests
- [ ] Tenant/branch lifecycle state transition tests.
- [ ] Suspended tenant access denial across web/API/jobs.
- [ ] Deletion retention and referential integrity tests.

## Dependencies
Parent workstream: #20. Shared contracts and existing Core foundation must be inspected before implementation.

## Definition of done
- [ ] Production implementation included.
- [ ] Supported CI matrix passes.
- [ ] Security review and docs completed.
- [ ] No unresolved critical/high findings.
