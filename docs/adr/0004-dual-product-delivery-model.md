# ADR 0004: Dual product delivery model

- Status: Accepted
- Date: 2026-12-25

## Context

The platform is intended to sell multiple independent software products, not to become one combined business application. Customers need both vendor-hosted SaaS subscriptions and self-hosted licensed installations, with clear ownership and isolation of product data.

## Decision

Support both SaaS and self-hosted delivery. Each independent product package must be deployable in either a vendor-operated SaaS environment or customer-controlled infrastructure without copying product business logic.

The vendor control plane manages editions, purchases, invoices, subscriptions, licenses, support, and signed release downloads. SaaS product deployments run as a separate data plane and store customer business data in vendor-operated infrastructure with enforced tenant isolation. Self-hosted product deployments store business data in customer-controlled infrastructure; the vendor control plane must not receive that data as a condition of normal product operation.

The root Laravel application remains a development and integration harness, not the vendor portal or a bundled product. Deployment mode is explicit configuration, not inferred from a request header. License activation frequency, offline grace, revocation latency, data residency, and required connectivity remain release-policy decisions.

## Consequences

- Product packages need independent versioning, compatibility metadata, signed releases, and secure distribution.
- SaaS requires tested tenant isolation, operational monitoring, backup/restore, data export, and service-level commitments.
- Self-hosted installs require customer-controlled deployment, upgrade, rollback, backup/restore, export, and license verification workflows.
- Licensing and the customer portal belong to the vendor control plane and must not couple Core to a product.
- Legal documents must distinguish SaaS processing from self-hosted data handling and define license scope, privacy, support, cancellation, and refunds.
- Any difference between SaaS and self-hosted entitlements must be explicit, auditable, and tested.
