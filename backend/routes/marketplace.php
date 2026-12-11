<?php

use App\Http\Controllers\Marketplace\MarketplaceController;
use App\Http\Controllers\Marketplace\MarketplaceRuntimeController;
use App\Http\Middleware\RequireActiveSubscription;
use App\Http\Middleware\ResolveOrganization;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', RequireActiveSubscription::class])
    ->get('/app/marketplace', [MarketplaceController::class, 'page'])
    ->name('app.marketplace');

Route::middleware(['auth', 'verified', RequireActiveSubscription::class])
    ->get('/app/marketplace/open/{installation}', [MarketplaceRuntimeController::class, 'page'])
    ->whereNumber('installation')
    ->name('app.marketplace.open');

Route::get('/marketplace-runtime/{token}/{path?}', [MarketplaceRuntimeController::class, 'asset'])
    ->where('path', '.*')
    ->middleware('throttle:240,1')
    ->name('marketplace.runtime');

Route::get('/marketplace-preview/{token}/{path?}', [MarketplaceRuntimeController::class, 'previewAsset'])
    ->where('path', '.*')
    ->middleware('throttle:240,1')
    ->name('marketplace.preview');

Route::middleware(['auth', 'verified', ResolveOrganization::class])
    ->prefix('api/marketplace')
    ->group(function (): void {
        Route::get('/', [MarketplaceController::class, 'catalog']);
        Route::get('/placements', [MarketplaceController::class, 'placements']);
        Route::get('/tools/{tool}/features', [MarketplaceController::class, 'features'])->whereNumber('tool');

        Route::post('/installations/{installation}/launch', [MarketplaceRuntimeController::class, 'launch'])->whereNumber('installation')->middleware('throttle:60,1');
        Route::post('/installations/{installation}/gateway', [MarketplaceRuntimeController::class, 'gateway'])->whereNumber('installation')->middleware('throttle:240,1');

        Route::middleware('throttle:30,1')->group(function (): void {
            Route::post('/tools/{tool}/subscribe', [MarketplaceController::class, 'subscribe'])->whereNumber('tool');
            Route::put('/installations/{installation}/enabled', [MarketplaceController::class, 'toggle'])->whereNumber('installation');
            Route::put('/installations/{installation}/auto-renew', [MarketplaceController::class, 'autoRenew'])->whereNumber('installation');
            Route::post('/installations/{installation}/update', [MarketplaceController::class, 'update'])->whereNumber('installation');
            Route::delete('/installations/{installation}', [MarketplaceController::class, 'destroy'])->whereNumber('installation');
        });
    });
