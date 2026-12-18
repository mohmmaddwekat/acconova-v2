<?php

use App\Http\Controllers\Reports\ActualCashFlowController;
use App\Http\Middleware\AuthorizePagePermission;
use App\Http\Middleware\RequireActiveSubscription;
use App\Http\Middleware\ResolveOrganization;
use Illuminate\Support\Facades\Route;

Route::get('/app/reports/actual-cash-flow', [ActualCashFlowController::class, 'page'])
    ->middleware(['auth', 'verified', RequireActiveSubscription::class, AuthorizePagePermission::class, ResolveOrganization::class])
    ->name('app.reports.actual-cash-flow');

Route::get('/api/reports/actual-cash-flow', [ActualCashFlowController::class, 'index'])->middleware(['auth', 'verified', ResolveOrganization::class]);
Route::get('/api/reports/actual-cash-flow/export', [ActualCashFlowController::class, 'export'])->middleware(['auth', 'verified', ResolveOrganization::class]);
