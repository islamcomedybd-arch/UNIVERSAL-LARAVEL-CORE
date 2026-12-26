<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Contracts;

interface AiResponder
{
    /** @param list<array{role:string,content:string}> $history */
    public function reply(string $systemPrompt, array $history): string;
}