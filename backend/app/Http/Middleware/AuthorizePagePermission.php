<?php

namespace App\Http\Middleware;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\OrganizationAccess;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Enforces the page permission on the server. Hiding a menu item is not protection: a user who knows or guesses the URL
 * must still be refused, exactly as the matching API endpoints already refuse them.
 */
final class AuthorizePagePermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $required = WorkspaceFeaturePermissions::resolvePagePermissions($request->path());
        $user = $request->user();

        if ($required === [] || ! $user || ! $request->isMethodSafe()) {
            return $next($request);
        }

        $organizationId = $request->session()->get(OrganizationAccess::SESSION_KEY);

        /* No active workspace yet: the page shell holds no workspace data, and the normal flow sends the user to onboarding. */
        if (! is_numeric($organizationId) || (int) $organizationId <= 0) {
            return $next($request);
        }

        $context = app(TenantContext::class);

        try {
            app(OrganizationAccess::class)->resolve($user, (int) $organizationId, $context, false);

            $allowed = false;

            foreach ($required as $permission) {
                if (WorkspaceFeaturePermissions::allows($user, $permission)) {
                    $allowed = true;
                    break;
                }
            }
        } catch (Throwable) {
            $allowed = false;
        } finally {
            $context->clear();
        }

        abort_unless($allowed, 403);

        return $next($request);
    }
}
