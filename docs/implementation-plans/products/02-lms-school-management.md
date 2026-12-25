# plan(product): build independent LMS and school management products

> Draft product implementation scope. This product is not present as a complete package in the current repository.

## Goal
Build education products as independently installable packages, not Core features.

## Acceptance criteria
- [ ] LMS course, lesson, batch, enrollment, subscription and learner progress domain.
- [ ] Quizzes, MCQ/model tests, grading, certificates and content access control.
- [ ] Teacher/instructor, guardian, student and admin roles with scoped permissions.
- [ ] School academic levels, classes, subjects, attendance, exams, fees and guardians.
- [ ] Live class integrations and recording access through shared contracts.
- [ ] Each product has own migrations, navigation, permissions, settings and E2E suite.

## Required tests
- [ ] Course purchase-to-completion and certificate tests.
- [ ] School academic year, attendance, exam and fee workflows.
- [ ] Tenant/branch learner data isolation and independent install tests.

## Product boundary
Own domain models, routes, migrations, permissions, UI, settings and tests. Depend on Core contracts only; do not depend on another product package.

## Definition of done
- [ ] Independently installable package and manifest.
- [ ] Upgrade/uninstall/data-retention policy.
- [ ] Supported CI and product E2E tests pass.
- [ ] Security review and operator documentation completed.
