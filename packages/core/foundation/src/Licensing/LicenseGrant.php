<?php

declare(strict_types=1);

namespace Universal\Core\Licensing;

final readonly class LicenseGrant
{
    public function __construct(
        public string $licenseId,
        public string $productId,
        public int $issuedAt,
        public int $expiresAt,
        public array $features,
        public ?string $domain,
    ) {}

    public function hasFeature(string $feature): bool
    {
        return in_array($feature, $this->features, true);
    }
}
