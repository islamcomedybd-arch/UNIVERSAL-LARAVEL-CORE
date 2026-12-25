<?php

declare(strict_types=1);

namespace Universal\\Core\\Support;

final class PlatformIdentity
{
    public const NAME = 'Universal Laravel Core';

    public const VERSION = '0.1.0';

    private function __construct()
    {
    }

    public static function name(): string
    {
        return self::NAME;
    }

    public static function version(): string
    {
        return self::VERSION;
    }
}
