<?php

use App\Http\Controllers\Reports\OrderFlowReportController;
use App\Http\Middleware\AuthorizePagePermission;
use App\Http\Middleware\RequireActiveSubscription;
use App\Http\Middleware\ResolveOrganization;
use Illuminate\Support\Facades\Route;

Route::get('/app/reports/order-flow/{side}', [OrderFlowReportController::class, 'page'])
    ->whereIn('side', ['sales', 'purchases'])
    ->middleware(['auth', 'verified', RequireActiveSubscription::class, AuthorizePagePermission::class, ResolveOrganization::class])
    ->name('app.reports.order-flow');

Route::get('/api/reports/order-flow/{side}', [OrderFlowReportController::class, 'index'])
    ->whereIn('side', ['sales', 'purchases'])
    ->middleware(['auth', 'verified', ResolveOrganization::class]);
