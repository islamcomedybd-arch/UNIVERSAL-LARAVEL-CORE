# Backup and restore orchestration

Core defines a provider-neutral BackupDriver contract and an explicit BackupManager.

Backup drivers must create artifacts, verify SHA-256 integrity, and restore only verified artifacts. The registry resolves only trusted driver classes configured under universal-core.integrations.backups. Never accept a driver class from a request or extension manifest.

Tenant-scoped backups require the current TenantContext to match the requested tenant. Restore requires a verified backup, a matching authenticated operator ID, maintenance mode, a reason, and the exact confirmation phrase RESTORE:<backup-id>. Restore attempts and outcomes are recorded in Core operation history.

No database/filesystem backup driver is bundled yet. A production driver must implement consistent database snapshots, media inclusion policy, encrypted off-site storage, archive path traversal protection, checksum verification, retention, and a tested rollback strategy. Restore must be rehearsed against a disposable staging database before production use. The orchestration layer does not itself guarantee atomic restoration.
