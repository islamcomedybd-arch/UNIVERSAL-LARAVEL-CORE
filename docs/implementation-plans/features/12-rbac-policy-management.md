# plan(auth): complete role UI and authorization policy matrix

> Draft implementation PR scope. The checklist is not a completion claim; implementation commits and passing tests are required.

## Goal
Finish administrative role management and consistent authorization enforcement.

## Acceptance criteria
- [ ] Role and permission CRUD UI with protected system roles.
- [ ] Explicit policies for every sensitive model, action, export and bulk operation.
- [ ] Document action-by-role-by-tenant/branch authorization matrix.
- [ ] Prevent self-escalation, owner lockout and unauthorized role assignment.
- [ ] Audit all permission and role changes.

## Required tests
- [ ] Policy matrix feature tests for web/API/CLI/jobs.
- [ ] Self-escalation and last-owner lockout tests.
- [ ] Branch and tenant ownership tests.

## Dependencies
Parent workstream: #19. Shared contracts and existing Core foundation must be inspected before implementation.

## Definition of done
- [ ] Production implementation included.
- [ ] Supported CI matrix passes.
- [ ] Security review and docs completed.
- [ ] No unresolved critical/high findings.
