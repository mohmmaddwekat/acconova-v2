<?php

use App\Http\Controllers\Platform\PlatformAdminAccessController;
use App\Http\Controllers\Platform\PlatformAdminController;
use App\Http\Controllers\Platform\PlatformAdminCountsController;
use App\Http\Controllers\Platform\PlatformFeatureAdminController;
use App\Http\Controllers\Platform\PlatformGiftDaysController;
use App\Http\Controllers\Platform\PlatformManualPaymentController;
use App\Http\Controllers\Platform\PlatformMarketplaceController;
use App\Http\Controllers\Platform\PlatformNotificationController;
use App\Http\Controllers\Platform\PlatformPromotionController;
use App\Http\Controllers\Platform\PlatformReleaseController;
use App\Http\Controllers\Platform\PlatformRestoreController;
use App\Http\Controllers\Platform\PlatformSettingsController;
use App\Http\Controllers\Platform\PlatformTeamController;
use App\Http\Controllers\Platform\PlatformUserDetailController;
use App\Http\Controllers\Platform\PlatformUserSecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'platform.admin'])
    ->prefix('admin')
    ->name('platform-admin.')
    ->group(function (): void {
        Route::get('/counts', PlatformAdminCountsController::class)
            ->middleware('throttle:60,1')
            ->name('counts');

        Route::put(
            '/contacts/{message}/status',
            [PlatformAdminController::class, 'updateContactStatus'],
        )
            ->whereNumber('message')
            ->middleware('platform.can:contacts')
            ->name('contacts.status');

        Route::post(
            '/users/{user}/temporary-password',
            [PlatformUserSecurityController::class, 'issueTemporaryPassword'],
        )->whereNumber('user')->middleware(['throttle:12,1', 'platform.can:users'])->name('users.temporary-password');

        Route::prefix('users/{user}')->whereNumber('user')->name('users.')->middleware('platform.can:users')->group(function (): void {
            Route::get('/', [PlatformUserDetailController::class, 'show'])->name('show');
            Route::middleware('throttle:30,1')->group(function (): void {
                Route::post('/ban', [PlatformUserDetailController::class, 'ban'])->name('ban');
                Route::post('/unban', [PlatformUserDetailController::class, 'unban'])->name('unban');
                Route::post('/sign-out', [PlatformUserDetailController::class, 'signOut'])->name('sign-out');
                Route::post('/verify-email', [PlatformUserDetailController::class, 'verifyEmail'])->name('verify-email');
            });
        });

        Route::get('/admins', [PlatformAdminAccessController::class, 'index'])
            ->middleware('platform.can:admins')
            ->name('admins.index');
        Route::put('/admins/{user}/access', [PlatformAdminAccessController::class, 'updateAccess'])
            ->whereNumber('user')
            ->middleware(['throttle:20,1', 'platform.can:admins'])
            ->name('admins.access');
        Route::post('/admins', [PlatformAdminAccessController::class, 'store'])
            ->middleware(['throttle:20,1', 'platform.can:admins'])
            ->name('admins.store');
        Route::delete('/admins/{user}', [PlatformAdminAccessController::class, 'destroy'])
            ->whereNumber('user')
            ->middleware(['throttle:20,1', 'platform.can:admins'])
            ->name('admins.destroy');

        Route::middleware('platform.can:manual-payments')->group(function (): void {
            Route::get('/manual-payments', [PlatformManualPaymentController::class, 'index'])
                ->name('manual-payments.index');
            Route::post('/manual-payments', [PlatformManualPaymentController::class, 'store'])
                ->middleware('throttle:30,1')
                ->name('manual-payments.store');
            Route::post('/manual-payments/{payment}/approve', [PlatformManualPaymentController::class, 'approve'])
                ->whereNumber('payment')
                ->middleware('throttle:30,1')
                ->name('manual-payments.approve');
            Route::post('/manual-payments/{payment}/reject', [PlatformManualPaymentController::class, 'reject'])
                ->whereNumber('payment')
                ->middleware('throttle:30,1')
                ->name('manual-payments.reject');
        });

        Route::post('/organizations/{organization}/gift-days', PlatformGiftDaysController::class)
            ->whereNumber('organization')
            ->middleware(['throttle:20,1', 'platform.can:organizations'])
            ->name('organizations.gift-days');

        Route::prefix('releases')->name('releases.')->middleware('platform.can:releases')->group(function (): void {
            Route::get('/', [PlatformReleaseController::class, 'index'])->name('index');
            Route::middleware('throttle:30,1')->group(function (): void {
                Route::post('/', [PlatformReleaseController::class, 'store'])->name('store');
                Route::put('/{release}', [PlatformReleaseController::class, 'update'])->whereNumber('release')->name('update');
                Route::post('/{release}/publish', [PlatformReleaseController::class, 'publish'])->whereNumber('release')->name('publish');
                Route::delete('/{release}', [PlatformReleaseController::class, 'destroy'])->whereNumber('release')->name('destroy');
            });
        });

        Route::prefix('promotions')->name('promotions.')->middleware('platform.can:promotions')->group(function (): void {
            Route::get('/', [PlatformPromotionController::class, 'index'])->name('index');
            Route::middleware('throttle:30,1')->group(function (): void {
                Route::post('/', [PlatformPromotionController::class, 'store'])->name('store');
                Route::put('/{promotion}', [PlatformPromotionController::class, 'update'])->whereNumber('promotion')->name('update');
                Route::delete('/{promotion}', [PlatformPromotionController::class, 'destroy'])->whereNumber('promotion')->name('destroy');
            });
        });

        Route::prefix('marketplace')->name('marketplace.')->middleware('platform.can:tools')->group(function (): void {
            Route::get('/', [PlatformMarketplaceController::class, 'index'])->name('index');
            Route::get('/guide', [PlatformMarketplaceController::class, 'guide'])->name('guide');
            Route::get('/starter.zip', [PlatformMarketplaceController::class, 'starter'])->name('starter');
            Route::get('/tools/{tool}', [PlatformMarketplaceController::class, 'tool'])->whereNumber('tool')->name('tool');
            Route::get('/releases/{release}/editor', [PlatformMarketplaceController::class, 'editorPage'])->whereNumber('release')->name('editor');
            Route::get('/organizations', [PlatformMarketplaceController::class, 'organizations'])->middleware('throttle:60,1')->name('organizations');
            Route::middleware('throttle:30,1')->group(function (): void {
                Route::post('/upload', [PlatformMarketplaceController::class, 'upload'])->name('upload');
                Route::post('/tools/{tool}/upload', [PlatformMarketplaceController::class, 'upload'])->whereNumber('tool')->name('upload-version');
                Route::put('/tools/{tool}', [PlatformMarketplaceController::class, 'update'])->whereNumber('tool')->name('update');
                Route::post('/tools/{tool}/rollback', [PlatformMarketplaceController::class, 'rollback'])->whereNumber('tool')->name('rollback');
                Route::post('/releases/{release}/check', [PlatformMarketplaceController::class, 'check'])->whereNumber('release')->name('check');
                Route::get('/releases/{release}/files', [PlatformMarketplaceController::class, 'files'])->whereNumber('release')->name('files');
                Route::get('/releases/{release}/file', [PlatformMarketplaceController::class, 'file'])->whereNumber('release')->name('file');
                Route::post('/releases/{release}/edit', [PlatformMarketplaceController::class, 'edit'])->whereNumber('release')->middleware('throttle:30,1')->name('edit');
                Route::post('/releases/{release}/preview', [PlatformMarketplaceController::class, 'preview'])->whereNumber('release')->name('preview');
                Route::post('/releases/{release}/preview-gateway', [PlatformMarketplaceController::class, 'previewGateway'])->whereNumber('release')->middleware('throttle:240,1')->name('preview-gateway');
                Route::post('/releases/{release}/approve-permissions', [PlatformMarketplaceController::class, 'approvePermissions'])->whereNumber('release')->name('approve-permissions');
                Route::post('/releases/{release}/approve-functional', [PlatformMarketplaceController::class, 'approveFunctional'])->whereNumber('release')->name('approve-functional');
                Route::post('/releases/{release}/publish', [PlatformMarketplaceController::class, 'publish'])->whereNumber('release')->name('publish');
                Route::post('/installations/{installation}/confirm', [PlatformMarketplaceController::class, 'confirmPayment'])->whereNumber('installation')->name('confirm');
                Route::post('/installations/{installation}/reject', [PlatformMarketplaceController::class, 'rejectPayment'])->whereNumber('installation')->name('reject');
            });
        });

        Route::get('/notifications', [PlatformNotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/recent', [PlatformNotificationController::class, 'recent'])->middleware('throttle:60,1')->name('notifications.recent');
        Route::post('/notifications/read', [PlatformNotificationController::class, 'read'])->middleware('throttle:60,1')->name('notifications.read');

        Route::put('/settings/announcement', [PlatformSettingsController::class, 'announcement'])->middleware(['throttle:20,1', 'platform.can:settings'])->name('settings.announcement');
        Route::put('/settings/team-defaults', [PlatformSettingsController::class, 'teamDefaults'])->middleware(['throttle:20,1', 'platform.can:settings'])->name('settings.team-defaults');

        Route::middleware('platform.can:restore')->group(function (): void {
            Route::get('/restore', [PlatformRestoreController::class, 'index'])->name('restore.index');
            Route::post('/restore/organizations/{organization}', [PlatformRestoreController::class, 'restoreOrganization'])
                ->whereNumber('organization')
                ->middleware('throttle:30,1')
                ->name('restore.organizations');
        });

        Route::prefix('team')->name('team.')->middleware('platform.can:team')->group(function (): void {
            Route::get('/', [PlatformTeamController::class, 'index'])->name('index');
            Route::middleware('throttle:60,1')->group(function (): void {
                Route::post('/staff', [PlatformTeamController::class, 'storeStaff'])->name('staff.store');
                Route::put('/staff/{staff}', [PlatformTeamController::class, 'updateStaff'])->whereNumber('staff')->name('staff.update');
                Route::post('/assignments', [PlatformTeamController::class, 'assign'])->name('assignments.store');
                Route::delete('/assignments/{organization}', [PlatformTeamController::class, 'unassign'])->whereNumber('organization')->name('assignments.destroy');
                Route::post('/commissions/{commission}/void', [PlatformTeamController::class, 'voidCommission'])->whereNumber('commission')->name('commissions.void');
                Route::post('/adjustments', [PlatformTeamController::class, 'storeAdjustment'])->name('adjustments.store');
                Route::delete('/adjustments/{adjustment}', [PlatformTeamController::class, 'destroyAdjustment'])->whereNumber('adjustment')->name('adjustments.destroy');
                Route::post('/payroll/{staff}/pay', [PlatformTeamController::class, 'pay'])->whereNumber('staff')->name('payroll.pay');
            });
        });

        Route::get(
            '/features',
            PlatformFeatureAdminController::class,
        )->middleware('platform.can:features')->name('features');

        Route::get(
            '/{section?}',
            [PlatformAdminController::class, 'show'],
        )
            ->where('section', 'overview|organizations|users|subscriptions|plans|website|seo|contacts|system|settings')
            ->name('show');
    });
