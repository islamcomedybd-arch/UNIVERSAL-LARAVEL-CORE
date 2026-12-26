<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Universal\AiMessaging\DTO\OutboundMessage;

final class AiMessagingOutboundMessageTest extends TestCase
{
    public function test_it_accepts_a_non_empty_text_message(): void
    {
        $message = new OutboundMessage('Hello customer');

        self::assertSame('Hello customer', $message->text);
    }

    public function test_it_rejects_empty_and_overlong_messages(): void
    {
        try {
            new OutboundMessage('   ');
            self::fail('An empty message must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        new OutboundMessage(str_repeat('x', 4001));
    }
}