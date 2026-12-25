<?php

declare(strict_types=1);

namespace Universal\Core\Integrations;

use Illuminate\Contracts\Container\Container;
use RuntimeException;
use Universal\Core\Contracts\Notifications\NotificationChannel;

final class NotificationChannelRegistry
{
    private array $resolved = [];

    public function __construct(private readonly Container $container) {}

    public function get(string $key): NotificationChannel
    {
        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }

        $class = config("universal-core.integrations.notifications.{$key}");
        if (! is_string($class) || $class === '') {
            throw new RuntimeException("Notification channel [{$key}] is not configured.");
        }

        $channel = $this->container->make($class);
        if (! $channel instanceof NotificationChannel || $channel->key() !== $key) {
            throw new RuntimeException("Configured notification channel [{$key}] does not satisfy its contract.");
        }

        return $this->resolved[$key] = $channel;
    }
}
