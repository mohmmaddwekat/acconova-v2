<?php

namespace App\Services\Exports;

use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Maatwebsite\Excel\Facades\Excel;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\Response;

/**
 * A register (parties, products) delivered as an Excel file, a PDF, or a printable page in the viewer's language.
 */
class RegisterExportResponse
{
    private const RTL_LOCALES = ['ar', 'fa', 'he', 'ur'];

    public function __construct(private TenantContext $tenant) {}

    /**
     * @param  string  $format  xlsx, pdf or print; anything else is a 404
     * @param  string  $name  file name part and plural of the view data key, e.g. parties
     * @param  callable(string): object  $excel  builds the Excel export for a locale
     * @param  string  $view  the Blade view used for PDF and print
     */
    public function make(Request $request, string $format, string $name, callable $excel, string $view, mixed $rows): Response
    {
        abort_unless(in_array($format, ['xlsx', 'pdf', 'print'], true), 404);

        $locale = $this->locale($request);

        if ($format === 'xlsx') {
            return Excel::download($excel($locale), $this->filename($name, 'xlsx'));
        }

        $html = view($view, [
            $name => $rows,
            'locale' => $locale,
            'rtl' => in_array($locale, self::RTL_LOCALES, true),
            'organizationName' => $this->tenant->organization()->name,
            'generatedAt' => now()->format('Y-m-d H:i'),
            'autoPrint' => $format === 'print',
        ])->render();

        if ($format === 'print') {
            return response($html);
        }

        $directory = storage_path('app/mpdf');
        File::ensureDirectoryExists($directory);

        // UTF-8 mode plus script/language detection keeps Arabic and other Unicode scripts readable.
        $pdf = new Mpdf(['mode' => 'utf-8', 'format' => 'A4-L', 'tempDir' => $directory, 'default_font' => 'dejavusans', 'autoScriptToLang' => true, 'autoLangToFont' => true]);
        $pdf->WriteHTML($html);

        return response($pdf->Output('', Destination::STRING_RETURN), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($name, 'pdf').'"',
        ]);
    }

    private function locale(Request $request): string
    {
        $locale = strtolower(str_replace('_', '-', (string) ($request->input('locale') ?: app()->getLocale())));

        return explode('-', $locale)[0];
    }

    private function filename(string $name, string $extension): string
    {
        return sprintf('acconova-%s-%s.%s', $name, now()->format('Y-m-d-His'), $extension);
    }
}
