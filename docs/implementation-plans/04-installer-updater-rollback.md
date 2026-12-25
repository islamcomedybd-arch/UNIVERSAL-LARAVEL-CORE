# Installer, updater and release management

> Planning/scope PR. This document defines implementation work and acceptance criteria; it does not claim the feature implementation is complete.

## Goal
Provide safe installation and upgrades on managed servers and shared hosting without requiring shell access.

## Dependencies
Core versioning, extension lifecycle, backup/restore and compatibility metadata.

## Implementation acceptance criteria
- [ ] Build guided web installer for environment, database, app URL, storage, mail and initial platform operator.
- [ ] Add preflight checks for PHP/extensions, writable paths, database version, memory, upload limits and required services.
- [ ] Use one-time install lock and secure setup-token lifecycle; prevent public reinstallation.
- [ ] Implement signed update manifests, compatibility checks, maintenance windows, update locks and resumable downloads.
- [ ] Upgrade Core and installed extensions in deterministic order with pre/post hooks and health checks.
- [ ] Provide rollback/recovery strategy for code, schema and assets; explicitly block unsafe irreversible migrations.
- [ ] Document cPanel/File Manager deployment and no-SSH recovery path.

## Required automated and operational tests
- [ ] Clean install on supported PHP/database matrix.
- [ ] Interrupted download/update and concurrent updater tests.
- [ ] Upgrade/rollback from each supported prior schema version.
- [ ] Shared-hosting/cPanel rehearsal with permissions and no terminal access.

## Definition of done
- [ ] Implementation committed in this workstream or linked implementation PRs.
- [ ] Tests run on supported CI matrix and results are green.
- [ ] Security review completed for relevant trust boundaries.
- [ ] Documentation and upgrade/rollback behavior updated.
- [ ] No unresolved critical/high findings; no unsupported completion claims.
