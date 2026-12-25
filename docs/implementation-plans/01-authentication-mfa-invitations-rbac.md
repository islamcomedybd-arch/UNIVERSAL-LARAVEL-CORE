# Authentication, identity and authorization

> Planning/scope PR. This document defines implementation work and acceptance criteria; it does not claim the feature implementation is complete.

## Goal
Deliver a complete secure identity and access-management experience on top of the merged authentication and tenant-scoped RBAC foundation.

## Dependencies
Existing authentication, tenant context, CoreAccess and platform-operator registry.

## Implementation acceptance criteria
- [ ] Add configurable TOTP MFA with recovery codes, enrollment, challenge, reset and enforced policy options.
- [ ] Implement invitation lifecycle: create, resend, expire, revoke, accept, email verification and tenant/branch-safe role assignment.
- [ ] Build role/permission administration UI with protected system roles, least-privilege defaults and auditable grant/revoke operations.
- [ ] Complete authorization matrix for web, API, jobs, exports, bulk actions and ownership checks.
- [ ] Add login/session/device controls, password policy, throttling, account lockout and security notifications.
- [ ] Cover verified/unverified users, recovery, replay, privilege escalation, cross-tenant access and invitation abuse with automated tests.

## Required automated and operational tests
- [ ] Feature tests for MFA enrollment/challenge/recovery and policy enforcement.
- [ ] Invitation expiry, replay, revoke, tenant binding and role assignment tests.
- [ ] Policy matrix tests across web/API/queue/export and tenant boundaries.
- [ ] Security tests for privilege escalation, session invalidation and rate limits.

## Definition of done
- [ ] Implementation committed in this workstream or linked implementation PRs.
- [ ] Tests run on supported CI matrix and results are green.
- [ ] Security review completed for relevant trust boundaries.
- [ ] Documentation and upgrade/rollback behavior updated.
- [ ] No unresolved critical/high findings; no unsupported completion claims.
