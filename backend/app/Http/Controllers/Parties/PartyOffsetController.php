<?php

namespace App\Http\Controllers\Parties;

use App\Http\Controllers\Controller;
use App\Http\Requests\Parties\PartyOffsetRequest;
use App\Http\Requests\Parties\PreviewPartyOffsetRequest;
use App\Http\Requests\Parties\StorePartyOffsetRequest;
use App\Http\Requests\Parties\VoidPartyOffsetRequest;
use App\Models\PartyAdjustment;
use App\Queries\Parties\PartyOffsetCandidatesQuery;
use App\Services\Parties\PartyOffsetService;
use Illuminate\Http\JsonResponse;

/**
 * Offsets ("مقاصة") of a customer-and-supplier party's open sales invoices against its open purchase invoices.
 */
class PartyOffsetController extends Controller
{
    public function index(PartyOffsetRequest $request, PartyOffsetCandidatesQuery $candidates): JsonResponse
    {
        return response()->json(['data' => $candidates->list()]);
    }

    public function preview(PreviewPartyOffsetRequest $request, int $party, PartyOffsetService $service): JsonResponse
    {
        return response()->json(['data' => $service->plan($request->party(), $request->amount())]);
    }

    public function store(StorePartyOffsetRequest $request, int $party, PartyOffsetService $service): JsonResponse
    {
        $validated = $request->validated();

        $result = $service->apply($request->party(), $request->amount(), $validated['date'] ?? null, (string) ($validated['notes'] ?? ''), (int) $request->user()->id);

        return response()->json(['data' => $result], 201);
    }

    public function void(VoidPartyOffsetRequest $request, string $group, PartyOffsetService $service): JsonResponse
    {
        abort_unless(PartyAdjustment::query()->where('offset_group', $group)->exists(), 404);

        return response()->json(['data' => ['voided' => $service->voidGroup($group, $request->validated('reason'), (int) $request->user()->id)]]);
    }
}
