<?php

declare(strict_types=1);

namespace Universal\\Core\\Security;

use InvalidArgumentException;

/**
 * RFC 6238 TOTP verifier using HMAC-SHA1 and a 30-second time step.
 *
 * This is a cryptographic primitive only. The host application remains
 * responsible for encrypted secret storage, enrollment confirmation,
 * recovery codes, rate limiting, and session-level MFA enforcement.
 */
final class TotpVerifier
{
    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function verify(
        string $secret,
        string $code,
        ?int $timestamp = null,
        int $window = 1,
    ): bool {
        if (! preg_match('/^\\d{6}$/D', $code)) {
            return false;
        }

        if ($window < 0 || $window > 2) {
            throw new InvalidArgumentException('TOTP verification window must be between 0 and 2.');
        }

        $timestamp ??= time();
        if ($timestamp < 0) {
            return false;
        }

        $key = $this->decodeBase32($secret);
        if (strlen($key) < 16) {
            throw new InvalidArgumentException('TOTP secrets must contain at least 128 bits.');
        }

        $counter = intdiv($timestamp, 30);
        for ($offset = -$window; $offset <= $window; $offset++) {
            if ($counter + $offset < 0) {
                continue;
            }

            $expected = $this->codeForCounter($key, $counter + $offset);
            if (hash_equals($expected, $code)) {
                return true;
            }
        }

        return false;
    }

    private function decodeBase32(string $secret): string
    {
        $secret = strtoupper(rtrim($secret, '='));
        if ($secret === '' || ! preg_match('/^[A-Z2-7]+$/D', $secret)) {
            throw new InvalidArgumentException('TOTP secret must be valid Base32.');
        }

        $buffer = 0;
        $bits = 0;
        $decoded = '';

        foreach (str_split($secret) as $character) {
            $value = strpos(self::BASE32, $character);
            if ($value === false) {
                throw new InvalidArgumentException('TOTP secret must be valid Base32.');
            }

            $buffer = ($buffer << 5) | $value;
            $bits += 5;

            if ($bits >= 8) {
                $bits -= 8;
                $decoded .= chr(($buffer >> $bits) & 0xff);
                $buffer &= (1 << $bits) - 1;
            }
        }

        if ($bits > 0 && $buffer !== 0) {
            throw new InvalidArgumentException('TOTP secret has non-zero trailing Base32 bits.');
        }

        return $decoded;
    }

    private function codeForCounter(string $key, int $counter): string
    {
        $message = pack('N2', intdiv($counter, 0x100000000), $counter % 0x100000000);
        $hash = hash_hmac('sha1', $message, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $binary = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);

        return str_pad((string) ($binary % 1_000_000), 6, '0', STR_PAD_LEFT);
    }
}
