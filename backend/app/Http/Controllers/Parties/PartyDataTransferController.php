<?php

namespace App\Http\Controllers\Parties;

use App\Actions\Parties\ImportPartiesFromSpreadsheet;
use App\Exports\PartiesExport;
use App\Exports\PartyImportTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\ExportPartyRequest;
use App\Http\Requests\PartyImportRequest;
use App\Imports\PartyWorkbookRows;
use App\Models\Party;
use App\Queries\Parties\PartyIndexQuery;
use App\Services\Exports\RegisterExportResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class PartyDataTransferController extends Controller
{
    /**
     * Export every party matching the filters. Paging is ignored: exports cover the whole filtered set.
     */
    public function export(ExportPartyRequest $request, PartyIndexQuery $parties, RegisterExportResponse $export, string $format): Response
    {
        $rows = $parties->all($request->validated());

        return $export->make($request, $format, 'parties', fn (string $locale) => new PartiesExport($rows, $locale), 'exports.parties', $rows);
    }

    /**
     * The stable workbook template for bulk party migrations.
     */
    public function template(Request $request): Response
    {
        abort_unless($request->user()?->can('create', Party::class), 403);

        return Excel::download(new PartyImportTemplateExport, 'acconova-parties-import-template.xlsx');
    }

    /**
     * Analyze an uploaded workbook without changing anything.
     */
    public function previewImport(PartyImportRequest $request, ImportPartiesFromSpreadsheet $importParties): JsonResponse
    {
        return response()->json($importParties->preview($this->rows($request), $request->validated('duplicate_mode')));
    }

    public function import(PartyImportRequest $request, ImportPartiesFromSpreadsheet $importParties): JsonResponse
    {
        return response()->json(['data' => $importParties->execute($this->rows($request), $request->validated('duplicate_mode'))]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(PartyImportRequest $request): Collection
    {
        $reader = new PartyWorkbookRows;
        Excel::import($reader, $request->file('file'));

        return $reader->rows;
    }
}
