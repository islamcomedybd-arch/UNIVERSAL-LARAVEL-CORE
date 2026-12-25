<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Universal\Core\Audit\AuditPayloadSanitizer;

final class AuditPayloadSanitizerTest extends TestCase
{
    public function test_it_redacts_sensitive_values_recursively(): void
    {
        $clean = (new AuditPayloadSanitizer())->sanitize([
            'action' => 'payment.created',
            'password' => 'secret-value',
            'nested' => ['api_key' => 'key-value', 'safe' => 'visible'],
            'items' => [['card_number' => '4111111111111111']],
        ]);

        self::assertSame('payment.created', $clean['action']);
        self::assertSame('[REDACTED]', $clean['password']);
        self::assertSame('[REDACTED]', $clean['nested']['api_key']);
        self::assertSame('visible', $clean['nested']['safe']);
        self::assertSame('[REDACTED]', $clean['items'][0]['card_number']);
    }
}
