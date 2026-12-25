# ADR 0001: Laravel and PHP support baseline

- Status: Accepted for the initial implementation
- Date: 2026-12-25

## Context

The platform must be modern, secure, reusable, and deployable on practical shared hosting. The framework choice must have an active security-support window and a clear minimum runtime.

## Decision

- Use Laravel 13 for the first implementation.
- Require PHP `^8.3` (PHP 8.3 or later within the framework's supported range).
- CI must test the lowest supported PHP version (8.3) and current supported PHP branches that are compatible with the dependency set.
- Keep the PHP and Laravel constraints explicit in Composer metadata.
- Do not adopt preview or release-candidate runtimes for production support.
- Re-evaluate the support matrix at each major framework release and before publishing a commercial release.

Laravel's official 13.x release notes list PHP 8.3–8.6 as supported and PHP 8.3 as the minimum. Laravel 13's published security-fix window currently extends to March 17, 2028.

## Rationale

Laravel 13 gives the project a current major framework baseline while retaining PHP 8.3 compatibility for hosting environments that provide PHP 8.3. Newer PHP branches can be included in CI as package compatibility is verified.

## Consequences

- All Core and first-party product packages target Laravel 13 initially.
- Package constraints must not claim compatibility with Laravel 12 until a separate test matrix proves it.
- Shared-hosting installation documentation must list the PHP extensions and runtime requirements.
- PHP 8.3 is the minimum compatibility target, not a recommendation to remain on an old patch release.
- CI will be expanded to cover PHP 8.3, 8.4, 8.5, and 8.6 when all required dependencies support those branches.

## References

- https://laravel.com/php/docs/13.x/releases
- https://www.php.net/supported-versions.php
