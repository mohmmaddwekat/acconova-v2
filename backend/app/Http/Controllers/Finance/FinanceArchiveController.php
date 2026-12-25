<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Archive\FinanceArchiveSettingsRequest;
use App\Http\Requests\Finance\Archive\IndexFinanceArchiveRequest;
use App\Http\Requests\Finance\DestroyFinanceArchiveRequest;
use App\Queries\Finance\FinanceArchiveQuery;
use App\Services\Finance\FinanceArchiveService;
use Illuminate\Http\JsonResponse;

class FinanceArchiveController extends Controller
{
    /**
     * List archived invoices and cash movements the viewer may see.
     */
    public function index(IndexFinanceArchiveRequest $request, FinanceArchiveQuery $query, FinanceArchiveService $archive): JsonResponse
    {
        $visible = $query->visibleTo($request->canSales(), $request->canPurchases(), $request->canCash());

        return response()->json([
            'data' => $visible,
            'auto_purge' => $archive->autoPurgeEnabled(),
            'can_delete' => $request->canDelete($visible['adjustments']),
        ]);
    }

    /**
     * Permanently delete the selected archived records.
     */
    public function destroy(DestroyFinanceArchiveRequest $request, FinanceArchiveService $archive): JsonResponse
    {
        $deleted = $archive->delete(
            $request->ids('documents'),
            $request->ids('movements'),
            $request->user()->id,
            $request->ids('adjustments'),
        );

        return response()->json(['data' => $deleted]);
    }

    /**
     * Turn the monthly automatic clean-up of the archive on or off.
     */
    public function settings(FinanceArchiveSettingsRequest $request, FinanceArchiveService $archive): JsonResponse
    {
        $archive->setAutoPurge((bool) $request->validated('auto_purge'));

        return response()->json(['auto_purge' => $archive->autoPurgeEnabled()]);
    }
}
