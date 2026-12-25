<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Finance\PostCashMovement;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Cash\CashDuplicateCheckRequest;
use App\Http\Requests\Finance\Cash\CashMovementReasonRequest;
use App\Http\Requests\Finance\Cash\CashMovementViewRequest;
use App\Http\Requests\Finance\Cash\ChequesOnHandRequest;
use App\Http\Requests\Finance\Cash\IndexCashMovementRequest;
use App\Http\Requests\Finance\Cash\PostCashMovementRequest;
use App\Http\Requests\Finance\Cash\StoreCashMovementRequest;
use App\Http\Requests\Finance\Cash\UpdateCashMovementRequest;
use App\Http\Requests\Finance\Cash\UpdateCheckStatusRequest;
use App\Http\Resources\CashMovementDetailResource;
use App\Http\Resources\CashMovementRowResource;
use App\Http\Resources\FinanceAuditEventResource;
use App\Models\CashMovement;
use App\Queries\Finance\CashMovementQuery;
use App\Queries\Finance\FinanceAuditTrailQuery;
use App\Services\Finance\CashMovementPayload;
use App\Services\Finance\CashMovementService;
use App\Services\Finance\CashMovementSummary;
use Illuminate\Http\JsonResponse;

class CashMovementController extends Controller
{
    public function index(
        IndexCashMovementRequest $request,
        CashMovementQuery $movements,
        CashMovementSummary $summary,
    ): JsonResponse {
        $data = $request->validated();
        $filtered = $movements->filtered($data, $request->boolean('misc'));
        $groups = $movements->summaryGroups($filtered);
        $paginator = $movements->pageQuery($filtered, $data)->paginate($data['per_page'] ?? 20);

        return response()->json([
            'data' => CashMovementRowResource::collection(collect($paginator->items()))->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'summary' => $summary->from($groups),
        ]);
    }

    public function show(CashMovementViewRequest $request, string $movement, FinanceAuditTrailQuery $audit): CashMovementDetailResource
    {
        $movement = CashMovement::query()->findOrFail($movement);
        $movement->load(['party.roles', 'governmentObligation.taxRule', 'department', 'allocations.document.party']);

        return (new CashMovementDetailResource($movement))->additional([
            'audit' => FinanceAuditEventResource::collection($audit->for('CashMovement', $movement->id))->resolve($request),
        ]);
    }

    /**
     * Received cheques still on hand, offered when paying by endorsing a cheque.
     */
    public function chequesOnHand(ChequesOnHandRequest $request, CashMovementService $service): JsonResponse
    {
        return response()->json([
            'data' => $service->chequesOnHand($request->validated('exclude_id'))
                ->map(fn (CashMovement $movement): array => [
                    'id' => $movement->id,
                    'number' => $movement->number,
                    'amount' => $movement->amount,
                    'currency' => $movement->currency,
                    'check_number' => $movement->check_number,
                    'check_bank' => $movement->check_bank,
                    'check_due_date' => $movement->check_due_date?->format('Y-m-d'),
                    'party_name' => $movement->party?->company_name ?: $movement->party?->name,
                ])
                ->values(),
        ]);
    }

    public function duplicateCheck(CashDuplicateCheckRequest $request, CashMovementQuery $movements): JsonResponse
    {
        $data = $request->validated();

        return response()->json([
            'data' => $movements->similarToInput($data)
                ->map(fn (CashMovement $movement): array => [
                    'id' => $movement->id,
                    'number' => $movement->number,
                    'status' => $movement->status,
                    'movement_date' => $movement->movement_date?->format('Y-m-d'),
                    'amount' => $movement->amount,
                    'method' => $movement->method,
                    'reference' => $movement->reference,
                    'party_id' => $movement->party_id,
                    'same_method' => $movement->method === $data['method'],
                    'same_reference' => ! empty($data['reference']) && $movement->reference === $data['reference'],
                ])
                ->values(),
        ]);
    }

    public function store(StoreCashMovementRequest $request, CashMovementPayload $payload, CashMovementService $service): JsonResponse
    {
        $movement = $service->createDraft($payload->build($request->user(), $request->validated()), $request->user()->id);

        return (new CashMovementDetailResource($movement))->response()->setStatusCode(201);
    }

    public function update(UpdateCashMovementRequest $request, CashMovementPayload $payload, CashMovementService $service): CashMovementDetailResource
    {
        $movement = $request->movement();
        $data = $payload->build($request->user(), $request->validated(), $movement->direction, $movement->method);

        return new CashMovementDetailResource($service->updateDraft($movement, $data, $request->user()->id));
    }

    public function post(PostCashMovementRequest $request, PostCashMovement $action): CashMovementDetailResource
    {
        return new CashMovementDetailResource(
            $action->execute($request->movement(), $request->user(), (bool) $request->validated('acknowledge_duplicate', false)),
        );
    }

    public function reverse(CashMovementReasonRequest $request, string $movement, CashMovementService $service): JsonResponse
    {
        $reversal = $service->reverse(CashMovement::query()->findOrFail($movement), $request->validated('reason'), $request->user()->id);

        return (new CashMovementDetailResource($reversal))->response()->setStatusCode(201);
    }

    public function correct(CashMovementReasonRequest $request, string $movement, CashMovementService $service): JsonResponse
    {
        $replacement = $service->startCorrection(CashMovement::query()->findOrFail($movement), $request->validated('reason'), $request->user()->id);

        return (new CashMovementDetailResource($replacement))->response()->setStatusCode(201);
    }

    public function checkStatus(UpdateCheckStatusRequest $request, string $movement, CashMovementService $service): CashMovementDetailResource
    {
        $updated = $service->updateCheckStatus(CashMovement::query()->findOrFail($movement), $request->validated('status'), $request->user()->id);

        return new CashMovementDetailResource($updated);
    }
}
