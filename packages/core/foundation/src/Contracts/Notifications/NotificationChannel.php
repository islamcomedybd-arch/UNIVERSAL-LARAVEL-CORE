<?php

declare(strict_types=1);

namespace Universal\Core\Contracts\Notifications;

use Universal\Core\DTO\Notifications\NotificationMessage;
use Universal\Core\DTO\Notifications\NotificationResult;

interface NotificationChannel
{
    public function key(): string;
    public function send(NotificationMessage $message): NotificationResult;
}
