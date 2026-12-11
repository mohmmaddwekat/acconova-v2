<?php

use App\Http\Middleware\ApplyMobileOrganization;
use App\Http\Middleware\AuthenticateMobileToken;
use App\Http\Middleware\ClearTenantContext;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsurePlatformPermission;
use App\Http\Middleware\EnsureUserIsNotBanned;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetUserLocale;
use App\Http\Middleware\TrackDataVersion;
use App\Http\Middleware\TranslateMarketingResponse;
use App\Http\Middleware\ValidateCsrfToken as AppValidateCsrfToken;
use App\Support\SafeErrorResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware([
                'web',
                TranslateMarketingResponse::class,
            ])->group(base_path('routes/marketing.php'));

            /*
             * OAuth discovery / dynamic registration must remain public so MCP
             * clients can discover Passport before they have an access token.
             */
            Route::group([], base_path('routes/ai.php'));

            /*
             * MCP deliberately has two protocol authentication paths: legacy
             * AccoNova bearer keys and standards-based OAuth. Neither protocol
             * endpoint inherits browser CSRF middleware.
             */
            Route::group([], base_path('routes/mcp-protocol.php'));
            Route::middleware('web')
                ->group(base_path('routes/mcp-management.php'));

            Route::middleware('web')
                ->group(base_path('routes/manual-billing.php'));

            Route::middleware('web')
                ->group(base_path('routes/platform-admin.php'));

            Route::middleware('web')
                ->group(base_path('routes/marketplace.php'));

            Route::middleware('web')
                ->group(base_path('routes/staff-import.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(ClearTenantContext::class);
        $middleware->prepend(AuthenticateMobileToken::class);
        $middleware->prepend(SetUserLocale::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->encryptCookies(except: ['acconova_locale']);

        $middleware->web(append: [
            EnsureUserIsNotBanned::class,
        ]);

        $middleware->alias([
            'platform.admin' => EnsurePlatformAdmin::class,
            'platform.can' => EnsurePlatformPermission::class,
        ]);

        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->is('admin') || $request->is('admin/*')) {
                return route('login', [
                    'redirect' => $request->getRequestUri(),
                ]);
            }

            return route('login');
        });

        $middleware->validateCsrfTokens(except: [
            'api/billing/webhook',
            'api/mobile/*',
        ]);

        $middleware->web(
            // Laravel 13 lists PreventRequestForgery in the web group (ValidateCsrfToken is its deprecated alias),
            // so both names are replaced or mobile bearer requests would be rejected with 419.
            replace: [
                ValidateCsrfToken::class => AppValidateCsrfToken::class,
                PreventRequestForgery::class => AppValidateCsrfToken::class,
            ],
            append: [
                ApplyMobileOrganization::class,
                ForcePasswordChange::class,
                HandleInertiaRequests::class,
                TrackDataVersion::class,
            ],
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(SafeErrorResponse::render(...));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*')
                || $request->is('mcp')
                || $request->is('mcp/*')
                || $request->expectsJson(),
        );
    })->create();

/*
 * On shared hosting the app lives in a folder next to the web root
 * (`public_html`), so the public path must point there instead of ./public.
 */
if (is_dir($sharedHostingPublic = dirname(__DIR__, 2).'/public_html')) {
    $app->usePublicPath($sharedHostingPublic);
}

return $app;
