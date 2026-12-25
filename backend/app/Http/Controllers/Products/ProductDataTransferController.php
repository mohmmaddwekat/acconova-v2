<?php

namespace App\Http\Controllers\Products;

use App\Actions\Products\ImportProductsFromSpreadsheet;
use App\Exports\ProductImportTemplateExport;
use App\Exports\ProductsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\ExportProductRequest;
use App\Http\Requests\ProductImportRequest;
use App\Imports\ProductWorkbookRows;
use App\Models\Product;
use App\Queries\Products\ProductIndexQuery;
use App\Services\Exports\RegisterExportResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class ProductDataTransferController extends Controller
{
    /**
     * Export every product matching the filters. Paging is ignored: exports cover the whole filtered catalog.
     */
    public function export(ExportProductRequest $request, ProductIndexQuery $products, RegisterExportResponse $export, string $format): Response
    {
        $rows = $products->all($request->validated());

        return $export->make($request, $format, 'products', fn (string $locale) => new ProductsExport($rows, $locale), 'exports.products', $rows);
    }

    public function template(Request $request): Response
    {
        abort_unless($request->user()?->can('create', Product::class), 403);

        return Excel::download(new ProductImportTemplateExport, 'acconova-products-import-template.xlsx');
    }

    /**
     * Analyze an uploaded workbook without changing anything.
     */
    public function previewImport(ProductImportRequest $request, ImportProductsFromSpreadsheet $importProducts): JsonResponse
    {
        return response()->json($importProducts->preview($this->rows($request), $request->validated('duplicate_mode')));
    }

    public function import(ProductImportRequest $request, ImportProductsFromSpreadsheet $importProducts): JsonResponse
    {
        return response()->json(['data' => $importProducts->execute($this->rows($request), $request->validated('duplicate_mode'))]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(ProductImportRequest $request): Collection
    {
        $reader = new ProductWorkbookRows;
        Excel::import($reader, $request->file('file'));

        return $reader->rows;
    }
}
