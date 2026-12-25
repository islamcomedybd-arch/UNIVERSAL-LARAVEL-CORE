<?php

declare(strict_types=1);

namespace Universal\Core\DTO\Payments;

final readonly class WebhookRequest
{
    public function __construct(public string $rawBody, public array $headers) {}
}
