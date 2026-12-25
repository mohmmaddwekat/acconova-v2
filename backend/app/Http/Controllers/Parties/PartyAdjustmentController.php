<?php

namespace App\Http\Controllers\Parties;

use App\Http\Controllers\Controller;
use App\Http\Requests\Parties\StorePartyAdjustmentRequest;
use App\Http\Requests\Parties\UpdatePartyAdjustmentRequest;
use App\Http\Requests\Parties\VoidPartyAdjustmentRequest;
use App\Models\PartyAdjustment;
use App\Services\Parties\PartyAdjustmentGuard;
use App\Services\Parties\PartyAdjustmentService;
use App\Services\Parties\PartyOffsetService;
use Illuminate\Http\JsonResponse;

/**
 * Balance difference entries ("قيد فروقات") on one party account.
 */
class PartyAdjustmentController extends Controller
{
    public function store(StorePartyAdjustmentRequest $request, int $party, PartyAdjustmentService $service, PartyAdjustmentGuard $guard): JsonResponse
    {
        $validated = $request->validated();
        $side = $guard->resolveSide($request->party(), $validated);
        $guard->authorizeSide($request->user(), $side);

        $adjustment = $service->create($request->party(), [...$validated, 'side' => $side], (int) $request->user()->id);

        return response()->json(['data' => $this->payload($adjustment)], 201);
    }

    public function update(UpdatePartyAdjustmentRequest $request, int $party, int $adjustment, PartyAdjustmentService $service): JsonResponse
    {
        return response()->json(['data' => $this->payload($service->update($request->adjustment(), $request->validated(), (int) $request->user()->id))]);
    }

    public function void(VoidPartyAdjustmentRequest $request, int $party, int $adjustment, PartyAdjustmentService $service, PartyAdjustmentGuard $guard, PartyOffsetService $offsets): JsonResponse
    {
        $record = $request->adjustment();
        $reason = $request->validated('reason');

        if ($record->offset_group) {
            $guard->authorizeOffsetVoid($request->user());
            $offsets->voidGroup($record->offset_group, $reason, (int) $request->user()->id);

            return response()->json(['data' => $this->payload($record->refresh())]);
        }

        return response()->json(['data' => $this->payload($service->void($record, $reason, (int) $request->user()->id))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PartyAdjustment $adjustment): array
    {
        return [
            'id' => $adjustment->id,
            'party_id' => $adjustment->party_id,
            'financial_document_id' => $adjustment->financial_document_id,
            'number' => $adjustment->number,
            'side' => $adjustment->side,
            'direction' => $adjustment->direction,
            'amount' => $adjustment->amount,
            'currency' => $adjustment->currency,
            'adjustment_date' => $adjustment->adjustment_date->toDateString(),
            'reason' => $adjustment->reason,
            'notes' => $adjustment->notes,
            'status' => $adjustment->status,
            'void_reason' => $adjustment->void_reason,
        ];
    }
}
