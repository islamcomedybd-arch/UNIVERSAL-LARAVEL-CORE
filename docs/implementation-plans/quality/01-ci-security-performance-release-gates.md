# plan(quality): add static analysis, security scans and production release gates

> Draft implementation PR scope. These capabilities are not certified complete in the current repository.

## Goal
Make quality and production readiness enforceable in CI and release operations.

## Acceptance criteria
- [ ] Select frontend/admin stack and record unresolved architectural decisions as ADRs where relevant.
- [ ] Add static analysis, formatting, secret scanning, dependency audit and supply-chain verification.
- [ ] Require test coverage for supported PHP/database matrix and product package contracts.
- [ ] Add performance/load tests and security adversarial suites for tenant, plugin, API, payment and backup boundaries.
- [ ] Define clean install, upgrade, rollback, backup/restore and shared-hosting release rehearsals.
- [ ] Publish support matrix, performance baseline, RPO/RTO and release checklist.

## Required tests
- [ ] CI required-check validation and failure injection.
- [ ] Static analysis and security scan fixtures.
- [ ] Load/stress tests and retained release evidence.
- [ ] Full install/upgrade/rollback/restore rehearsal.

## Definition of done
- [ ] Implementation and documentation are reviewed.
- [ ] Security and operational tests pass.
- [ ] Customer journey/release evidence attached.
- [ ] No unresolved critical/high findings.
