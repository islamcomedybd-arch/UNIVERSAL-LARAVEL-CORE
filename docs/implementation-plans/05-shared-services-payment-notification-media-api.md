# Shared integration services

> Planning/scope PR. This document defines implementation work and acceptance criteria; it does not claim the feature implementation is complete.

## Goal
Implement production-grade provider-neutral services behind stable Core contracts.

## Dependencies
Integration contracts, tenant context, audit log, queue infrastructure and webhook verifier.

## Implementation acceptance criteria
- [ ] Build payment orchestration for checkout, intent, capture, refund, cancellation, reconciliation and immutable transaction ledger.
- [ ] Add provider adapters with encrypted credentials, signature verification, idempotency and sandbox/live modes; keep providers pluggable.
- [ ] Implement notification templates, localization, channel adapters, delivery logs, retries, backoff, dead-letter handling and preferences.
- [ ] Build media library with local/S3-compatible storage adapters, private/public visibility, signed URLs, validation, quotas and cleanup.
- [ ] Implement API token lifecycle, scopes, versioning, pagination, rate limits, idempotency and consistent error envelopes.
- [ ] Complete inbound/outbound webhooks with endpoint registration, retries, delivery logs, replay protection and secret rotation.
- [ ] Expose health checks, audit events and tenant-aware configuration for every service.

## Required automated and operational tests
- [ ] Payment lifecycle, duplicate callback, partial refund and reconciliation tests.
- [ ] Notification retry/dead-letter and template rendering tests.
- [ ] Media authorization, MIME spoofing, path traversal and storage failure tests.
- [ ] API scope, throttling, token revocation and webhook replay/idempotency tests.

## Definition of done
- [ ] Implementation committed in this workstream or linked implementation PRs.
- [ ] Tests run on supported CI matrix and results are green.
- [ ] Security review completed for relevant trust boundaries.
- [ ] Documentation and upgrade/rollback behavior updated.
- [ ] No unresolved critical/high findings; no unsupported completion claims.
