# plan(media): implement media library and storage adapters

> Draft implementation PR scope only. Feature completion requires implementation, tests and operational evidence.

## Goal
Create secure provider-neutral media storage and asset management.

## Acceptance criteria
- [ ] Implement media metadata, collections, ownership and tenant/branch association.
- [ ] Add local and S3-compatible storage adapters behind a storage contract.
- [ ] Validate MIME/content, size, image dimensions and archive safety; do not trust extensions.
- [ ] Support private objects, expiring signed URLs, quotas, retention and cleanup.
- [ ] Enforce authorization for upload, view, download, replace and delete.

## Required tests
- [ ] MIME spoofing, polyglot and path traversal tests.
- [ ] Cross-tenant media access and signed URL expiry tests.
- [ ] Storage outage, quota and orphan cleanup tests.

## Definition of done
- [ ] Implementation code included.
- [ ] Supported CI matrix passes.
- [ ] Security/failure recovery reviewed.
- [ ] Documentation and operational evidence attached.
