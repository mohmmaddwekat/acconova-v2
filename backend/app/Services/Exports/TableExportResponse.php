<?php

namespace App\Services\Exports;

use App\Exports\SheetExport;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Maatwebsite\Excel\Facades\Excel;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\Response;

/**
 * A table delivered as an Excel file, a PDF, or a printable page.
 */
class TableExportResponse
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * @param  string  $format  xlsx, pdf or print; anything else is a 404
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows
     */
    public function make(Request $request, string $format, string $name, array $headings, array $rows): Response
    {
        abort_unless(in_array($format, ['xlsx', 'pdf', 'print'], true), 404);

        $filename = 'acconova-'.$name.'-'.now()->format('Y-m-d').'.';

        if ($format === 'xlsx') {
            return Excel::download(new SheetExport($headings, $rows), $filename.'xlsx');
        }

        $locale = in_array($request->query('locale'), ['ar', 'en'], true) ? (string) $request->query('locale') : 'en';
        $html = view('exports.table', [
            'title' => ucfirst($name), 'headings' => $headings, 'rows' => $rows, 'locale' => $locale, 'rtl' => $locale === 'ar',
            'organizationName' => $this->tenant->organization()->name,
            'generatedAt' => now()->format('Y-m-d H:i'), 'autoPrint' => $format === 'print',
        ])->render();

        if ($format === 'print') {
            return response($html);
        }

        $directory = storage_path('app/mpdf');
        File::ensureDirectoryExists($directory);
        $pdf = new Mpdf(['mode' => 'utf-8', 'format' => 'A4-L', 'tempDir' => $directory, 'default_font' => 'dejavusans', 'autoScriptToLang' => true, 'autoLangToFont' => true]);
        $pdf->WriteHTML($html);

        return response($pdf->Output('', Destination::STRING_RETURN), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'pdf"',
        ]);
    }
}
