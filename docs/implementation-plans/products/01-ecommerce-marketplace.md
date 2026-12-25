# plan(product): build independent ecommerce and multivendor product

> Draft product implementation scope. This product is not present as a complete package in the current repository.

## Goal
Deliver a standalone commerce product using only versioned Core contracts.

## Acceptance criteria
- [ ] Catalog, categories, variants, inventory reservations and pricing rules.
- [ ] Cart, checkout, order lifecycle, shipment, cancellation, returns and refunds.
- [ ] Vendor onboarding, commissions, payouts and marketplace permissions.
- [ ] Tax, shipping and payment adapters without provider-specific Core coupling.
- [ ] Tenant isolation, audit, product licensing, install/upgrade/uninstall and documentation.

## Required tests
- [ ] End-to-end guest/customer checkout and refund tests.
- [ ] Multi-vendor isolation, commission and payout reconciliation tests.
- [ ] Install/upgrade/uninstall and payment sandbox tests.

## Product boundary
Own domain models, routes, migrations, permissions, UI, settings and tests. Depend on Core contracts only; do not depend on another product package.

## Definition of done
- [ ] Independently installable package and manifest.
- [ ] Upgrade/uninstall/data-retention policy.
- [ ] Supported CI and product E2E tests pass.
- [ ] Security review and operator documentation completed.
