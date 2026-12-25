# TOTP verification primitive

The Core foundation provides `Universal\\Core\\Security\\TotpVerifier`, an RFC 6238 verifier using HMAC-SHA1, six-digit codes, and 30-second time steps. It accepts Base32 secrets containing at least 128 bits and uses constant-time comparison for candidate codes. The default clock-drift window is one time step on either side; callers may select 0–2 steps.

This class is deliberately not a complete MFA feature. A host product must still implement encrypted-at-rest secret storage, secure enrollment and confirmation, recovery codes, login challenge/session enforcement, per-account and per-IP rate limiting, replay prevention, audit events, and account recovery procedures. Do not mark MFA enabled until the user confirms a valid code during enrollment. Never log secrets or submitted codes.

Example:

```php
$valid = app(\\Universal\\Core\\Security\\TotpVerifier::class)
    ->verify($encryptedSecretAfterDecryption, $submittedCode);
```

The verifier throws `InvalidArgumentException` for malformed or undersized secrets and for a configured window outside 0–2. Invalid code formats and timestamps return `false`.
