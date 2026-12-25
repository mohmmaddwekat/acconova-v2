<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StaffImportFileRequest;
use App\Http\Requests\Staff\StaffImportRunRequest;
use App\Services\Staff\Import\StaffImporter;
use App\Services\Staff\Import\StaffImportFilters;
use App\Services\Staff\Import\StaffImportNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

class StaffImportController extends Controller
{
    private const MAX_ROWS = 10000;

    public function preview(StaffImportFileRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $token = Str::uuid()->toString().'.'.$extension;
        $directory = app(StaffImporter::class)->directory($request);

        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        app(StaffImportNormalizer::class)->prune($directory);
        $originalName = $file->getClientOriginalName();
        $file->move($directory, $token);
        $path = $directory.DIRECTORY_SEPARATOR.$token;

        try {
            $spreadsheet = IOFactory::load($path);
            $sheets = [];

            foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
                $rows = $sheet->toArray(null, true, true, false);

                if ($rows === []) {
                    continue;
                }

                $headers = app(StaffImportNormalizer::class)->normalizeHeaders(array_shift($rows) ?? []);
                $nonEmpty = array_values(array_filter(
                    $rows,
                    fn (array $row): bool => app(StaffImportNormalizer::class)->rowHasContent($row),
                ));

                $sheets[] = [
                    'name' => $sheet->getTitle(),
                    'headers' => $headers,
                    'sample' => array_map(
                        fn (array $row): array => app(StaffImportNormalizer::class)->associateRow($headers, $row),
                        array_slice($nonEmpty, 0, 8),
                    ),
                    'row_count' => min(self::MAX_ROWS, count($nonEmpty)),
                ];
            }

            abort_if($sheets === [], 422, 'No readable sheets were found in the uploaded file.');

            return response()->json([
                'token' => $token,
                'name' => $originalName,
                'sheets' => $sheets,
            ]);
        } catch (Throwable $exception) {
            @unlink($path);
            throw $exception;
        }
    }

    public function commit(Request $request): JsonResponse
    {
        $data = StaffImportRunRequest::validatedFrom($request);

        $this->authorizeImportType($data['type']);

        $path = app(StaffImporter::class)->directory($request).DIRECTORY_SEPARATOR.$data['token'];
        abort_unless(is_file($path), 404);

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getSheetByName($data['sheet']);
        abort_unless($sheet, 422, 'The selected sheet no longer exists in the uploaded file.');

        $rows = $sheet->toArray(null, true, true, false);
        abort_if(count($rows) > self::MAX_ROWS + 1, 422, 'This import is limited to 10,000 rows per run.');

        $headers = app(StaffImportNormalizer::class)->normalizeHeaders(array_shift($rows) ?? []);
        $records = [];

        foreach ($rows as $row) {
            if (app(StaffImportNormalizer::class)->rowHasContent($row)) {
                $records[] = app(StaffImportNormalizer::class)->associateRow($headers, $row);
            }
        }

        $totalRecords = count($records);
        $records = app(StaffImportFilters::class)->applyFilters($records, $data['filters'] ?? []);
        $filteredOut = $totalRecords - count($records);

        $result = match ($data['type']) {
            'employees' => app(StaffImporter::class)->importEmployees($records, $data),
            'attendance' => app(StaffImporter::class)->importAttendance($request, $records, $data),
            'payroll' => app(StaffImporter::class)->importPayroll($request, $records, $data),
        };

        $result['token'] = $data['token'];
        $result['filtered_out'] = $filteredOut;

        return response()->json($result);
    }

    private function authorizeImportType(string $type): void
    {
        $permission = match ($type) {
            'employees' => 'staff.manage',
            'attendance' => 'staff.attendance',
            'payroll' => 'staff.pay',
        };

        abort_unless(StaffController::allowed($permission), 403);
    }
}
