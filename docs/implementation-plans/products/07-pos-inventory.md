# plan(product): build independent POS and inventory management product

> Draft product implementation scope. These product modules are not complete in the current repository.

## Goal
Deliver inventory and point-of-sale capabilities as an independently installable product.

## Acceptance criteria
- [ ] Product stock, warehouses, transfers, adjustments, lots/serials and reorder levels.
- [ ] POS register, cashier shifts, carts, discounts, receipts, returns and refunds.
- [ ] Offline-tolerant transaction queue and conflict-safe synchronization design.
- [ ] Cash drawer, payment tender and reconciliation adapters.
- [ ] Inventory ledger, stock reservation and multi-branch access controls.

## Required tests
- [ ] Concurrent stock reservation and negative-stock policy tests.
- [ ] Cashier shift close and payment reconciliation tests.
- [ ] Offline replay/idempotency and branch isolation tests.

## Product boundary
Each product owns its data, routes, migrations, permissions, UI and lifecycle. Cross-product integration must use versioned contracts; direct product-to-product dependencies are prohibited.

## Definition of done
- [ ] Independently installable product package.
- [ ] Upgrade, rollback and uninstall/data-retention policy.
- [ ] Product E2E tests pass in supported CI matrix.
- [ ] Security review and documentation completed.
