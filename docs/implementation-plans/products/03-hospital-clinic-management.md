# plan(product): build independent hospital and clinic management product

> Draft product implementation scope. This product is not present as a complete package in the current repository.

## Goal
Define a healthcare product package with strong access boundaries and auditable workflows.

## Acceptance criteria
- [ ] Patient registration, appointments, provider schedules and encounter workflows.
- [ ] Clinical notes, diagnosis, prescriptions and document access controls.
- [ ] Billing, payments, insurance-ready interfaces and inventory integration contracts.
- [ ] Role separation for clinicians, reception, billing and platform administration.
- [ ] Sensitive data access audit, retention/export and deployment-specific compliance review.

## Required tests
- [ ] Patient record access and least-privilege tests.
- [ ] Appointment and billing lifecycle tests.
- [ ] Audit trail, export and tenant isolation tests.

## Product boundary
Own domain models, routes, migrations, permissions, UI, settings and tests. Depend on Core contracts only; do not depend on another product package.

## Definition of done
- [ ] Independently installable package and manifest.
- [ ] Upgrade/uninstall/data-retention policy.
- [ ] Supported CI and product E2E tests pass.
- [ ] Security review and operator documentation completed.
