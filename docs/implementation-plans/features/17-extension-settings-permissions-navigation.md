# plan(extensions): register extension settings, permissions and navigation

> Draft implementation PR scope. No feature is considered complete until code, tests and operational checks are merged.

## Goal
Complete extension contributions to the admin interface and authorization model.

## Acceptance criteria
- [ ] Validate and register extension permission declarations with namespacing.
- [ ] Register admin navigation and routes only for enabled extensions and authorized users.
- [ ] Provide typed extension settings schema, validation, defaults and secret masking.
- [ ] Audit settings changes and invalidate relevant caches safely.
- [ ] Prevent extension collisions and unauthorized Core menu modification.

## Required tests
- [ ] Permission registration and removal tests.
- [ ] Navigation visibility/disabled extension tests.
- [ ] Settings schema validation and secret masking tests.

## Definition of done
- [ ] Implementation included and reviewed.
- [ ] Supported CI matrix passes.
- [ ] Security and failure-recovery review completed.
- [ ] Documentation updated; no unresolved critical/high findings.
