# Independent plugin and extension runtime

> Planning/scope PR. This document defines implementation work and acceptance criteria; it does not claim the feature implementation is complete.

## Goal
Turn the current extension metadata and signed-package foundation into a secure, independently installable runtime.

## Dependencies
Extension registry and package signature verification already merged; product contracts and tenant context.

## Implementation acceptance criteria
- [ ] Define a versioned extension manifest, dependency declarations, capability permissions and compatibility constraints.
- [ ] Register providers, routes, commands, events, listeners, navigation and settings only after trust and compatibility checks.
- [ ] Implement install, activate, deactivate, upgrade, uninstall, rollback and recovery as locked transactional lifecycle operations.
- [ ] Run extension migrations with ordering, tenant scope, rollback safety and migration history.
- [ ] Enforce extension sandbox boundaries, file/path validation, archive limits, signature/key rotation and supply-chain policy.
- [ ] Support extension settings, permission registration, admin navigation and health diagnostics.
- [ ] Keep extensions independent: no undeclared plugin-to-plugin runtime dependency; expose stable Core contracts.

## Required automated and operational tests
- [ ] Malicious ZIP/path traversal, signature, archive bomb and tampered manifest tests.
- [ ] Lifecycle concurrency/locking, failed install rollback and failed upgrade recovery tests.
- [ ] Migration up/down and dependency compatibility tests.
- [ ] Disabled extension route/command/event isolation tests.

## Definition of done
- [ ] Implementation committed in this workstream or linked implementation PRs.
- [ ] Tests run on supported CI matrix and results are green.
- [ ] Security review completed for relevant trust boundaries.
- [ ] Documentation and upgrade/rollback behavior updated.
- [ ] No unresolved critical/high findings; no unsupported completion claims.
