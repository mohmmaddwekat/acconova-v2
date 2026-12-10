<?php

use App\Http\Controllers\Platform\PlatformAdminAccessController;
use App\Http\Controllers\Platform\PlatformAdminController;
use App\Http\Controllers\Platform\PlatformAdminCountsController;
use App\Http\Controllers\Platform\PlatformFeatureAdminController;
use App\Http\Controllers\Platform\PlatformManualPaymentController;
use App\Http\Controllers\Platform\PlatformNotificationController;
use App\Http\Controllers\Platform\PlatformRestoreController;
use App\Http\Controllers\Platform\PlatformSettingsController;
use App\Http\Controllers\Platform\PlatformTeamController;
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
