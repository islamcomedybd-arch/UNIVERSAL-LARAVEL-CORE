## TOTP verification primitive

`Universal\\Core\\Security\\TotpVerifier` implements RFC 6238 using HMAC-SHA1, six-digit codes, 30-second steps, Base32 secrets of at least 128 bits, constant-time comparison, and a configurable drift window capped at two steps. This is only the cryptographic verifier, not complete MFA. The host app must add encrypted secret storage, confirmed enrollment, recovery codes, login challenge enforcement, rate limiting, replay prevention, and audit events. Never log secrets or submitted codes.
