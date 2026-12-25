<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use PHPUnit\Framework\TestCase;
use Universal\Core\Security\WebhookSignatureVerifier;

final class WebhookSignatureVerifierTest extends TestCase
{
    public function test_it_accepts_a_valid_signature_only_once(): void
    {
        $verifier = new WebhookSignatureVerifier(new Repository(new ArrayStore()), 300);
        $body = '{"event":"payment.completed"}';
        $timestamp = '2000';
        $nonce = 'nonce_0123456789abcdef';
        $secret = str_repeat('s', 32);
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$nonce.'.'.$body, $secret);

        self::assertTrue($verifier->verify('gateway-a', $body, $timestamp, $nonce, $signature, $secret, 2000));
        self::assertFalse($verifier->verify('gateway-a', $body, $timestamp, $nonce, $signature, $secret, 2000));
    }

    public function test_it_rejects_invalid_signatures_and_stale_timestamps(): void
    {
        $verifier = new WebhookSignatureVerifier(new Repository(new ArrayStore()), 300);
        $body = '{"event":"payment.completed"}';
        $secret = str_repeat('s', 32);

        self::assertFalse($verifier->verify('gateway-a', $body, '2000', 'nonce_0123456789abcdef', 'sha256='.str_repeat('0', 64), $secret, 2000));
        self::assertFalse($verifier->verify('gateway-a', $body, '1000', 'nonce_0123456789abcdef', 'sha256='.str_repeat('0', 64), $secret, 2000));
    }
}
