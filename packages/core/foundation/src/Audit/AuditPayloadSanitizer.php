<?php

declare(strict_types=1);

namespace Universal\Core\Audit;

final class AuditPayloadSanitizer
{
    private const SENSITIVE_KEY = '/password|secret|token|authorization|api[_-]?key|private[_-]?key|card[_-]?number|cvv|cvc/i';

    public function sanitize(array $payload): array
    {
        $clean = [];
        foreach ($payload as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE_KEY, $key)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }
            $clean[$key] = is_array($value) ? $this->sanitize($value) : $value;
        }

        return $clean;
    }
}
