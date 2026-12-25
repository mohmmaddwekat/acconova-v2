<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Finance\ApplyAutoAllocation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Allocation\ApplyAutoAllocationRequest;
use App\Http\Requests\Finance\Allocation\IndexAutoAllocationRequest;
use App\Http\Requests\Finance\Allocation\PreviewAutoAllocationRequest;
use App\Services\Finance\AutoAllocationService;
use Illuminate\Http\JsonResponse;

/**
 * Matching cash movements to open invoices automatically.
 */
class AutoAllocationController extends Controller
{
    public function index(IndexAutoAllocationRequest $request, AutoAllocationService $service): JsonResponse
    {
        return response()->json(['data' => $service->movementRows($request->validated('kind'))]);
    }

    public function preview(PreviewAutoAllocationRequest $request, AutoAllocationService $service): JsonResponse
    {
        $data = $request->validated();

        return response()->json([
            'data' => $service->plan($data['movement_ids'] ?? null, $data['kind'] ?? null, (bool) ($data['continue_newer'] ?? false)),
        ]);
    }

    public function apply(ApplyAutoAllocationRequest $request, ApplyAutoAllocation $action): JsonResponse
    {
        return response()->json(['data' => $action->execute($request->user(), $request->validated())]);
    }
}
