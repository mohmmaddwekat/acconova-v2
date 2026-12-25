<?php

namespace App\Services\Reports;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Builds a UTF-8 CSV download whose cells cannot be run as spreadsheet formulas.
 */
class ReportCsv
{
    /**
     * @param  list<string>  $header
     * @param  iterable<list<mixed>>  $rows
     */
    public static function download(string $filename, array $header, iterable $rows): StreamedResponse
    {
        $stream = tmpfile();
        abort_unless($stream, 503);
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $header, ',', '"', '');
        $safe = fn ($value) => is_string($value) && preg_match('/^[\s\x00-\x20]*[=+\-@]/u', $value) ? "'".$value : $value;
        foreach ($rows as $row) {
            fputcsv($stream, array_map($safe, $row), ',', '"', '');
        }
        rewind($stream);

        return response()->streamDownload(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
