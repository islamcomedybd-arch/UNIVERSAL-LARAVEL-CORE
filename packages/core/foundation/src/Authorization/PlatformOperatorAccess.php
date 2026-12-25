<?php

declare(strict_types=1);

namespace Universal\Core\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

final class PlatformOperatorAccess
{
    public function allows(Authenticatable $user): bool
    {
        return DB::table('core_platform_operators')
            ->where('user_id', $user->getAuthIdentifier())
            ->exists();
    }
}
