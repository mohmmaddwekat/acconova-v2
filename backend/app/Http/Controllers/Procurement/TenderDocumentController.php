<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Http\Requests\Procurement\ArchiveTenderDocumentRequest;
use App\Http\Requests\Procurement\StoreTenderDocumentRequest;
use App\Http\Requests\Procurement\TenderPermissionRequest;
use App\Services\Procurement\Tenders\TenderDocuments;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class TenderDocumentController extends Controller
{
    public function index(TenderPermissionRequest $request, int $tender, TenderDocuments $documents): JsonResponse
    {
        return response()->json(['data' => $documents->list($tender)])->header('Cache-Control', 'private, no-store');
    }

    public function store(StoreTenderDocumentRequest $request, int $tender, TenderDocuments $documents): JsonResponse
    {
        return response()->json(['data' => ['id' => $documents->store($request->user(), $tender, $request->file('file'), $request->validated('visibility'))]], 201);
    }

    public function archive(ArchiveTenderDocumentRequest $request, int $tender, int $document, TenderDocuments $documents): JsonResponse
    {
        $documents->archive($request->user(), $tender, $document, $request->validated('reason'));

        return response()->json(['data' => ['id' => $document]]);
    }

    public function download(TenderPermissionRequest $request, int $tender, int $document, TenderDocuments $documents): BinaryFileResponse
    {
        return $documents->download($tender, $document);
    }

    public static function shared(int $organization, int $tender): Builder
    {
        return TenderDocuments::shared($organization, $tender);
    }

    public static function file(?object $record): BinaryFileResponse
    {
        return TenderDocuments::file($record);
    }
}
