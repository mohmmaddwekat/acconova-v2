<?php

namespace App\Http\Controllers;

use App\Http\Requests\RunImportSourceRequest;
use App\Services\Imports\ImportSourceDownloader;
use Symfony\Component\HttpFoundation\Response;

class ImportSourceController extends Controller
{
    /**
     * Resolve a public Google Sheets / Drive share link into a normal import file.
     */
    public function __invoke(RunImportSourceRequest $request, ImportSourceDownloader $downloader): Response
    {
        return $downloader->download($request->validated());
    }
}
