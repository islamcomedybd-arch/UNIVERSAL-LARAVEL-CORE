# Independent products and SaaS packaging

> Draft planning PR only. This defines implementation scope; it does not claim the feature code is complete.

## Goal
Deliver independently installable products on Universal Core with no hidden product-to-product coupling.

## Acceptance criteria
- [ ] Define packaging and capability boundaries for LMS, E-commerce, ERP, CRM, HRM and POS.
- [ ] Each product separately installable with own migrations, permissions, navigation, settings and tests.
- [ ] No direct product-to-product dependencies; shared behavior via versioned Core contracts or optional integrations.
- [ ] Product editions and entitlement-driven feature availability.
- [ ] Product setup wizard, demo data, upgrade path and uninstall/data-retention policy.
- [ ] Build LMS as first reference product, then validate contracts with Commerce and POS.
- [ ] SaaS provisioning, onboarding, plan assignment, metering and subscription lifecycle.

## Required tests
- [ ] Install/upgrade/uninstall each product independently.
- [ ] Run multiple products together and verify no route/state collisions.
- [ ] Contract compatibility across product packages.
- [ ] SaaS provisioning, plan limits and cancellation tests.

## Definition of done
- [ ] Implementation committed and reviewed.
- [ ] CI passes on supported matrix.
- [ ] Security review completed.
- [ ] Documentation and operational evidence attached.
- [ ] No unresolved critical/high findings.
