<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;

final class InviteUserCommand extends Command
{
    protected $signature = 'core:user:invite {email} {--name=}';

    protected $description = 'Create an account and send password setup and email verification links';

    public function handle(): int
    {
        $email = strtolower((string) $this->argument('email'));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->components->error('A valid email address is required.');

            return self::FAILURE;
        }

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $this->components->error('An account already exists for that email.');

            return self::FAILURE;
        }

        $name = $this->option('name') ?: $this->ask('Name');

        if (! is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 255) {
            $this->components->error('A non-empty name is required.');

            return self::FAILURE;
        }

        $user = User::query()->create([
            'name' => trim($name),
            'email' => $email,
            'password' => bin2hex(random_bytes(32)),
        ]);

        $user->sendEmailVerificationNotification();
        $status = Password::sendResetLink(['email' => $email]);

        if ($status !== Password::RESET_LINK_SENT) {
            $this->components->error('The account was created, but the password setup link could not be sent: '.__($status));

            return self::FAILURE;
        }

        $this->components->info('Invitation sent. The account must set a password and verify its email before access.');

        return self::SUCCESS;
    }
}
