# plan(product): build independent CRM and ERP products

> Draft product implementation scope. These product modules are not complete in the current repository.

## Goal
Deliver CRM and ERP as separately installable business products.

## Acceptance criteria
- [ ] CRM leads, contacts, accounts, pipelines, activities, campaigns and sales forecasting.
- [ ] ERP finance, procurement, sales, accounting, approvals and reporting domains.
- [ ] Shared party/customer/supplier concepts through explicit contracts, not shared product tables.
- [ ] Role-based data access, audit, imports/exports and configurable workflows.
- [ ] Independent product packages, migrations, settings, upgrade and E2E suites.

## Required tests
- [ ] CRM lead-to-customer lifecycle and access tests.
- [ ] ERP purchase-to-pay and order-to-cash accounting reconciliation tests.
- [ ] Independent install and multi-product compatibility tests.

## Product boundary
Each product owns its data, routes, migrations, permissions, UI and lifecycle. Cross-product integration must use versioned contracts; direct product-to-product dependencies are prohibited.

## Definition of done
- [ ] Independently installable product package.
- [ ] Upgrade, rollback and uninstall/data-retention policy.
- [ ] Product E2E tests pass in supported CI matrix.
- [ ] Security review and documentation completed.
