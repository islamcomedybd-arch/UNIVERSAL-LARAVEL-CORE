# plan(commercial): build SaaS vendor control plane and tenant provisioning

> Draft implementation PR scope. These capabilities are not certified complete in the current repository.

## Goal
Build the vendor-operated control plane for SaaS and self-hosted product operations.

## Acceptance criteria
- [ ] Provision, suspend, reactivate and offboard customer tenants and deployments.
- [ ] Manage product editions, feature entitlements, metering and usage limits.
- [ ] Separate vendor control-plane identities/data from customer product data planes.
- [ ] Add customer onboarding, environment health, service status and operator audit.
- [ ] Support SaaS billing state synchronization and self-hosted license entitlement delivery.

## Required tests
- [ ] Tenant provisioning rollback and duplicate request tests.
- [ ] Control-plane/data-plane access boundary tests.
- [ ] Suspension, offboarding, retention and entitlement sync tests.

## Definition of done
- [ ] Implementation and documentation are reviewed.
- [ ] Security and operational tests pass.
- [ ] Customer journey/release evidence attached.
- [ ] No unresolved critical/high findings.
