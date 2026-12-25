<?php

namespace App\Http\Controllers\Inventory;

use App\Exports\SheetExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\DataTransfer\WarehouseCreateRequest;
use App\Http\Requests\Inventory\DataTransfer\WarehouseImportRequest;
use App\Http\Requests\Inventory\DataTransfer\WarehouseViewRequest;
use App\Queries\Inventory\WarehouseExportQuery;
use App\Services\Exports\TableExportResponse;
use App\Services\Inventory\ImportSheetReader;
use App\Services\Inventory\WarehouseImportPlanner;
use App\Services\Inventory\WarehouseService;
use Illuminate\Http\JsonResponse;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * Export, import template, preview and import for warehouses, with the same contract
 * the parties and products pages use.
 */
class WarehouseDataTransferController extends Controller
{
    public function export(WarehouseViewRequest $request, string $format, WarehouseExportQuery $warehouses, TableExportResponse $export): Response
    {
        return $export->make($request, $format, 'warehouses', ['code', 'name', 'default', 'status'], $warehouses->rows());
    }

    public function template(WarehouseCreateRequest $request): Response
    {
        return Excel::download(new SheetExport(['name'], [['Main warehouse']]), 'acconova-warehouses-import-template.xlsx');
    }

    public function preview(WarehouseImportRequest $request, ImportSheetReader $sheet, WarehouseImportPlanner $planner): JsonResponse
    {
        return response()->json($planner->plan($sheet->rows($request->file('file')))['summary']);
    }

    public function import(WarehouseImportRequest $request, ImportSheetReader $sheet, WarehouseImportPlanner $planner, WarehouseService $warehouses): JsonResponse
    {
        $plan = $planner->plan($sheet->rows($request->file('file')));

        foreach ($plan['create'] as $name) {
            $warehouses->create(['name' => $name]);
        }

        return response()->json(['data' => [
            'created' => count($plan['create']),
            'updated' => 0,
            'skipped' => $plan['summary']['duplicate_rows'] + $plan['summary']['error_rows'],
            'total' => $plan['summary']['total_rows'],
        ]]);
    }
}
