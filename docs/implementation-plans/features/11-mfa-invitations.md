# plan(auth): implement MFA and invitation acceptance

> Draft implementation PR scope. The checklist is not a completion claim; implementation commits and passing tests are required.

## Goal
Complete user MFA and invitation acceptance as a focused security workstream.

## Acceptance criteria
- [ ] TOTP enrollment, challenge, recovery codes and secure reset.
- [ ] Invitation tokens are single-use, expiring, revocable and tenant/branch-bound.
- [ ] Invitation acceptance verifies email and applies only authorized least-privilege roles.
- [ ] Rate-limit login, MFA, recovery, resend and invitation acceptance endpoints.
- [ ] Audit enrollment, recovery, invite issue/revoke/accept and suspicious failures.

## Required tests
- [ ] MFA recovery and replay tests.
- [ ] Expired/revoked/reused invitation tests.
- [ ] Cross-tenant role injection and brute-force tests.

## Dependencies
Parent workstream: #19. Shared contracts and existing Core foundation must be inspected before implementation.

## Definition of done
- [ ] Production implementation included.
- [ ] Supported CI matrix passes.
- [ ] Security review and docs completed.
- [ ] No unresolved critical/high findings.
