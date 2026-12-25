# Product and Addon Contract

## 1. Extension manifest

Every product and addon must ship a validated manifest. The initial manifest schema will be versioned before runtime implementation. At minimum it must declare:

- Unique package identifier (reverse-domain or vendor-prefixed)
- Display name, description, vendor, and package type (product or addon)
- Package version and manifest schema version
- Supported Core version range
- Required and optional dependencies with version constraints
- Owned migrations and migration namespace
- Routes and middleware requirements
- Permissions and navigation contributions
- Settings schema and defaults
- Event subscriptions and published event contracts
- Lifecycle capabilities and data-retention behavior

Unknown or incompatible manifest fields must fail safely; they must not be silently interpreted.

## 2. Lifecycle states

The lifecycle is explicit:

`discovered -> validated -> installed -> enabled -> disabled -> upgrade-pending`

Uninstallation is a separate destructive operation, not a synonym for disabling.

- **Discover:** read metadata only; do not execute package code.
- **Validate:** verify schema, identity, compatibility, dependencies, and trust policy.
- **Install:** register package and run controlled migrations.
- **Enable:** register routes, providers, listeners, jobs, permissions, and UI contributions.
- **Disable:** stop runtime contributions while preserving package data.
- **Upgrade:** validate compatibility, back up affected data, migrate, and verify health.
- **Uninstall:** require authorization, retention choice, and recovery point before removing package-owned resources.

Every transition must be authorized, audited, serialized against concurrent lifecycle operations, and recoverable on failure.

## 3. Dependency policy

Dependencies must be declared and version-constrained. The manager must detect missing dependencies, incompatible versions, cycles, and dependents before changing state. Disabling a package with active dependents must be rejected or require an explicit, reviewed cascade plan. Core is the only mandatory platform dependency.

Products may depend on Core and shared contracts. Products must not depend on other products. Addons may depend only on Core, their declared host product, and declared shared packages.

## 4. Data ownership and removal

A package may write only to its owned tables and declared integration contracts. Disabling never drops data. Uninstall defaults to retaining data unless the operator explicitly selects a documented purge and has a verified backup. Purge operations must be tenant-aware and audited.

## 5. Runtime isolation

Package code is trusted application code, not a security sandbox. The architecture must not claim that PHP packages are safely sandboxed from one another. Isolation is enforced through dependency boundaries, authorization, database ownership, route registration, lifecycle controls, code review, and deployment trust.

## 6. Product packaging

A product must be installable without unrelated products. Its release artifact includes its manifest, code, migrations, assets, translations, tests, and compatibility metadata. Product licensing must not be implemented by hiding authorization checks in the UI; licensing decisions are enforced server-side and have documented offline behavior.
