<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Universal\Core\Extensions\ExtensionArtifactVerifier;
use Universal\Core\Extensions\VerifiedExtensionArtifact;

final class ExtensionArtifactVerifierTest extends TestCase
{
    private string $artifactPath;

    protected function setUp(): void
    {
        $artifactPath = tempnam(sys_get_temp_dir(), 'core-extension-');
        self::assertNotFalse($artifactPath);
        $this->artifactPath = $artifactPath;
        file_put_contents($this->artifactPath, 'signed extension package bytes');
    }

    protected function tearDown(): void
    {
        if (isset($this->artifactPath) && is_file($this->artifactPath)) {
            unlink($this->artifactPath);
        }
    }

    public function test_it_verifies_a_signed_artifact_digest_with_a_trusted_key(): void
    {
        [$verifier, $envelope] = $this->signedArtifact();

        $verified = $verifier->verify($this->artifactPath, $envelope);

        self::assertInstanceOf(VerifiedExtensionArtifact::class, $verified);
        self::assertSame(hash_file('sha256', $this->artifactPath), $verified->sha256);
        self::assertSame('release-2026', $verified->signingKeyId);
        self::assertSame(filesize($this->artifactPath), $verified->size);
    }

    public function test_it_rejects_modified_artifact_bytes(): void
    {
        [$verifier, $envelope] = $this->signedArtifact();
        file_put_contents($this->artifactPath, 'modified package bytes');

        $this->expectException(RuntimeException::class);
        $verifier->verify($this->artifactPath, $envelope);
    }

    public function test_it_rejects_unknown_signing_keys_and_invalid_signatures(): void
    {
        [$verifier, $envelope] = $this->signedArtifact();
        $unknownKey = json_decode($envelope, true, 512, JSON_THROW_ON_ERROR);
        $unknownKey['key_id'] = 'untrusted-key';

        try {
            $verifier->verify($this->artifactPath, json_encode($unknownKey, JSON_THROW_ON_ERROR));
            self::fail('Unknown signing keys must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertSame('The extension signature uses an untrusted signing key.', $exception->getMessage());
        }

        $badSignature = json_decode($envelope, true, 512, JSON_THROW_ON_ERROR);
        $badSignature['signature'] = rtrim(strtr(base64_encode(random_bytes(SODIUM_CRYPTO_SIGN_BYTES)), '+/', '-_'), '=');

        $this->expectException(RuntimeException::class);
        $verifier->verify($this->artifactPath, json_encode($badSignature, JSON_THROW_ON_ERROR));
    }

    public function test_it_rejects_artifacts_over_the_configured_limit(): void
    {
        $verifier = new ExtensionArtifactVerifier([], maximumArtifactBytes: 4);

        $this->expectException(RuntimeException::class);
        $verifier->verify($this->artifactPath, '{}');
    }

    public function test_it_rejects_unknown_signing_keys_without_falling_back_to_unsigned_artifacts(): void
    {
        $digest = hash_file('sha256', $this->artifactPath);
        $envelope = json_encode([
            'key_id' => 'unknown-key',
            'sha256' => $digest,
            'signature' => 'not-a-valid-signature',
        ], JSON_THROW_ON_ERROR);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The extension signature uses an untrusted signing key.');
        (new ExtensionArtifactVerifier([]))->verify($this->artifactPath, $envelope);
    }

    public function test_it_reports_missing_sodium_support_explicitly(): void
    {
        if (extension_loaded('sodium')) {
            self::markTestSkipped('This runtime provides sodium.');
        }

        $digest = hash_file('sha256', $this->artifactPath);
        $envelope = json_encode([
            'key_id' => 'release-2026',
            'sha256' => $digest,
            'signature' => 'AAAA',
        ], JSON_THROW_ON_ERROR);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The PHP sodium extension is required for signed extension artifacts.');
        (new ExtensionArtifactVerifier(['release-2026' => base64_encode(str_repeat('a', 32))]))
            ->verify($this->artifactPath, $envelope);
    }

    /**
     * @return array{ExtensionArtifactVerifier, string}
     */
    private function signedArtifact(int $maximumBytes = 1024): array
    {
        if (! extension_loaded('sodium')) {
            self::markTestSkipped('The sodium extension is required for signed artifact tests.');
        }

        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = sodium_crypto_sign_publickey($keyPair);
        $secretKey = sodium_crypto_sign_secretkey($keyPair);
        $digest = hash_file('sha256', $this->artifactPath);
        $keyId = 'release-2026';
        $signature = sodium_crypto_sign_detached($keyId."\n".$digest, $secretKey);
        $envelope = json_encode([
            'key_id' => $keyId,
            'sha256' => $digest,
            'signature' => rtrim(strtr(base64_encode($signature), '+/', '-_'), '='),
        ], JSON_THROW_ON_ERROR);

        return [
            new ExtensionArtifactVerifier([$keyId => base64_encode($publicKey)], $maximumBytes),
            $envelope,
        ];
    }
}
