<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Contracts;

interface ChannelAdapterRegistry
{
    public function get(string $provider): ChannelAdapter;
}