# plan(security): add automatic security events and tamper-evident audit shipping

> Draft implementation PR scope. Current repository documentation marks these capabilities incomplete; this PR does not claim they are implemented.

## Goal
Extend current audit logger into complete security event coverage and external evidence shipping.

## Acceptance criteria
- [ ] Define canonical security event taxonomy for auth, authorization, tenancy, extensions, payments, backups and settings.
- [ ] Automatically record security-sensitive success and failure events with sanitized metadata.
- [ ] Add append-only integrity chaining or signed checkpoints with verification tooling.
- [ ] Ship audit events to configured external sink with retry, backpressure and delivery status.
- [ ] Protect sensitive values and tenant data from logs; define retention and access policy.

## Required tests
- [ ] Event coverage tests for high-risk actions.
- [ ] Tamper detection and checkpoint verification tests.
- [ ] External sink outage/retry and sensitive-data redaction tests.

## Definition of done
- [ ] Implementation included and reviewed.
- [ ] Supported CI matrix passes.
- [ ] Security and operational acceptance evidence attached.
- [ ] Documentation updated; no critical/high issue remains.
