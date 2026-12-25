# plan(licensing): implement online license server and entitlement billing

> Draft implementation PR scope. Current repository documentation marks these capabilities incomplete; this PR does not claim they are implemented.

## Goal
Complete online licensing, commercial entitlement and subscription workflows on top of offline token verification.

## Acceptance criteria
- [ ] Online activation, renewal, revocation, grace, device/domain transfer and usage limits.
- [ ] Signed expiring entitlements for edition, features, seats, tenants and products.
- [ ] Subscription plans, upgrades/downgrades, invoices, cancellation and refund lifecycle.
- [ ] Customer portal for keys, activations, invoices, account management and secure downloads.
- [ ] Protect license API with request authentication, replay prevention, throttling and audit.
- [ ] Document offline expiry, clock skew, revocation sync and recovery policy.

## Required tests
- [ ] Activation limit, transfer, expiry and revocation tests.
- [ ] Tampered entitlement and clock manipulation tests.
- [ ] Subscription duplicate event, refund and cancellation tests.

## Definition of done
- [ ] Implementation included and reviewed.
- [ ] Supported CI matrix passes.
- [ ] Security and operational acceptance evidence attached.
- [ ] Documentation updated; no critical/high issue remains.
