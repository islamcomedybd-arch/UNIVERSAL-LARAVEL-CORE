<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Services;

use Illuminate\Contracts\Container\Container;
use RuntimeException;
use Universal\AiMessaging\Contracts\ChannelAdapter;
use Universal\AiMessaging\Contracts\ChannelAdapterRegistry;

final class ConfiguredChannelAdapterRegistry implements ChannelAdapterRegistry
{
    public function __construct(private readonly Container $container) {}

    public function get(string $provider): ChannelAdapter
    {
        $class = config("ai-messaging.channel_adapters.{$provider}");

        if (! is_string($class) || $class === '') {
            throw new RuntimeException("Messaging provider [{$provider}] is not configured.");
        }

        $adapter = $this->container->make($class);

        if (! $adapter instanceof ChannelAdapter || $adapter->key() !== $provider) {
            throw new RuntimeException("Messaging provider [{$provider}] does not implement the channel contract.");
        }

        return $adapter;
    }
}