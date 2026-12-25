<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Universal\Core\Licensing\LicenseTokenVerifier;

final class LicenseTokenVerifierTest extends TestCase
{
    private function signedToken(array $payload): array
    {
        $keyPair = sodium_crypto_sign_keypair();
        $secret = sodium_crypto_sign_secretkey($keyPair);
        $public = sodium_crypto_sign_publickey($keyPair);
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = sodium_crypto_sign_detached($json, $secret);
        $encode = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');

        return [new LicenseTokenVerifier(base64_encode($public)), $encode($json).'.'.$encode($signature)];
    }

    public function test_it_accepts_a_valid_product_license_and_exposes_features(): void
    {
        [$verifier, $token] = $this->signedToken([
            'license_id' => 'lic-100',
            'product_id' => 'acme.inventory',
            'issued_at' => 1000,
            'expires_at' => 5000,
            'domain' => 'example.com',
            'features' => ['reports.export', 'multi-warehouse'],
        ]);

        $grant = $verifier->verify($token, 'acme.inventory', 'EXAMPLE.COM', 2000);
        self::assertTrue($grant->hasFeature('reports.export'));
        self::assertFalse($grant->hasFeature('advanced.analytics'));
    }

    public function test_it_rejects_a_tampered_signature(): void
    {
        [$verifier, $token] = $this->signedToken([
            'license_id' => 'lic-100', 'product_id' => 'acme.inventory',
            'issued_at' => 1000, 'expires_at' => 5000, 'features' => [],
        ]);
        $parts = explode('.', $token);
        $parts[0] = rtrim(strtr(base64_encode('{"license_id":"tampered"}'), '+/', '-_'), '=');

        $this->expectException(RuntimeException::class);
        $verifier->verify(implode('.', $parts), 'acme.inventory', 'example.com', 2000);
    }

    public function test_it_rejects_an_expired_license(): void
    {
        [$verifier, $token] = $this->signedToken([
            'license_id' => 'lic-100', 'product_id' => 'acme.inventory',
            'issued_at' => 1000, 'expires_at' => 1500, 'features' => [],
        ]);

        $this->expectException(RuntimeException::class);
        $verifier->verify($token, 'acme.inventory', 'example.com', 2000);
    }
}
