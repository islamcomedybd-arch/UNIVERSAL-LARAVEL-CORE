<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;
use Universal\Core\Products\DeploymentMode;

final class DeploymentModeTest extends TestCase
{
    public function test_runtime_deployment_mode_is_explicitly_configurable(): void
    {
        self::assertSame(DeploymentMode::SelfHosted, app(DeploymentMode::class));

        config(['universal-core.deployment.mode' => 'saas']);
        app()->forgetInstance(DeploymentMode::class);

        self::assertSame(DeploymentMode::SaaS, app(DeploymentMode::class));
    }

    public function test_unknown_deployment_mode_is_rejected(): void
    {
        config(['universal-core.deployment.mode' => 'hybrid']);
        app()->forgetInstance(DeploymentMode::class);

        $this->expectException(\ValueError::class);
        app(DeploymentMode::class);
    }
}
