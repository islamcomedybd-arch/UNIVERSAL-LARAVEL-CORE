# Licensing, subscription and commercial operations

> Draft planning PR only. This file defines the work and acceptance criteria; it does not claim the feature implementation is complete.

## Goal
Build a complete online commercial control plane while preserving secure offline verification.

## Acceptance criteria
- [ ] Online activation, renewal, revocation, grace period and device/domain transfer.
- [ ] Signed expiring entitlements for product editions, features, seats, tenants and usage limits.
- [ ] Authenticated license API with request signing, replay protection, rate limiting and audit trail.
- [ ] Subscription lifecycle, plan changes, invoices, payment status and cancellation.
- [ ] Customer portal for keys, activations, invoices, downloads and support.
- [ ] Short-lived signed product downloads gated by entitlements.
- [ ] Offline validation with explicit expiry, clock-skew and revocation synchronization policy.

## Required tests
- [ ] Activation limits, transfer, renewal, grace and revocation tests.
- [ ] Tampered/expired entitlement and clock manipulation tests.
- [ ] Subscription state transitions and duplicate webhook tests.
- [ ] Download authorization and signed URL expiry tests.

## Definition of done
- [ ] Implementation committed and reviewed.
- [ ] CI passes on supported matrix.
- [ ] Security review and upgrade/rollback review completed.
- [ ] Documentation and operational evidence attached.
- [ ] No unresolved critical/high findings.
