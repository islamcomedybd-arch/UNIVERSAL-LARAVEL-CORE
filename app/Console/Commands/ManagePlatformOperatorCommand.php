<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Universal\Core\Authorization\PlatformOperatorManager;

final class ManagePlatformOperatorCommand extends Command
{
    protected $signature = 'core:operator {action : grant or revoke} {email}';

    protected $description = 'Grant or revoke platform operator access for a verified user';

    public function handle(PlatformOperatorManager $operators): int
    {
        $action = $this->argument('action');
        $email = strtolower(trim((string) $this->argument('email')));

        if (! in_array($action, ['grant', 'revoke'], true)) {
            $this->components->error('Action must be grant or revoke.');

            return self::FAILURE;
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->components->error('A valid email address is required.');

            return self::FAILURE;
        }

        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user === null || ! $user->hasVerifiedEmail()) {
            $this->components->error('A verified user account is required.');

            return self::FAILURE;
        }

        if ($action === 'grant') {
            $operators->grant($user);
            $this->components->info('Platform operator access granted.');

            return self::SUCCESS;
        }

        try {
            $operators->revoke($user);
        } catch (\LogicException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Platform operator access revoked.');

        return self::SUCCESS;
    }
}
