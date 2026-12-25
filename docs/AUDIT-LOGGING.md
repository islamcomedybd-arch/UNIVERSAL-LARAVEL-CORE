# Core audit event logging

Inject Universal\Core\Audit\AuditLogger and call record(event, subjectType, subjectId, metadata). The logger stores the current tenant, branch, and actor from request-scoped TenantContext plus request ID, IP address, and user agent when a request is available.

Metadata is recursively sanitized. Keys matching password, secret, token, authorization, API/private key, card number, CVV, or CVC patterns are replaced with [REDACTED]. Do not place raw credentials or payment data in audit metadata.

Audit rows are append-only through this API; no update/delete API is exposed. Database administrators can still alter rows, so deployments requiring tamper evidence must add restricted database permissions and external immutable log shipping.

Audit logging is explicit, not automatic. Authentication, permission changes, tenant membership changes, extension lifecycle transitions, and payment state changes must call the logger at their owning service boundaries.
