# Signed webhook verification

WebhookSignatureVerifier validates a fixed HMAC-SHA256 scheme over the exact raw request body using the message format timestamp.nonce.rawBody. It requires a 32-byte minimum shared secret, a bounded timestamp skew, a high-entropy nonce, and a constant-time signature comparison. A valid nonce is stored with an atomic cache add so it cannot be replayed during the allowed window.

Each provider adapter must retrieve its own secret from a secure secret store and pass the untouched raw body and signature headers to the verifier. Never parse and re-encode JSON before signature verification. The cache backend must support atomic add and be shared across all application nodes; a process-local cache is not sufficient in a multi-node deployment.

This is a reusable primitive, not a complete webhook endpoint. The caller must also enforce provider event idempotency, expected account identity, amount/currency/reference matching, authorization, and safe response behavior.
