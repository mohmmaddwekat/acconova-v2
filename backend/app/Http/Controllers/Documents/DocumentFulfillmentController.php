<?php

namespace App\Http\Controllers\Documents;

use App\Actions\Documents\DeleteDocumentFulfillment;
use App\Actions\Documents\RecordDocumentFulfillment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\DocumentFulfillmentRequest;
use App\Http\Requests\Documents\ManageDocumentFulfillmentRequest;
use App\Http\Requests\Documents\RecordFulfillmentRequest;
use App\Http\Resources\DocumentFulfillmentResource;
use App\Models\FinancialDocument;
use App\Queries\Documents\DocumentFulfillmentQuery;
use Illuminate\Http\JsonResponse;

/**
 * Delivery (sales) and receipt (purchases) tracking on issued invoices.
 */
class DocumentFulfillmentController extends Controller
{
    public function index(DocumentFulfillmentRequest $request, string $document, DocumentFulfillmentQuery $query): DocumentFulfillmentResource
    {
        return $this->summary($request->document(), $query);
    }

    public function store(
        RecordFulfillmentRequest $request,
        string $document,
        RecordDocumentFulfillment $action,
        DocumentFulfillmentQuery $query,
    ): JsonResponse {
        $action->execute($request->document(), $request->user(), $request->validated());

        return $this->summary($request->document(), $query)->response()->setStatusCode(201);
    }

    public function destroy(
        ManageDocumentFulfillmentRequest $request,
        string $document,
        string $fulfillment,
        DeleteDocumentFulfillment $action,
    ): JsonResponse {
        $action->execute($request->document(), (int) $fulfillment);

        return response()->json(['ok' => true]);
    }

    private function summary(FinancialDocument $document, DocumentFulfillmentQuery $query): DocumentFulfillmentResource
    {
        return new DocumentFulfillmentResource($document, $query->eventsByLine($document));
    }
}
