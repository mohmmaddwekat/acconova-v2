<?php

namespace App\Http\Controllers\Collaboration;

use App\Actions\Collaboration\DeleteRecordAttachment;
use App\Actions\Collaboration\StoreRecordAttachment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Collaboration\ManageRecordCollaborationRequest;
use App\Http\Requests\Collaboration\RecordCollaborationRequest;
use App\Http\Requests\Collaboration\UploadRecordAttachmentRequest;
use App\Queries\Collaboration\RecordCollaborationQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Files attached to a record.
 */
class RecordAttachmentController extends Controller
{
    public function upload(UploadRecordAttachmentRequest $request, StoreRecordAttachment $action): JsonResponse
    {
        $id = $action->execute($request->user(), $request->recordType(), $request->record(), $request->file('file'));

        return response()->json(['id' => $id], 201);
    }

    public function preview(RecordCollaborationRequest $request, RecordCollaborationQuery $query): BinaryFileResponse
    {
        $row = $query->attachment($request->recordType(), (int) $request->record()->getKey(), (int) $request->route('attachment'));

        abort_unless($row, 404);
        abort_unless(Storage::disk($row->disk)->exists($row->path), 404);

        return response()->file(
            Storage::disk($row->disk)->path($row->path),
            [
                'Content-Type' => $row->mime_type ?: 'application/octet-stream',
                'Content-Disposition' => 'inline; filename="'.str_replace('"', '', $row->original_name).'"',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function destroy(ManageRecordCollaborationRequest $request, DeleteRecordAttachment $action): JsonResponse
    {
        $action->execute($request->recordType(), $request->record(), (int) $request->route('attachment'));

        return response()->json(['ok' => true]);
    }
}
