<?php

declare(strict_types=1);

namespace Universal\Core\Extensions;

use JsonException;
use RuntimeException;

final class ExtensionArtifactVerifier
{
    /**
     * @param  array<string, string>  $publicKeys  Base64-encoded Ed25519 public keys keyed by release key ID.
     */
    public function __construct(
        private readonly array $publicKeys,
        private readonly int $maximumArtifactBytes = 52428800,
    ) {
        if ($maximumArtifactBytes < 1) {
            throw new \InvalidArgumentException('The extension artifact size limit must be positive.');
        }
    }

    public function verify(string $archivePath, string $signatureEnvelope): VerifiedExtensionArtifact
    {
        if (is_link($archivePath) || ! is_file($archivePath) || ! is_readable($archivePath)) {
            throw new RuntimeException('The extension artifact must be a readable regular file.');
        }

        $size = filesize($archivePath);

        if ($size === false || $size < 1 || $size > $this->maximumArtifactBytes) {
            throw new RuntimeException('The extension artifact is empty or exceeds the configured size limit.');
        }

        try {
            $envelope = json_decode($signatureEnvelope, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('The extension signature envelope is invalid JSON.', previous: $exception);
        }

        if (
            ! is_array($envelope)
            || array_is_list($envelope)
            || array_diff(array_keys($envelope), ['key_id', 'sha256', 'signature']) !== []
            || ! is_string($envelope['key_id'] ?? null)
            || ! preg_match('/\A[a-zA-Z0-9._-]{1,80}\z/', $envelope['key_id'])
            || ! is_string($envelope['sha256'] ?? null)
            || ! preg_match('/\A[a-f0-9]{64}\z/', $envelope['sha256'])
            || ! is_string($envelope['signature'] ?? null)
        ) {
            throw new RuntimeException('The extension signature envelope has an invalid shape.');
        }

        $configuredKey = $this->publicKeys[$envelope['key_id']] ?? null;

        if (! is_string($configuredKey)) {
            throw new RuntimeException('The extension signature uses an untrusted signing key.');
        }

        $publicKey = base64_decode($configuredKey, true);
        $signature = $this->decodeBase64Url($envelope['signature']);
        $artifactHash = hash_file('sha256', $archivePath);

        if (! extension_loaded('sodium')) {
            throw new RuntimeException('The PHP sodium extension is required for signed extension artifacts.');
        }

        if (
            $publicKey === false
            || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || $signature === false
            || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || ! is_string($artifactHash)
            || ! hash_equals($artifactHash, $envelope['sha256'])
        ) {
            throw new RuntimeException('The extension artifact digest or signing material is invalid.');
        }

        $signedMessage = $envelope['key_id']."\n".$artifactHash;

        if (! sodium_crypto_sign_verify_detached($signature, $signedMessage, $publicKey)) {
            throw new RuntimeException('The extension artifact signature verification failed.');
        }

        return new VerifiedExtensionArtifact($artifactHash, $envelope['key_id'], $size);
    }

    private function decodeBase64Url(string $value): string|false
    {
        if ($value === '' || ! preg_match('/\A[A-Za-z0-9_-]+\z/', $value)) {
            return false;
        }

        $padding = (4 - strlen($value) % 4) % 4;

        return base64_decode(strtr($value, '-_', '+/').str_repeat('=', $padding), true);
    }
}
