# plan(extensions): implement migration registry, locking and rollback

> Draft implementation PR scope. No feature is considered complete until code, tests and operational checks are merged.

## Goal
Provide a safe extension-owned database migration lifecycle.

## Acceptance criteria
- [ ] Track migration identity, package version, checksum and execution status.
- [ ] Run migrations under distributed locks and deterministic dependency order.
- [ ] Prevent extension migrations from modifying Core-owned tables outside approved contracts.
- [ ] Support upgrade, rollback and failed migration recovery with backups/preflight.
- [ ] Audit each migration and clearly flag irreversible migrations.

## Required tests
- [ ] Concurrent install/upgrade lock tests.
- [ ] Migration failure rollback and retry tests.
- [ ] Checksum drift, downgrade and dependency ordering tests.

## Definition of done
- [ ] Implementation included and reviewed.
- [ ] Supported CI matrix passes.
- [ ] Security and failure-recovery review completed.
- [ ] Documentation updated; no unresolved critical/high findings.
