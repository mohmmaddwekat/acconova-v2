<?php

namespace App\Http\Controllers\Parties;

use App\Http\Controllers\Controller;
use App\Http\Requests\Parties\PartySettlementRequest;
use App\Http\Requests\Parties\RequestPartySettlementRequest;
use App\Http\Requests\Parties\ReversePartySettlementRequest;
use App\Http\Requests\Parties\ReviewPartySettlementRequest;
use App\Models\PartySettlement;
use App\Services\Parties\PartySettlementService;
use Illuminate\Http\JsonResponse;

/**
 * Agreed settlements between the customer and supplier sides of one party.
 * Requesting needs both sales and purchases management; approving, rejecting and reversing need finance approval rights.
 */
class PartySettlementController extends Controller
{
    public function index(PartySettlementRequest $request, int $party, PartySettlementService $service): JsonResponse
    {
        return response()->json([
            'data' => PartySettlement::query()->where('party_id', $request->party()->id)->latest('id')->limit(50)->get()
                ->map(fn (PartySettlement $settlement): array => $this->payload($settlement))->values(),
            'meta' => [
                'available' => number_format($service->available($request->party()), 4, '.', ''),
                'auto_netting' => false,
            ],
        ]);
    }

    public function store(RequestPartySettlementRequest $request, int $party, PartySettlementService $service): JsonResponse
    {
        $settlement = $service->request($request->party(), $request->only(['amount', 'settlement_date', 'agreement_reference', 'agreement_date', 'agreement_notes']), $request->user());

        return response()->json(['data' => $this->payload($settlement)], 201);
    }

    public function approve(ReviewPartySettlementRequest $request, int $party, int $settlement, PartySettlementService $service): JsonResponse
    {
        return response()->json(['data' => $this->payload($service->approve($request->settlement(), $request->user()))]);
    }

    public function reject(ReversePartySettlementRequest $request, int $party, int $settlement, PartySettlementService $service): JsonResponse
    {
        return response()->json(['data' => $this->payload($service->reject($request->settlement(), $request->user(), $request->reason()))]);
    }

    public function reverse(ReversePartySettlementRequest $request, int $party, int $settlement, PartySettlementService $service): JsonResponse
    {
        return response()->json(['data' => $this->payload($service->reverse($request->settlement(), $request->user(), $request->reason()))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PartySettlement $settlement): array
    {
        return [
            'id' => $settlement->id,
            'party_id' => $settlement->party_id,
            'amount' => $settlement->amount,
            'currency' => $settlement->currency,
            'settlement_date' => $settlement->settlement_date->toDateString(),
            'agreement_reference' => $settlement->agreement_reference,
            'agreement_date' => $settlement->agreement_date->toDateString(),
            'agreement_notes' => $settlement->agreement_notes,
            'status' => $settlement->status,
            'requested_by' => $settlement->requested_by,
            'approved_by' => $settlement->approved_by,
            'approved_at' => $settlement->approved_at?->toIso8601String(),
            'rejection_reason' => $settlement->rejection_reason,
            'reversal_reason' => $settlement->reversal_reason,
        ];
    }
}
