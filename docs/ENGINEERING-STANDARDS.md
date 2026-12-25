# Engineering Standards

## Quality baseline

Every change must be reviewable, tested, secure by default, and documented at the boundary it changes.

## Code and package standards

- Follow Laravel conventions and PSR-12; use strict types where practical.
- Keep controllers thin; put domain behavior in application services/actions and domain objects.
- Use constructor injection and explicit interfaces for cross-module dependencies.
- Avoid service-locator access, hidden global state, and product-specific logic in Core.
- Give every package a stable machine-readable identifier and semantic version.
- Validate all external input; authorize every sensitive operation server-side.
- Do not expose secrets, payment credentials, personal data, or internal exception details in logs or API responses.

## Database and migrations

- Every product/addon owns its migrations and documents table ownership.
- Migrations must be deterministic, safe to retry where feasible, and reversible where feasible.
- Destructive data migrations require a backup plan, explicit operator confirmation, and recovery instructions.
- Use foreign keys and indexes intentionally; tenant-scoped unique constraints must include tenant identity.
- Never assume a client-provided tenant or branch ID is authorized.

## Testing requirements

A module is not complete until relevant tests cover:

1. Happy path and validation failures.
2. Authentication, authorization, ownership, tenant, and branch boundaries.
3. Duplicate requests, retries, and idempotency where applicable.
4. Failure handling, transaction rollback, and partial outages.
5. Install, enable, disable, upgrade, and uninstall behavior for extensions.
6. Backward compatibility with supported Core and product versions.

Use unit tests for isolated domain logic, feature tests for HTTP/database behavior, and integration/contract tests at module boundaries. Add regression tests for every fixed defect.

## Security requirements

- Apply least privilege and deny by default.
- Protect state-changing browser routes against CSRF.
- Rate-limit authentication, sensitive APIs, and webhook endpoints.
- Store secrets outside source control and redact them from logs.
- Validate file type, size, content, and storage visibility for uploads.
- Verify webhook signatures and prevent replay.
- Escape output and use parameterized database access.
- Record security-relevant actions in tamper-resistant or access-controlled audit storage.
- Treat uploaded extension packages as untrusted until verified.

## Pull request acceptance checklist

- [ ] Scope and ownership are clear.
- [ ] No Core-to-Product or Product-to-Product dependency was introduced.
- [ ] Authorization and tenant/branch isolation are tested.
- [ ] Migrations and rollback/recovery behavior are documented.
- [ ] Automated tests and static checks pass.
- [ ] API, events, permissions, and configuration are documented.
- [ ] Failure modes, retries, and observability are addressed.
- [ ] No secrets or unrelated generated files are included.
- [ ] User-facing behavior and upgrade impact are described.

A passing CI run is necessary but not sufficient for release approval.
