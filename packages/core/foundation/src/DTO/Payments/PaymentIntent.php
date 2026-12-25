<?php

declare(strict_types=1);

namespace Universal\Core\DTO\Payments;

use InvalidArgumentException;

final readonly class PaymentIntent
{
    public function __construct(
        public string $reference,
        public int $amountMinor,
        public string $currency,
        public string $returnUrl,
        public array $metadata = [],
    ) {
        if ($reference === '' || strlen($reference) > 100) {
            throw new InvalidArgumentException('Payment reference is required and must be at most 100 characters.');
        }
        if ($amountMinor < 1) {
            throw new InvalidArgumentException('Payment amount must be a positive integer in minor currency units.');
        }
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new InvalidArgumentException('Currency must be a three-letter uppercase ISO code.');
        }
        if (! filter_var($returnUrl, FILTER_VALIDATE_URL) || ! in_array(parse_url($returnUrl, PHP_URL_SCHEME), ['https'], true)) {
            throw new InvalidArgumentException('Payment return URL must use HTTPS.');
        }
    }
}
