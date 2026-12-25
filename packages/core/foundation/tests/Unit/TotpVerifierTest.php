<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Universal\Core\Security\TotpVerifier;

final class TotpVerifierTest extends TestCase
{
    private TotpVerifier $verifier;

    protected function setUp(): void
    {
        $this->verifier = new TotpVerifier();
    }

    public function test_it_verifies_the_rfc_6238_sha1_test_vector_as_six_digits(): void
    {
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
    }

    public function test_it_rejects_invalid_or_undersized_secrets(): void
    {
        try {
            $this->verifier->verify('not-valid!', '287082', 59, 0);
            self::fail('Invalid Base32 must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
        $this->expectException(InvalidArgumentException::class);
        $this->verifier->verify('GEZDGNBVGY3TQOJQ', '287082', 59, 0);
    }

    public function test_it_caps_the_accepted_time_window(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->verifier->verify('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', '287082', 59, 3);
    }
}
