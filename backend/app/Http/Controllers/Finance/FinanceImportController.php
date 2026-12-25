<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Finance\CommitFinanceImport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Import\CommitFinanceImportRequest;
use App\Http\Requests\Finance\Import\FinanceImportTemplateRequest;
use App\Http\Requests\Finance\PreviewFinanceImportRequest;
use App\Services\Finance\Import\FinanceImportSheet;
use App\Services\Finance\Import\FinanceImportTemplate;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Importing historical invoices and cash movements from a spreadsheet.
 */
class FinanceImportController extends Controller
{
    public function template(FinanceImportTemplateRequest $request, FinanceImportTemplate $template, string $type): StreamedResponse
    {
        return $template->download($type);
    }

    public function preview(PreviewFinanceImportRequest $request, FinanceImportSheet $sheet): JsonResponse
    {
        $type = $request->validated('type');
        $file = $request->file('file');
        $rows = $sheet->readRows($file->getRealPath(), strtolower($file->getClientOriginalExtension()));
        $headers = array_keys($rows[0] ?? []);
        [$required] = $sheet->requiredColumns($type);
        $missing = array_values(array_diff($required, $headers));

        return response()->json([
            'type' => $type,
            'name' => $file->getClientOriginalName(),
            'row_count' => count($rows),
            'headers' => $headers,
            'sample' => array_slice($rows, 0, 8),
            'missing_required' => $missing,
            'ready' => $missing === [] && $rows !== [],
        ]);
    }

    public function commit(CommitFinanceImportRequest $request, CommitFinanceImport $action): JsonResponse
    {
        $type = $request->validated('type');
        $file = $request->file('file');

        return response()->json([
            'type' => $type,
            ...$action->execute($request->user(), $type, $file->getRealPath(), strtolower($file->getClientOriginalExtension())),
        ]);
    }
}
