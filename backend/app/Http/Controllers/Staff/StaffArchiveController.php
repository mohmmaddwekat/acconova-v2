<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Staff\PermanentlyDeleteStaffMember;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\DestroyPermanentlyStaffArchiveRequest;
use App\Http\Requests\Staff\RestoreStaffRequest;
use App\Http\Requests\Staff\ViewStaffArchiveRequest;
use App\Queries\Staff\StaffArchiveQuery;
use Illuminate\Http\JsonResponse;

/**
 * The staff archive: employees that were archived (hidden from the lists), which can be brought back or deleted
 * for good together with everything recorded for them.
 */
class StaffArchiveController extends Controller
{
    public function index(ViewStaffArchiveRequest $request, StaffArchiveQuery $archive): JsonResponse
    {
        return response()->json(['data' => $archive->members()]);
    }

    public function restore(RestoreStaffRequest $request, string $staff): JsonResponse
    {
        $request->member()->restore();

        return response()->json(['saved' => true]);
    }

    public function destroyPermanently(DestroyPermanentlyStaffArchiveRequest $request, string $staff, PermanentlyDeleteStaffMember $delete): JsonResponse
    {
        $delete->execute($staff, $request->validated('reason'), auth()->id());

        return response()->json(['saved' => true]);
    }
}
