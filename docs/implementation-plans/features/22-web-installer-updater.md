# plan(platform): build web installer and safe Core/product updater

> Draft implementation PR scope only. Feature completion requires implementation, tests and operational evidence.

## Goal
Enable guided deployment and safe updates on supported hosting, including shared hosting.

## Acceptance criteria
- [ ] Guided setup for app URL, database, storage, mail and first platform operator.
- [ ] Preflight PHP/extensions, database, permissions, storage and resource limits.
- [ ] One-time install lock and protection against public reinstallation.
- [ ] Signed update manifests, compatibility preflight, update lock and resumable package handling.
- [ ] Core/product/extension upgrade ordering, health checks and rollback/recovery procedure.
- [ ] Document cPanel/File Manager install and no-SSH recovery.

## Required tests
- [ ] Clean install matrix and installer lock tests.
- [ ] Interrupted/concurrent update and compatibility rejection tests.
- [ ] Upgrade rollback and shared-hosting rehearsal.

## Definition of done
- [ ] Implementation code included.
- [ ] Supported CI matrix passes.
- [ ] Security/failure recovery reviewed.
- [ ] Documentation and operational evidence attached.
