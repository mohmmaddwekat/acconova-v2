<?php

use App\Http\Controllers\Reports\LedgerActivityReportController;
use App\Http\Middleware\AuthorizePagePermission;
use App\Http\Middleware\RequireActiveSubscription;
use App\Http\Middleware\ResolveOrganization;
use Illuminate\Support\Facades\Route;

Route::get('/app/reports/ledger-activity/{kind}', [LedgerActivityReportController::class, 'page'])
    ->whereIn('kind', ['equity', 'daily'])
    ->middleware(['auth', 'verified', RequireActiveSubscription::class, AuthorizePagePermission::class, ResolveOrganization::class])
    ->name('app.reports.ledger-activity');

Route::get('/api/reports/ledger-activity/entries', [LedgerActivityReportController::class, 'entries'])->middleware(['auth', 'verified', ResolveOrganization::class]);
Route::get('/api/reports/ledger-activity/{kind}', [LedgerActivityReportController::class, 'index'])
    ->whereIn('kind', ['equity', 'daily'])
    ->middleware(['auth', 'verified', ResolveOrganization::class]);
