# plan(product): build independent hotel and booking management products

> Draft product implementation scope. These product modules are not complete in the current repository.

## Goal
Deliver lodging, reservation and appointment booking products as separate packages.

## Acceptance criteria
- [ ] Hotel properties, rooms, rates, availability, reservations, check-in/out and housekeeping.
- [ ] Booking/appointment calendars, resources, staff availability, deposits and cancellation policies.
- [ ] Channel/provider integration adapters behind optional contracts.
- [ ] Pricing, taxes, refunds and overbooking prevention with transactional locking.
- [ ] Independent package lifecycle, permissions, localization and E2E tests.

## Required tests
- [ ] Availability concurrency and overbooking tests.
- [ ] Reservation change, cancellation, refund and check-in/out tests.
- [ ] Booking resource authorization and tenant isolation tests.

## Product boundary
Each product owns its data, routes, migrations, permissions, UI and lifecycle. Cross-product integration must use versioned contracts; direct product-to-product dependencies are prohibited.

## Definition of done
- [ ] Independently installable product package.
- [ ] Upgrade, rollback and uninstall/data-retention policy.
- [ ] Product E2E tests pass in supported CI matrix.
- [ ] Security review and documentation completed.
