<?php

namespace App\Services\AI\Import;

use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Turns an uploaded base64 import file into rows, choosing the extractor by
 * mime type.
 */
class ImportFileRowExtractor
{
    public function __construct(
        private SpreadsheetRowExtractor $spreadsheetExtractor,
        private ImageRowExtractor $imageRowExtractor,
        private PdfRowExtractor $pdfRowExtractor,
    ) {}

    /**
     * Dispatch an uploaded import file to the matching row extractor based
     * on its mime type: `'spreadsheet'` (csv/xlsx/xls/json, purely local
     * parsing), `'image'` (a photo/scan via the vision model), or `'pdf'`
     * (a text-based PDF via a text model). Only the image and PDF paths
     * spend AI tokens worth billing, so the third tuple element is null
     * for every other path.
     *
     * @param  array{data_url:string,name?:string,mime?:string}  $importFile
     * @return array{
     *     0:Collection<int, array<string, mixed>>,
     *     1:string,
     *     2:?array{input_tokens:int, output_tokens:int, total_tokens:int}
     * }
     */
    public function extract(array $importFile): array
    {
        $mime = strtolower(trim((string) ($importFile['mime'] ?? '')));

        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $extracted = $this->imageRowExtractor->extract($importFile);

            return [$extracted['rows'], 'image', $extracted['usage']];
        }

        if ($mime === 'application/pdf') {
            $extracted = $this->extractPdfRows($importFile);

            return [$extracted['rows'], 'pdf', $extracted['usage']];
        }

        if ($mime === 'application/json') {
            return [$this->extractJsonRows($importFile), 'spreadsheet', null];
        }

        return [$this->extractSpreadsheetRows($importFile), 'spreadsheet', null];
    }

    /**
     * `SpreadsheetRowExtractor` reads from a file path, so the base64
     * `data_url` is first decoded to a temporary file. The temp file is
     * given the extension that matches the mime type (rather than relying
     * on the extractor's mime-based fallback) because the extractor always
     * prefers a path's extension over its mime hint, matching how a real
     * upload path would resolve.
     *
     * @param  array{data_url:string,name?:string,mime?:string}  $importFile
     * @return Collection<int, array<string, mixed>>
     */
    private function extractSpreadsheetRows(array $importFile): Collection
    {
        $mime = (string) ($importFile['mime'] ?? '');
        $extension = match ($mime) {
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.ms-excel' => 'xls',
            default => 'csv',
        };

        $path = $this->writeTempFile($importFile, $extension);

        try {
            return $this->spreadsheetExtractor->extract($path, $mime);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * `PdfRowExtractor` reads from a file path, so the base64 `data_url` is
     * first decoded to a temporary file with the `.pdf` extension that
     * `smalot/pdfparser` needs to recognize the file.
     *
     * @param  array{data_url:string,name?:string,mime?:string}  $importFile
     * @return array{
     *     rows: Collection<int, array<string, mixed>>,
     *     usage: array{input_tokens:int, output_tokens:int, total_tokens:int}
     * }
     */
    private function extractPdfRows(array $importFile): array
    {
        $path = $this->writeTempFile($importFile, 'pdf');

        try {
            return $this->pdfRowExtractor->extract($path);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * `tempnam()` creates and reserves a real file at its own generated
     * path (no extension). That reserved file is renamed in place to add the
     * extension, rather than left behind while a second, differently-named
     * file is written, so exactly one file exists on disk at any time and the
     * later `unlink()` cannot miss one.
     *
     * @param  array{data_url:string,name?:string,mime?:string}  $importFile
     */
    private function writeTempFile(array $importFile, string $extension): string
    {
        $reserved = tempnam(sys_get_temp_dir(), 'acconova_import_');
        $path = $reserved.'.'.$extension;
        rename($reserved, $path);

        file_put_contents($path, $this->decodeDataUrl((string) ($importFile['data_url'] ?? '')));

        return $path;
    }

    /**
     * `SpreadsheetRowExtractor` has no JSON support, so a JSON import file
     * is decoded directly here: a top-level array of row objects, or an
     * object with a `data` array of rows.
     *
     * @param  array{data_url:string,name?:string,mime?:string}  $importFile
     * @return Collection<int, array<string, mixed>>
     */
    private function extractJsonRows(array $importFile): Collection
    {
        $decoded = json_decode($this->decodeDataUrl((string) ($importFile['data_url'] ?? '')), true);

        if (is_array($decoded) && isset($decoded['data']) && is_array($decoded['data'])) {
            $decoded = $decoded['data'];
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('The JSON file is not valid.');
        }

        $rows = Collection::make(array_values($decoded))
            ->filter(static fn (mixed $row): bool => is_array($row))
            ->values();

        if ($rows->isEmpty()) {
            throw new RuntimeException('The JSON file is empty or could not be read.');
        }

        return $rows;
    }

    private function decodeDataUrl(string $dataUrl): string
    {
        if (! preg_match('/^data:[^;]+;base64,(.+)$/s', $dataUrl, $matches)) {
            throw new RuntimeException('Invalid file payload.');
        }

        $binary = base64_decode($matches[1], true);

        if ($binary === false || $binary === '') {
            throw new RuntimeException('Invalid file payload.');
        }

        return $binary;
    }
}
