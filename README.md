# Universal Laravel Core

**Shared foundation. Independent products. Reusable addons.**

Universal Laravel Core is a product platform for building multiple independent business applications on a common Laravel foundation. The Core provides cross-product capabilities; each product owns its business domain and can be installed, licensed, upgraded, and tested independently.

## Technology baseline

- Laravel 13
- PHP 8.3 minimum
- Monorepo-first Composer packages, designed for independent package releases

See [ADR 0001](docs/adr/0001-laravel-and-php-baseline.md) and [ADR 0002](docs/adr/0002-monorepo-package-topology.md) for the decisions and constraints.

## Product vision

Build one secure, extensible foundation for products such as:

- E-commerce and multivendor marketplaces
- Learning management systems (LMS)
- School and education management
- Hospital and clinic management
- HRM and payroll
- CRM and ERP
- Hotel management
- Inventory and point of sale
- Booking and appointment management
- Subscription management
- Social publishing and channel integrations

These are separate products, not one oversized application. A deployment selects the product(s) it needs.

## Architectural boundaries

1. Core owns identity, authorization primitives, tenancy, branch context, extension lifecycle, shared infrastructure, audit, API foundations, installation, updates, and backup contracts.
2. Products own their domain models, workflows, UI, routes, migrations, permissions, tests, and product-specific integrations.
3. Addons extend a declared host contract. They must not reach into another addon’s internal classes or tables.
4. Core must not contain product-specific business rules.
5. Disabling an extension must not break Core or unrelated extensions.
6. Tenant and branch boundaries are enforced server-side, not merely hidden in the UI.
7. Installation, upgrade, rollback, backup, and restore are release-critical workflows.

## Repository status

This repository contains an initial Laravel 13 application scaffold and the first Composer Core package, including early authentication, tenant/RBAC, extension metadata, audit, integration-contract, and licensing foundations. The target business platform supports both vendor-hosted SaaS and self-hosted delivery for independent products. It is not yet a complete customer-facing product or vendor commerce platform; product modules, secure runtime installation, billing, provider adapters, operations, and release certification remain incomplete.

## Documentation

- [Architecture](docs/ARCHITECTURE.md)
- [Engineering standards](docs/ENGINEERING-STANDARDS.md)
- [Extension and product contract](docs/EXTENSION-CONTRACT.md)
- [Roadmap and release gates](docs/ROADMAP.md)
- [ADR 0001: Laravel and PHP baseline](docs/adr/0001-laravel-and-php-baseline.md)
- [ADR 0002: Monorepo package topology](docs/adr/0002-monorepo-package-topology.md)
- [ADR 0004: Dual product delivery model](docs/adr/0004-dual-product-delivery-model.md)
- [Development setup](docs/DEVELOPMENT.md)
- [Contributing](CONTRIBUTING.md)
- [Security policy](SECURITY.md)

## Implementation principles

- Prefer explicit contracts and dependency injection over hidden global state.
- Use capability-based permissions and policies; never trust client-supplied tenant or branch identifiers.
- Keep product packages independently testable.
- Make migrations reversible where possible and document irreversible operations.
- Treat extension code and manifests as untrusted input.
- Do not mark a feature complete until its tests and operational acceptance checks pass.

## Naming

The platform name is **Universal Laravel Core**. Product branding belongs to each independent product. No third-party model studio or AI vendor branding is part of this project identity.
