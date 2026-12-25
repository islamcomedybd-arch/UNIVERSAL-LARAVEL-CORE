# plan(extensions): add trusted provider, route and event registration

> Draft implementation PR scope. No feature is considered complete until code, tests and operational checks are merged.

## Goal
Safely activate trusted extension code through explicit Core-managed runtime registration.

## Acceptance criteria
- [ ] Define runtime contract for providers, routes, commands, events, listeners and scheduled tasks.
- [ ] Load only verified, compatible packages from trusted immutable paths.
- [ ] Register contributions only while extension is enabled; remove them on disable.
- [ ] Enforce declared capabilities and permissions before runtime registration.
- [ ] Prevent route, command, event and service-provider leakage from disabled extensions.

## Required tests
- [ ] Disabled extension cannot register route/command/listener tests.
- [ ] Untrusted package never executes code tests.
- [ ] Runtime registration order and conflict tests.

## Definition of done
- [ ] Implementation included and reviewed.
- [ ] Supported CI matrix passes.
- [ ] Security and failure-recovery review completed.
- [ ] Documentation updated; no unresolved critical/high findings.
