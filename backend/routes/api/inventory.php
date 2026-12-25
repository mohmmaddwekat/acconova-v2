<?php

use App\Http\Controllers\Inventory\InventoryIntelligenceController;
use App\Http\Controllers\Inventory\InventoryOverviewController;
use App\Http\Controllers\Inventory\InventoryTransferWorkflowController;
use App\Http\Controllers\Inventory\ProductInventoryController;
use App\Http\Controllers\Inventory\ProductionRunDataTransferController;
use App\Http\Controllers\Inventory\WarehouseController;
use App\Http\Controllers\Inventory\WarehouseDataTransferController;
use App\Http\Controllers\Inventory\WarehouseInventoryController;
use App\Http\Controllers\Production\ProductionRunController;
use App\Http\Middleware\EnsureInventoryPermission;
use App\Http\Middleware\ResolveOrganization;
use Illuminate\Support\Facades\Route;

/*
 * Inventory operations always resolve one explicit organization before stock
 * state, warehouse state, or permissions are accessed.
 */

Route::middleware([
    'auth',
    'verified',
    ResolveOrganization::class,
])->group(function (): void {
    Route::get(
        'inventory/overview',
        InventoryOverviewController::class,
    );

    Route::get(
        'inventory/intelligence',
        InventoryIntelligenceController::class,
    );

    /*
     * Production history and previews require Inventory read access.
     */
    Route::middleware(
        EnsureInventoryPermission::class
            .':view',
    )->group(function (): void {
        Route::get(
            'production-runs',
            [
                ProductionRunController::class,
                'index',
            ],
        );

        Route::get(
            'production-runs/duplicates',
            [
                ProductionRunController::class,
                'duplicates',
            ],
        );

        Route::get(
            'production-runs/{run}',
            [
                ProductionRunController::class,
                'show',
            ],
        )->whereNumber(
            'run',
        );

        Route::get(
            'production-runs/{run}/preview',
            [
                ProductionRunController::class,
                'preview',
            ],
        )->whereNumber(
            'run',
        );
    });

    /*
     * Transfer requests are guarded by their own granular feature permissions
     * (view / create / review), so they sit outside the Production manage group.
     */
    Route::get(
        'inventory/transfer-requests',
        [InventoryTransferWorkflowController::class, 'index'],
    );

    Route::post(
        'inventory/transfer-requests',
        [InventoryTransferWorkflowController::class, 'store'],
    );

    Route::patch(
        'inventory/transfer-requests/{transfer}',
        [InventoryTransferWorkflowController::class, 'transition'],
    )->whereNumber('transfer');

    /*
     * Every Production mutation moves or may later move physical Inventory.
     */
    Route::middleware(
        EnsureInventoryPermission::class
            .':manage',
    )->group(function (): void {
        Route::post(
            'production-runs',
            [
                ProductionRunController::class,
                'store',
            ],
        );

        Route::post(
            'production-runs/quick',
            [
                ProductionRunController::class,
                'quick',
            ],
        );

        Route::patch(
            'production-runs/{run}',
            [
                ProductionRunController::class,
                'update',
            ],
        )->whereNumber(
            'run',
        );

        Route::delete(
            'production-runs/{run}',
            [
                ProductionRunController::class,
                'destroy',
            ],
        )->whereNumber(
            'run',
        );

        Route::post(
            'production-runs/{run}/restore',
            [ProductionRunController::class, 'restore'],
        )->whereNumber('run');

        Route::delete(
            'production-runs/{run}/force',
            [ProductionRunController::class, 'forceDestroy'],
        )->whereNumber('run');

        Route::post(
            'production-runs/{run}/post',
            [
                ProductionRunController::class,
                'post',
            ],
        )->whereNumber(
            'run',
        );

        Route::post(
            'production-runs/{run}/reverse',
            [
                ProductionRunController::class,
                'reverse',
            ],
        )->whereNumber(
            'run',
        );

        Route::post(
            'production-runs/{run}/outputs/{output}/reverse',
            [
                ProductionRunController::class,
                'reverseOutput',
            ],
        )
            ->whereNumber(
                'run',
            )
            ->whereNumber(
                'output',
            );
    });

    Route::get(
        'inventory/products/{product}',
        [
            ProductInventoryController::class,
            'show',
        ],
    )->whereNumber(
        'product',
    );

    Route::patch(
        'inventory/products/{product}/settings',
        [
            ProductInventoryController::class,
            'updateSettings',
        ],
    )->whereNumber(
        'product',
    );

    Route::post(
        'inventory/products/{product}/opening-stock',
        [
            ProductInventoryController::class,
            'opening',
        ],
    )->whereNumber(
        'product',
    );

    Route::post(
        'inventory/products/{product}/adjust',
        [
            ProductInventoryController::class,
            'adjust',
        ],
    )->whereNumber(
        'product',
    );

    Route::post(
        'inventory/products/{product}/transfer',
        [
            ProductInventoryController::class,
            'transfer',
        ],
    )->whereNumber(
        'product',
    );

    Route::get('warehouses/export/{format}', [WarehouseDataTransferController::class, 'export']);
    Route::get('warehouses/import-template', [WarehouseDataTransferController::class, 'template']);
    Route::post('warehouses/import/preview', [WarehouseDataTransferController::class, 'preview'])->middleware('throttle:20,1');
    Route::post('warehouses/import', [WarehouseDataTransferController::class, 'import'])->middleware('throttle:10,1');
    Route::get('production-runs/export/{format}', [ProductionRunDataTransferController::class, 'export']);
    Route::get('production-runs/import-template', [ProductionRunDataTransferController::class, 'template']);
    Route::post('production-runs/import/preview', [ProductionRunDataTransferController::class, 'preview'])->middleware('throttle:20,1');
    Route::post('production-runs/import', [ProductionRunDataTransferController::class, 'import'])->middleware('throttle:10,1');

    Route::get(
        'warehouses',
        [
            WarehouseController::class,
            'index',
        ],
    );

    Route::get(
        'warehouses/{warehouse}/inventory-products',
        WarehouseInventoryController::class,
    )->whereNumber(
        'warehouse',
    );

    Route::post(
        'warehouses',
        [
            WarehouseController::class,
            'store',
        ],
    );

    Route::patch(
        'warehouses/{warehouse}',
        [
            WarehouseController::class,
            'update',
        ],
    )->whereNumber(
        'warehouse',
    );

    Route::post(
        'warehouses/{warehouse}/default',
        [
            WarehouseController::class,
            'makeDefault',
        ],
    )->whereNumber(
        'warehouse',
    );

    Route::delete(
        'warehouses/{warehouse}',
        [
            WarehouseController::class,
            'destroy',
        ],
    )->whereNumber(
        'warehouse',
    );

    Route::post(
        'warehouses/{warehouse}/restore',
        [
            WarehouseController::class,
            'restore',
        ],
    )->whereNumber(
        'warehouse',
    );

    Route::delete(
        'warehouses/{warehouse}/permanent',
        [
            WarehouseController::class,
            'forceDestroy',
        ],
    )->whereNumber(
        'warehouse',
    );
});
