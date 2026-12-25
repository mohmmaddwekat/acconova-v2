<?php

namespace App\Services\Inventory;

use App\Imports\ProductWorkbookRows;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;

class ImportSheetReader
{
    /**
     * The data rows of an uploaded spreadsheet, keyed by its column headings.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(UploadedFile $file): Collection
    {
        $reader = new ProductWorkbookRows;
        Excel::import($reader, $file);

        return $reader->rows;
    }
}
