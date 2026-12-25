# plan(product): build subscription management and social publishing products

> Draft product implementation scope. These product modules are not complete in the current repository.

## Goal
Deliver recurring subscription management and social publishing as independent product packages.

## Acceptance criteria
- [ ] Subscription plans, trials, renewals, proration, pause, cancellation and dunning workflows.
- [ ] Entitlement synchronization with Core licensing and payment contracts.
- [ ] Social content calendar, drafts, approvals, publishing queues and channel adapters.
- [ ] OAuth credential vault, token rotation, per-channel permissions and delivery analytics.
- [ ] Rate-limit-aware retries, idempotency and audit history.

## Required tests
- [ ] Subscription state transition, retry and duplicate billing tests.
- [ ] OAuth secret protection and token revocation tests.
- [ ] Scheduled publishing, provider outage and duplicate delivery tests.

## Product boundary
Each product owns its data, routes, migrations, permissions, UI and lifecycle. Cross-product integration must use versioned contracts; direct product-to-product dependencies are prohibited.

## Definition of done
- [ ] Independently installable product package.
- [ ] Upgrade, rollback and uninstall/data-retention policy.
- [ ] Product E2E tests pass in supported CI matrix.
- [ ] Security review and documentation completed.
