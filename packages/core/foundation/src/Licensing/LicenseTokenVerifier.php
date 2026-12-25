<?php

declare(strict_types=1);

namespace Universal\Core\Licensing;

use JsonException;
use RuntimeException;

final class LicenseTokenVerifier
{
    public function __construct(private readonly string $publicKeyBase64) {}

    public function verify(string $token, string $expectedProductId, string $currentDomain, ?int $now = null): LicenseGrant
    {
        if (! extension_loaded('sodium')) {
            throw new RuntimeException('The PHP sodium extension is required for license verification.');
        }
        if (strlen($token) > 8192 || substr_count($token, '.') !== 1) {
            throw new RuntimeException('License token format is invalid.');
        }

        [$encodedPayload, $encodedSignature] = explode('.', $token, 2);
        $payload = $this->decodeBase64Url($encodedPayload);
        $signature = $this->decodeBase64Url($encodedSignature);
        $publicKey = base64_decode($this->publicKeyBase64, true);

        if ($payload === false || $signature === false || $publicKey === false
            || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new RuntimeException('License token or configured public key is malformed.');
        }

        if (! sodium_crypto_sign_verify_detached($signature, $payload, $publicKey)) {
            throw new RuntimeException('License signature verification failed.');
        }

        try {
            $data = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Signed license payload is not valid JSON.', previous: $exception);
        }

        if (! is_array($data) || array_is_list($data)) {
            throw new RuntimeException('Signed license payload must be a JSON object.');
        }

        foreach (['license_id', 'product_id'] as $field) {
            if (! isset($data[$field]) || ! is_string($data[$field]) || $data[$field] === '') {
                throw new RuntimeException("License field [{$field}] is invalid.");
            }
        }
        foreach (['issued_at', 'expires_at'] as $field) {
            if (! isset($data[$field]) || ! is_int($data[$field])) {
                throw new RuntimeException("License field [{$field}] is invalid.");
            }
        }

        $features = $data['features'] ?? [];
        if (! is_array($features) || ! array_is_list($features)) {
            throw new RuntimeException('License features must be a list.');
        }
        foreach ($features as $feature) {
            if (! is_string($feature) || ! preg_match('/^[a-z0-9._-]+$/', $feature)) {
                throw new RuntimeException('License contains an invalid feature identifier.');
            }
        }

        $now ??= time();
        if ($data['product_id'] !== $expectedProductId) {
            throw new RuntimeException('License is issued for a different product.');
        }
        if ($data['issued_at'] > $now + 300 || $data['expires_at'] <= $now
            || (isset($data['not_before']) && (! is_int($data['not_before']) || $data['not_before'] > $now))) {
            throw new RuntimeException('License is not currently valid.');
        }

        $licensedDomain = $data['domain'] ?? null;
        if ($licensedDomain !== null && (! is_string($licensedDomain)
            || $this->normalizeDomain($licensedDomain) !== $this->normalizeDomain($currentDomain))) {
            throw new RuntimeException('License is not valid for this domain.');
        }

        return new LicenseGrant(
            $data['license_id'],
            $data['product_id'],
            $data['issued_at'],
            $data['expires_at'],
            array_values(array_unique($features)),
            $licensedDomain,
        );
    }

    private function decodeBase64Url(string $value): string|false
    {
        if ($value === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $value)) {
            return false;
        }

        $padding = (4 - strlen($value) % 4) % 4;

        return base64_decode(strtr($value, '-_', '+/').str_repeat('=', $padding), true);
    }

    private function normalizeDomain(string $domain): string
    {
        return strtolower(rtrim(trim($domain), '.'));
    }
}
