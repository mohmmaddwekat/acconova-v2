<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Finance\ApplyDocumentCredit;
use App\Actions\Finance\IssueFinanceDocument;
use App\Actions\Finance\SaveFinanceDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\Document\ApplyCreditRequest;
use App\Http\Requests\Finance\Document\AvailableCreditsRequest;
use App\Http\Requests\Finance\Document\CorrectFinanceDocumentRequest;
use App\Http\Requests\Finance\Document\FinanceDocumentRecordRequest;
use App\Http\Requests\Finance\Document\IssueFinanceDocumentRequest;
use App\Http\Requests\Finance\Document\ManageFinanceDocumentRequest;
use App\Http\Requests\Finance\Document\MergeSameDayDocumentRequest;
use App\Http\Requests\Finance\Document\StoreFinanceDocumentRequest;
use App\Http\Requests\Finance\Document\UpdateFinanceDocumentRequest;
use App\Http\Requests\Finance\IndexFinanceDocumentRequest;
use App\Http\Resources\AvailableCreditResource;
use App\Http\Resources\FinanceAuditEventResource;
use App\Http\Resources\FinanceDocumentDetailResource;
use App\Http\Resources\FinanceDocumentRowResource;
use App\Queries\Finance\FinanceAuditTrailQuery;
use App\Queries\Finance\FinanceDocumentQuery;
use App\Services\Finance\FinanceDocumentPayload;
use App\Services\Finance\FinanceDocumentService;
use App\Services\Finance\FinanceDocumentSummary;
use App\Services\Finance\SameDayInvoiceMergeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class FinanceDocumentController extends Controller
{
    public function index(IndexFinanceDocumentRequest $request, FinanceDocumentQuery $documents, FinanceDocumentSummary $summary): JsonResponse
    {
        $data = $request->validated();
        $filtered = $documents->filtered($data, [
            'misc' => $request->boolean('misc'),
            'exclude_drafts' => $request->boolean('exclude_drafts'),
            'overdue_only' => $request->boolean('overdue_only'),
            'open_only' => $request->boolean('open_only'),
        ]);
        $rows = $documents->summaryRows($filtered);
        $paginator = $filtered->paginate($data['per_page'] ?? 20);

        return response()->json([
            'data' => FinanceDocumentRowResource::collection(collect($paginator->items()))->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'summary' => $summary->from($rows),
        ]);
    }

    public function show(FinanceDocumentRecordRequest $request, FinanceDocumentQuery $documents, FinanceAuditTrailQuery $audit): FinanceDocumentDetailResource
    {
        $document = $documents->loadDetail($request->document());

        return (new FinanceDocumentDetailResource($document))->additional([
            'audit' => FinanceAuditEventResource::collection($audit->for('FinancialDocument', $document->id))->resolve($request),
        ]);
    }

    public function warnings(FinanceDocumentRecordRequest $request, FinanceDocumentService $service): JsonResponse
    {
        return response()->json(['data' => $service->warnings($request->document())]);
    }

    public function availableCredits(AvailableCreditsRequest $request, FinanceDocumentQuery $documents): AnonymousResourceCollection
    {
        return AvailableCreditResource::collection($documents->availableCredits($request->document()));
    }

    public function applyCredit(ApplyCreditRequest $request, ApplyDocumentCredit $action): FinanceDocumentDetailResource
    {
        $data = $request->validated();

        return new FinanceDocumentDetailResource(
            $action->execute($request->document(), $request->user(), (int) $data['movement_id'], (string) $data['amount']),
        );
    }

    public function store(StoreFinanceDocumentRequest $request, FinanceDocumentPayload $payload, SaveFinanceDocument $action): JsonResponse
    {
        $document = $action->create($request->user(), $payload->build($request->user(), $request->validated()));

        return (new FinanceDocumentDetailResource($document))->response()->setStatusCode(201);
    }

    /**
     * A new invoice for a party that already has one on the same day is added to
     * that invoice. Returns merged=false when there is nothing to merge into.
     */
    public function mergeSameDay(MergeSameDayDocumentRequest $request, FinanceDocumentPayload $payload, SameDayInvoiceMergeService $merger): JsonResponse
    {
        $data = $payload->build($request->user(), $request->validated());
        $existing = $merger->find($data['kind'], (int) $data['party_id'], (string) $data['issue_date']);

        if (! $existing) {
            return response()->json(['data' => ['merged' => false]]);
        }

        $document = $merger->merge(
            $existing,
            $data['lines'],
            (string) ($data['document_discount_type'] ?? 'percent'),
            (float) ($data['document_discount_value'] ?? 0),
            $data['external_number'] ?? null,
            (int) $request->user()->id,
        );

        return response()->json(['data' => [
            'merged' => true,
            'document' => (new FinanceDocumentDetailResource($document))->resolve($request),
        ]]);
    }

    public function update(UpdateFinanceDocumentRequest $request, FinanceDocumentPayload $payload, SaveFinanceDocument $action): FinanceDocumentDetailResource
    {
        $document = $request->document();
        $data = $payload->build($request->user(), $request->validated(), $document->kind);

        return new FinanceDocumentDetailResource($action->update($request->user(), $document, $data));
    }

    public function destroy(ManageFinanceDocumentRequest $request, FinanceDocumentService $service): Response
    {
        $service->deleteDocument($request->document(), $request->user()->id);

        return response()->noContent();
    }

    public function issue(IssueFinanceDocumentRequest $request, IssueFinanceDocument $action): FinanceDocumentDetailResource
    {
        return new FinanceDocumentDetailResource(
            $action->execute($request->document(), $request->user(), (bool) $request->validated('acknowledge_warnings', false)),
        );
    }

    public function correct(CorrectFinanceDocumentRequest $request, FinanceDocumentService $service): JsonResponse
    {
        $replacement = $service->startCorrection($request->document(), $request->validated('reason'), $request->user()->id);

        return (new FinanceDocumentDetailResource($replacement))->response()->setStatusCode(201);
    }

    public function void(CorrectFinanceDocumentRequest $request, FinanceDocumentService $service): FinanceDocumentDetailResource
    {
        return new FinanceDocumentDetailResource(
            $service->void($request->document(), $request->validated('reason'), $request->user()->id),
        );
    }
}
