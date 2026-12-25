<?php

declare(strict_types=1);

namespace Universal\\Core\\Tests\\Unit;

use InvalidArgumentException;
use PHPUnit\\Framework\\TestCase;
use Universal\\Core\\Security\\TotpVerifier;

final class TotpVerifierTest extends TestCase
{
    private TotpVerifier $verifier;

    protected function setUp(): void
    {
        $this->verifier = new TotpVerifier();
    }

    public function test_it_verifies_the_rfc_6238_sha1_test_vector_as_six_digits(): void
    {
        // Base32 encoding of the RFC test secret "12345678901234567890".
        self::assertTrue($this->verifier->verify('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', '287082', 59, 0));
    }

    public function test_it_accepts_a_code_inside_the_configured_time_window(): void
    {
        self::assertTrue($this->verifier->verify('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', '287082', 60, 1));
    }

    public function test_it_rejects_wrong_codes_and_non_six_digit_input(): void
    {
        self::assertFalse($this->verifier->verify('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', '000000', 59, 0));
        self::assertFalse($this->verifier->verify('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', '28708', 59, 0));
        self::assertFalse($this->verifier->verify('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', '12x082', 59, 0));
    }

    public function test_it_rejects_invalid_secret_material(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->verifier->verify('not-valid!', '287082', 59, 0);
    }

    public function test_it_requires_at_least_128_bits_of_secret_material(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->verifier->verify('GEZDGNBVGY3TQOJQ', '287082', 59, 0);
    }

    public function test_it_caps_the_accepted_time_window(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->verifier->verify('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', '287082', 59, 3);
    }
}
