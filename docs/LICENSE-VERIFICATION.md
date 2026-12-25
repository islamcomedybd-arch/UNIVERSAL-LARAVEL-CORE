# Offline license token verification

Core verifies signed offline license tokens using Ed25519 (libsodium). The application stores only the vendor public key; the private signing key must remain in a separate licensing service and must never be committed to the product repository.

Token format is two base64url segments separated by a dot: the exact UTF-8 JSON payload bytes, then the detached Ed25519 signature over those bytes. The signed payload must contain license_id, product_id, issued_at (Unix seconds), expires_at (Unix seconds), and a string-list of feature identifiers. It may include not_before and an exact domain binding.

The verifier checks signature before trusting payload claims, product binding, time validity, and optional domain binding. Feature checks use LicenseGrant::hasFeature. No grace period, online activation, seat counting, revocation, renewal, or license persistence is implemented in this stage; those require a licensing service and explicit operational policy.
