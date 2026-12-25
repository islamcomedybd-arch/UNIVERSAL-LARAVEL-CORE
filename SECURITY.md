# Security Policy

## Reporting a vulnerability

Do not publish exploitable vulnerability details in a public issue. Report security concerns privately to the repository maintainers through GitHub's private vulnerability reporting feature, if enabled, or another private channel agreed with the maintainers.

Include the affected version or commit, impact, reproduction steps, and any suggested mitigation. Avoid including real customer data, credentials, or personal information.

## Security expectations

- Authorization is enforced server-side and defaults to deny.
- Tenant and branch context must be derived from authenticated membership and validated for every request and background job.
- Secrets must never be committed or logged.
- Extension packages are untrusted until their identity, compatibility, and trust policy are validated.
- Payment and webhook integrations must verify provider signatures and use idempotency/replay protection.
- File uploads require validation and safe storage defaults.
- Security-sensitive lifecycle operations must be audited.

## Supported versions

The project has not yet published a runnable release or supported-version matrix. Security fixes will be prioritized for supported releases once that policy is established.
