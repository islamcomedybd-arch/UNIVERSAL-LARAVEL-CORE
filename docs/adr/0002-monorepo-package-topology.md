# ADR 0002: Monorepo-first package topology

- Status: Accepted for the initial implementation
- Date: 2026-12-25

## Context

The platform needs one place to develop Core and multiple products while preserving independent package ownership, testing, versioning, installation, and commercial distribution.

## Decision

Use a monorepo-first structure with Composer packages under:

- `packages/core/*` for independently versioned Core capabilities
- `packages/products/*` for product packages
- `packages/addons/*` for optional extensions
- `apps/platform` only if a separate management/control-plane application becomes necessary

The root Laravel application is the local integration host and development harness. It must not become the owner of product-specific business logic.

Each package must have its own `composer.json`, namespace, tests, migrations, configuration, and compatibility metadata as appropriate. Composer path repositories are used for local development. Release automation may later split packages into separately published Composer artifacts without changing their namespaces or package contracts.

## Rationale

A monorepo makes cross-package refactoring and integration testing practical during early development. Composer package boundaries prevent the monorepo from becoming a tightly coupled application and make independent distribution possible.

## Constraints

- Core packages cannot require product packages.
- Product packages cannot require other products.
- Addons declare their host product and compatible Core contract.
- Shared code must be promoted into a neutral Core contract/package only when it is genuinely product-agnostic.
- Package dependencies are version-constrained and checked in CI.
- No package may directly query another package's private tables.

## Consequences

- Package-level tests run independently.
- The root app is a harness, not a universal product bundle.
- Package split/release automation is a later phase and must preserve semantic versioning.
