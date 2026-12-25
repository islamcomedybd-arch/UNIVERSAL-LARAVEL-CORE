<?php

declare(strict_types=1);

namespace Universal\Core\Extensions;

final readonly class VerifiedExtensionArtifact
{
    public function __construct(
        public string $sha256,
        public string $signingKeyId,
        public int $size,
    ) {}
}
