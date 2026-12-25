<?php

declare(strict_types=1);

namespace Universal\Core\Authorization;

use Closure;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsurePlatformOperator
{
    public function __construct(private readonly PlatformOperatorAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            ! $user instanceof MustVerifyEmail
            || ! $user->hasVerifiedEmail()
            || ! $this->access->allows($user)
        ) {
            abort(403, 'Platform operator access is required.');
        }

        return $next($request);
    }
}
