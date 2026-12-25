# Development Setup

## Requirements

- PHP 8.3 or newer within the Laravel 13 supported range
- Composer 2
- Required PHP extensions: Ctype, cURL, DOM, Fileinfo, Filter, Hash, Mbstring, OpenSSL, PCRE, PDO, Session, Sodium, Tokenizer, XML, and Zip
- SQLite for the default local test configuration, or MySQL for local integration testing

## Install

Grant initial platform-operator access from the deployment console after inviting the account and completing email verification:

```sh
php artisan core:operator grant admin@example.com
```

Only verified platform operators can open `/admin/extensions` and upload signed extension ZIPs. Revoke an operator with `php artisan core:operator revoke admin@example.com`; the final operator cannot be revoked. Extension upload only verifies, stages, and discovers a package. Package PHP and migrations are not executed.

```bash
composer install
cp .env.example .env
php artisan key:generate
```

`UNIVERSAL_CORE_DEPLOYMENT_MODE` accepts `self-hosted` or `saas` and is validated during application startup. This selects the deployment profile only; hosted billing, SaaS provisioning, and self-hosted release activation are not implemented yet.

For the default local SQLite configuration:

```bash
touch database/database.sqlite
php artisan migrate
```

Run the application:

```bash
php artisan serve
```

The PHPUnit test environment uses a fixed non-production application key so HTTP tests can exercise encrypted middleware without requiring a developer secret.

Run the automated test suite:

```bash
composer test
```

The default PHPUnit configuration uses an in-memory SQLite database. Production deployments should use a supported MySQL version and a dedicated database account with only the privileges required by the application.

## Composer package development

The first Core package is located at `packages/core/foundation` and is loaded through a Composer path repository. Laravel package auto-discovery registers its service provider during Composer autoload generation. Core packages must remain independently testable and must not depend on product packages.

## Current limitations

This is an early foundation scaffold. Authentication flows, tenant and branch isolation, extension lifecycle operations, payment adapters, installation UI, backup/restore, and product packages are not implemented yet. Do not deploy this scaffold as a production business application.
