<?php

declare(strict_types=1);

namespace Universal\Core\DTO\Backup;

use InvalidArgumentException;

final readonly class RestoreAuthorization
{
    public function __construct(
        public string $operatorId,
        public string $reason,
        public string $confirmationPhrase,
    ) {
        if ($operatorId === '' || trim($reason) === '' || strlen($reason) > 500) {
            throw new InvalidArgumentException('Restore operator and a reason of at most 500 characters are required.');
        }
    }

    public function confirms(string $backupId): bool
    {
        return hash_equals('RESTORE:'.$backupId, $this->confirmationPhrase);
    }
}
