<?php

namespace App\Http\Controllers\Inventory;

use App\Exports\SheetExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\DataTransfer\ProductionRunImportRequest;
use App\Http\Requests\Inventory\DataTransfer\ProductionRunManageRequest;
use App\Http\Requests\Inventory\DataTransfer\ProductionRunViewRequest;
use App\Queries\Production\ProductionRunExportQuery;
use App\Services\Exports\TableExportResponse;
use App\Services\Inventory\ImportSheetReader;
use App\Services\Inventory\ProductionRunImportPlanner;
use App\Services\Production\ProductionRunService;
use Illuminate\Http\JsonResponse;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * Export, import template, preview and import for production runs. Imported runs
 * are saved as drafts only: nothing moves stock until someone posts them.
 */
class ProductionRunDataTransferController extends Controller
{
    private const HEADINGS = [
        'run_ref', 'date', 'note', 'output_sku', 'output_warehouse', 'output_quantity',
        'material_sku', 'material_warehouse', 'material_quantity',
    ];

    private const EXPORT_HEADINGS = [
        'run_ref', 'date', 'status', 'note', 'output_sku', 'output_name', 'output_warehouse', 'output_quantity',
        'material_sku', 'material_name', 'material_warehouse', 'material_quantity',
    ];

    public function export(ProductionRunViewRequest $request, string $format, ProductionRunExportQuery $runs, TableExportResponse $export): Response
    {
        return $export->make($request, $format, 'production', self::EXPORT_HEADINGS, $runs->rows());
    }

    public function template(ProductionRunManageRequest $request): Response
    {
        return Excel::download(new SheetExport(self::HEADINGS, [
            ['RUN-1', now()->toDateString(), 'Morning batch', 'FINISHED-SKU', 'Main warehouse', '10', 'RAW-SKU-1', 'Main warehouse', '25'],
            ['RUN-1', now()->toDateString(), 'Morning batch', 'FINISHED-SKU', 'Main warehouse', '10', 'RAW-SKU-2', 'Main warehouse', '4'],
        ]), 'acconova-production-import-template.xlsx');
    }

    public function preview(ProductionRunImportRequest $request, ImportSheetReader $sheet, ProductionRunImportPlanner $planner): JsonResponse
    {
        return response()->json($planner->plan($sheet->rows($request->file('file')))['summary']);
    }

    public function import(ProductionRunImportRequest $request, ImportSheetReader $sheet, ProductionRunImportPlanner $planner, ProductionRunService $runs): JsonResponse
    {
        $plan = $planner->plan($sheet->rows($request->file('file')));

        foreach ($plan['create'] as $payload) {
            $runs->createDraft($payload, (int) $request->user()->id);
        }

        return response()->json(['data' => [
            'created' => count($plan['create']),
            'updated' => 0,
            'skipped' => $plan['summary']['duplicate_rows'] + $plan['summary']['error_rows'],
            'total' => $plan['summary']['total_rows'],
        ]]);
    }
}
