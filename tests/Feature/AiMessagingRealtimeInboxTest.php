<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;
use Universal\AiMessaging\Events\InboxMessageChanged;

final class AiMessagingRealtimeInboxTest extends TestCase
{
    public function test_inbox_update_broadcast_is_private_and_contains_only_safe_identifiers(): void
    {
        $event = new InboxMessageChanged(12, 345, 678, 'message.inbound');

        self::assertSame('private-tenants.12.ai-messaging.345', $event->broadcastOn()[0]->name);
        self::assertSame('ai-messaging.inbox.updated', $event->broadcastAs());
        self::assertSame([
            'tenant_id' => 12,
            'conversation_id' => 345,
            'message_id' => 678,
            'change' => 'message.inbound',
        ], $event->broadcastWith());
    }
}
