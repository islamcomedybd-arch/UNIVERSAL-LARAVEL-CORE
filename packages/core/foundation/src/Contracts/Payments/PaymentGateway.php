<?php

declare(strict_types=1);

namespace Universal\Core\Contracts\Payments;

use Universal\Core\DTO\Payments\PaymentAttempt;
use Universal\Core\DTO\Payments\PaymentIntent;
use Universal\Core\DTO\Payments\RefundRequest;
use Universal\Core\DTO\Payments\RefundResult;
use Universal\Core\DTO\Payments\WebhookRequest;
use Universal\Core\DTO\Payments\WebhookVerification;

interface PaymentGateway
{
    public function key(): string;
    public function initiate(PaymentIntent $intent): PaymentAttempt;
    public function verifyWebhook(WebhookRequest $request): WebhookVerification;
    public function refund(RefundRequest $request): RefundResult;
}
