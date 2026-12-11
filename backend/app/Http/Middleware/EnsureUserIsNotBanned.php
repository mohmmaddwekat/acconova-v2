<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out and blocks any account a platform admin has banned.
 */
final class EnsureUserIsNotBanned
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->banned_at !== null) {
            if (! $request->attributes->get('mobile_token_auth')) {
                Auth::guard('web')->logout();

                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }
            }

            $message = 'This account has been suspended. Contact support.';

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => $message, 'suspended' => true], 403);
            }

            abort(403, $message);
        }

        return $next($request);
    }
}
