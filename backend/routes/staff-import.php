<?php

use App\Http\Controllers\ImportSourceController;
use App\Http\Controllers\Staff\StaffAttendanceSyncController;
use App\Http\Controllers\Staff\StaffAutoAccrualController;
use App\Http\Controllers\Staff\StaffBulkAttendanceController;
use App\Http\Controllers\Staff\StaffBulkTransactionController;
use App\Http\Controllers\Staff\StaffEntitlementLedgerController;
use App\Http\Controllers\Staff\StaffEntitlementWorkforceController;
use App\Http\Controllers\Staff\StaffImportCommitController;
use App\Http\Controllers\Staff\StaffImportPreviewController;
use App\Http\Controllers\Staff\StaffImportTemplateController;
use App\Http\Controllers\Staff\StaffSalaryChangeController;
use App\Http\Middleware\RequireActiveSubscription;
use App\Http\Middleware\ResolveOrganization;
use Illuminate\Support\Facades\Route;

Route::prefix('api')
    ->middleware([
        'auth',
        'verified',
        ResolveOrganization::class,
    ])
    ->group(function (): void {
        Route::post(
            'import-source/google',
            ImportSourceController::class,
        )
            ->middleware('throttle:10,1')
            ->name('import-source.google');

        Route::get(
            'staff-import/template',
            StaffImportTemplateController::class,
        )->name('staff-import.template');

        Route::get(
            'staff/{staff}/salary-changes',
            [
                StaffSalaryChangeController::class,
                'index',
            ],
        )
            ->whereNumber('staff')
            ->middleware('throttle:60,1')
            ->name('staff.salary-changes.index');

        Route::post(
            'staff/{staff}/salary-changes',
            [
                StaffSalaryChangeController::class,
                'store',
            ],
        )
            ->whereNumber('staff')
            ->middleware('throttle:30,1')
            ->name('staff.salary-changes.store');

        Route::patch('staff/{staff}/salary-changes/{entry}', [StaffSalaryChangeController::class, 'update'])
            ->whereNumber(['staff', 'entry'])
            ->middleware('throttle:30,1');

        Route::delete('staff/{staff}/salary-changes/{entry}', [StaffSalaryChangeController::class, 'destroy'])
            ->whereNumber(['staff', 'entry'])
            ->middleware('throttle:30,1');

        /*
         * These later import registrations replace the generic Staff routes in
         * web.php. Preview reads only metadata/sample rows, while commit works
         * in short chunks so large spreadsheets never hold one PHP request open.
         */
        Route::post(
            'staff-import/preview',
            StaffImportPreviewController::class,
        )->middleware('throttle:15,1');

        Route::post(
            'staff-import/commit',
            StaffImportCommitController::class,
        )->middleware('throttle:120,1');

        /*
         * Bulk attendance keeps large teams fast: the GET is paginated and the
         * POST processes at most 100 employees per cursor chunk. Saving the same
         * employee/date updates the existing attendance row instead of creating
         * a duplicate.
         */
        Route::get(
            'staff-attendance/bulk',
            [
                StaffBulkAttendanceController::class,
                'index',
            ],
        )
            ->middleware([
                RequireActiveSubscription::class,
                'throttle:120,1',
            ]);

        Route::post(
            'staff-attendance/bulk',
            [
                StaffBulkAttendanceController::class,
                'store',
            ],
        )
            ->middleware([
                RequireActiveSubscription::class,
                'throttle:120,1',
            ]);

        /*
         * Bulk payroll transactions: pay, deduct, advance or reward many employees
         * from the payroll page, each with its own amount.
         */
        Route::get(
            'staff-transactions/bulk',
            [
                StaffBulkTransactionController::class,
                'index',
            ],
        )
            ->middleware([
                RequireActiveSubscription::class,
                'throttle:120,1',
            ]);

        Route::post(
            'staff-transactions/bulk',
            [
                StaffBulkTransactionController::class,
                'store',
            ],
        )
            ->middleware([
                RequireActiveSubscription::class,
                'throttle:60,1',
            ]);

        /*
         * Keep staff history reads paginated and filtered in SQL. Before the
         * selected employee's history is aggregated, refresh only that person's
         * attendance-backed entitlement so payroll rows cannot be stale.
         */
        Route::get(
            'staff/{staff}/workforce',
            StaffEntitlementWorkforceController::class,
        )
            ->whereNumber('staff')
            ->middleware(RequireActiveSubscription::class);

        /*
         * Attendance is the source of truth for salary entitlement, so every
         * create/edit/delete synchronizes the employee ledger immediately.
         */
        Route::post(
            'staff/{staff}/attendance',
            [
                StaffAttendanceSyncController::class,
                'store',
            ],
        )
            ->whereNumber('staff')
            ->middleware(RequireActiveSubscription::class);

        Route::match(
            ['PATCH', 'DELETE'],
            'staff/{staff}/attendance/{attendance}',
            [
                StaffAttendanceSyncController::class,
                'correct',
            ],
        )
            ->whereNumber(['staff', 'attendance'])
            ->middleware(RequireActiveSubscription::class);

        Route::get(
            'staff-overview',
            [
                StaffAutoAccrualController::class,
                'overview',
            ],
        )->middleware(RequireActiveSubscription::class);

        Route::get(
            'staff/{staff}/ledger',
            StaffEntitlementLedgerController::class,
        )
            ->whereNumber('staff')
            ->middleware(RequireActiveSubscription::class);
    });
