# plan(notifications): implement delivery engine, templates and retries

> Draft implementation PR scope only. Feature completion requires implementation, tests and operational evidence.

## Goal
Deliver reliable, observable multi-channel notifications as a Core service.

## Acceptance criteria
- [ ] Build versioned, localized notification templates with safe variable rendering.
- [ ] Implement email, SMS and in-app channel adapters behind contracts.
- [ ] Add preferences, suppression, delivery logs, retry/backoff and dead-letter handling.
- [ ] Prevent duplicate sends with idempotency and per-recipient throttling.
- [ ] Provide delivery status, failure diagnostics and tenant-aware settings.

## Required tests
- [ ] Template injection and localization tests.
- [ ] Retry, duplicate, dead-letter and provider outage tests.
- [ ] Tenant preferences and secret protection tests.

## Definition of done
- [ ] Implementation code included.
- [ ] Supported CI matrix passes.
- [ ] Security/failure recovery reviewed.
- [ ] Documentation and operational evidence attached.
