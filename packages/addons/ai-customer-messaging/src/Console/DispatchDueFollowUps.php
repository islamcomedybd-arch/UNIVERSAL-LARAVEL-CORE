<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Console;

use Illuminate\Console\Command;
use Universal\AiMessaging\Services\FollowUpDispatcher;

final class DispatchDueFollowUps extends Command
{
    protected $signature = 'ai-messaging:dispatch-followups {--limit=100}';

    protected $description = 'Send opted-in customer follow-ups that are due.';

    public function handle(FollowUpDispatcher $dispatcher): int
    {
        $sent = $dispatcher->dispatchDue((int) $this->option('limit'));
        $this->info("Sent {$sent} customer follow-up(s).");

        return self::SUCCESS;
    }
}