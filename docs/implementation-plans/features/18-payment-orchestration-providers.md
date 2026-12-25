# plan(payments): implement payment orchestration and provider adapters

> Draft implementation PR scope. No feature is considered complete until code, tests and operational checks are merged.

## Goal
Turn payment contracts into a secure provider-neutral transaction service.

## Acceptance criteria
- [ ] Implement checkout/payment intent, authorize, capture, void, refund and reconciliation lifecycle.
- [ ] Persist immutable transaction ledger and idempotency keys.
- [ ] Add provider adapters with encrypted credentials and sandbox/live separation.
- [ ] Verify provider callbacks and map them to valid transaction state transitions.
- [ ] Handle retries, timeouts, duplicate callbacks, partial refunds and chargeback states.

## Required tests
- [ ] Provider sandbox contract tests.
- [ ] Duplicate callback, refund and reconciliation tests.
- [ ] Credential secrecy, signature, timeout and retry tests.

## Definition of done
- [ ] Implementation included and reviewed.
- [ ] Supported CI matrix passes.
- [ ] Security and failure-recovery review completed.
- [ ] Documentation updated; no unresolved critical/high findings.
