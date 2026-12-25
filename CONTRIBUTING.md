# Contributing

## Before changing code

Read [Architecture](docs/ARCHITECTURE.md), [Engineering Standards](docs/ENGINEERING-STANDARDS.md), and [Extension Contract](docs/EXTENSION-CONTRACT.md). Identify whether the change belongs to Core, a product, or an addon before implementation.

## Pull requests

- Keep changes focused and explain the architectural boundary affected.
- Include tests and documentation for behavior changes.
- Include migration and rollback notes for schema changes.
- State supported Core/product versions for extension changes.
- Never introduce a dependency from Core to a product or between independent products.
- Do not mark work complete when tests are skipped or failing.
- Do not commit credentials, production data, generated secrets, or vendor dependencies.

## Commit guidance

Use clear, imperative commit messages with a concise scope, for example:

- `docs(core): define tenant isolation contract`
- `feat(identity): add tenant membership policies`
- `test(extensions): cover failed activation rollback`

## Review standard

Reviewers must check correctness, security, tenant/branch isolation, dependency direction, data ownership, failure handling, and upgrade safety—not only whether the happy path works.
