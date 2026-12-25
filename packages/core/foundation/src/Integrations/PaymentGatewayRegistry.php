<?php

declare(strict_types=1);

namespace Universal\Core\Integrations;

use Illuminate\Contracts\Container\Container;
use RuntimeException;
use Universal\Core\Contracts\Payments\PaymentGateway;

final class PaymentGatewayRegistry
{
    private array $resolved = [];

    public function __construct(private readonly Container $container) {}

    public function get(string $key): PaymentGateway
    {
        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }

        $class = config("universal-core.integrations.payments.{$key}");
        if (! is_string($class) || $class === '') {
            throw new RuntimeException("Payment gateway [{$key}] is not configured.");
        }

        $gateway = $this->container->make($class);
        if (! $gateway instanceof PaymentGateway || $gateway->key() !== $key) {
            throw new RuntimeException("Configured payment gateway [{$key}] does not satisfy its contract.");
        }

        return $this->resolved[$key] = $gateway;
    }
}
