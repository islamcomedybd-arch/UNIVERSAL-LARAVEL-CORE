<?php

declare(strict_types=1);

namespace Universal\Core\Products;

enum DeploymentMode: string
{
    case SelfHosted = 'self-hosted';
    case SaaS = 'saas';
}
