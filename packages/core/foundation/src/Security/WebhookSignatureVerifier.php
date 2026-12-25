<?php

declare(strict_types=1);

namespace Universal\Core\Security;

use Illuminate\Contracts\Cache\Repository;

final class WebhookSignatureVerifier
{
    public function __construct(
        private readonly Repository $cache,
        private readonly int $timestampToleranceSeconds = 300,
    ) {}

    public function verify(
        string $integrationKey,
        string $rawBody,
        string $timestamp,
        string $nonce,
        string $signature,
        string $secret,
        ?int $now = null,
    ): bool {
        if (! preg_match('/^[a-z0-9._-]{1,80}$/', $integrationKey)
            || ! ctype_digit($timestamp)
            || ! preg_match('/^[A-Za-z0-9_-]{16,128}$/', $nonce)
            || ! preg_match('/^sha256=[a-f0-9]{64}$/', $signature)
            || strlen($secret) < 32
            || $this->timestampToleranceSeconds < 1) {
            return false;
        }

        $now ??= time();
        $sentAt = (int) $timestamp;
        if (abs($now - $sentAt) > $this->timestampToleranceSeconds) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$nonce.'.'.$rawBody, $secret);
        if (! hash_equals($expected, $signature)) {
            return false;
        }

        $replayKey = 'universal-core:webhook:nonce:'.hash('sha256', $integrationKey.':'.$nonce);

        return $this->cache->add($replayKey, true, $this->timestampToleranceSeconds * 2);
    }
}
