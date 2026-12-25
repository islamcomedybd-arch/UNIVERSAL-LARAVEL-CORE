<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Universal\Core\DTO\Payments\PaymentIntent;

final class PaymentIntentTest extends TestCase
{
    public function test_it_accepts_integer_minor_units_and_https_return_urls(): void
    {
        $intent = new PaymentIntent('order-1001', 1250, 'BDT', 'https://merchant.example/return');
        self::assertSame(1250, $intent->amountMinor);
        self::assertSame('BDT', $intent->currency);
    }

    public function test_it_rejects_zero_amounts(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PaymentIntent('order-1001', 0, 'BDT', 'https://merchant.example/return');
    }

    public function test_it_rejects_non_https_return_urls(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PaymentIntent('order-1001', 100, 'BDT', 'http://merchant.example/return');
    }
}
