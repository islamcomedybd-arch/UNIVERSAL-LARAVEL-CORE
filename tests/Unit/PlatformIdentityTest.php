<?php

declare(strict_types=1);

namespace Tests\\Unit;

use PHPUnit\\Framework\\TestCase;
use Universal\\Core\\Support\\PlatformIdentity;

final class PlatformIdentityTest extends TestCase
{
    public function test_it_exposes_the_platform_name_and_version(): void
    {
        self::assertSame('Universal Laravel Core', PlatformIdentity::name());
        self::assertSame('0.1.0', PlatformIdentity::version());
    }
}
