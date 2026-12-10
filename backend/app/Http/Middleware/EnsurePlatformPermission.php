<?php

namespace App\Http\Middleware;

use App\Services\Platform\PlatformAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restrict a platform-admin route to admins who hold the given section.
 */
final class EnsurePlatformPermission
{
    public function handle(Request $request, Closure $next, string $section): Response
    {
        $user = $request->user();

        abort_unless($user && PlatformAccess::allows($user, $section), 403);

        return $next($request);
    }
}
