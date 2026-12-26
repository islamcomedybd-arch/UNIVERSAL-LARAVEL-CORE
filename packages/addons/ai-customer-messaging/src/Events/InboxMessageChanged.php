<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class InboxMessageChanged implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $conversationId,
        public readonly int $messageId,
        public readonly string $change = 'message.created',
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("tenants.{$this->tenantId}.ai-messaging.{$this->conversationId}")];
    }

    public function broadcastAs(): string
    {
        return 'ai-messaging.inbox.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'conversation_id' => $this->conversationId,
            'message_id' => $this->messageId,
            'change' => $this->change,
        ];
    }
}
