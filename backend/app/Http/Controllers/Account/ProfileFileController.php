<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\UpdateProfileFile;
use App\Actions\Account\UploadProfileFile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdateFileProfileCenterRequest;
use App\Http\Requests\Account\UploadProfileCenterRequest;
use App\Http\Resources\ProfileFileResource;
use App\Queries\Account\ProfileFileQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileFileController extends Controller
{
    public function store(UploadProfileCenterRequest $request, UploadProfileFile $action): JsonResponse
    {
        $file = $action->execute($request->user(), $request->file('file'), $request->validated('category'));

        return (new ProfileFileResource($file))->response()->setStatusCode(201);
    }

    public function update(
        UpdateFileProfileCenterRequest $request,
        int $file,
        ProfileFileQuery $query,
        UpdateProfileFile $action,
    ): ProfileFileResource {
        $record = $query->findOwned($request->user(), $file);

        return new ProfileFileResource($action->execute($record, $request->validated()));
    }

    public function download(Request $request, int $file, ProfileFileQuery $query): StreamedResponse
    {
        $record = $query->findOwned($request->user(), $file);
        abort_unless(Storage::disk('local')->exists($record->path), 404);

        return Storage::disk('local')->download($record->path, $record->name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
