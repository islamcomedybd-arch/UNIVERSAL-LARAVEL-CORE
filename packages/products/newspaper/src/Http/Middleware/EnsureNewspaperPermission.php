<?php

declare(strict_types=1);

namespace Universal\Newspaper\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Universal\Core\Authorization\CoreAccess;

final class EnsureNewspaperPermission
{
    public function __construct(private readonly CoreAccess $access) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if ($user === null || ! $this->access->allows($user, $permission)) {
            throw new AuthorizationException('You do not have permission to access this newspaper action.');
        }

        return $next($request);
    }
}
