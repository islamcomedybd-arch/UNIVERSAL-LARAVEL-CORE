# plan(product): build independent HRM and payroll product

> Draft product implementation scope. This product is not present as a complete package in the current repository.

## Goal
Deliver HR, workforce and payroll as an independently installable product.

## Acceptance criteria
- [ ] Employee profiles, departments, positions, contracts and document records.
- [ ] Leave, attendance, shift, timesheet and approval workflows.
- [ ] Payroll rules, payslips, deductions, benefits and period closing.
- [ ] Role-based manager/HR/employee access and sensitive salary protection.
- [ ] Jurisdiction-specific payroll rules remain configurable and documented.

## Required tests
- [ ] Leave and attendance approval tests.
- [ ] Payroll calculation and period-lock tests.
- [ ] Salary data authorization and export audit tests.

## Product boundary
Own domain models, routes, migrations, permissions, UI, settings and tests. Depend on Core contracts only; do not depend on another product package.

## Definition of done
- [ ] Independently installable package and manifest.
- [ ] Upgrade/uninstall/data-retention policy.
- [ ] Supported CI and product E2E tests pass.
- [ ] Security review and operator documentation completed.
