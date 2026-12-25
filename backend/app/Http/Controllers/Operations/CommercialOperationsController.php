<?php

namespace App\Http\Controllers\Operations;

use App\Actions\Operations\OpenWarrantyClaim;
use App\Actions\Operations\PrepareReceiptAllocation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operations\OpenWarrantyClaimRequest;
use App\Http\Requests\Operations\PrepareReceiptAllocationRequest;
use App\Services\Finance\FinanceDocumentService;
use App\Services\Operations\BatchWriter;
use App\Services\Operations\ClaimUpdater;
use App\Services\Operations\CollectionsReadModel;
use App\Services\Operations\PaymentPromiseWriter;
use App\Services\Operations\ReturnRequestWriter;
use App\Services\Operations\SalesOpportunityWriter;
use App\Services\Operations\SalesPipelineReadModel;
use App\Services\Operations\SerialNumberWriter;
use App\Services\Operations\StockTraceabilityReadModel;
use App\Services\Operations\TradeDocumentConverter;
use App\Services\Operations\TradeDocumentWriter;
use App\Services\Operations\WarrantyWriter;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The commercial feature pages (collections, pipeline, returns, warranties, trade documents), each handled
 * by the read model or writer for its feature.
 */
class CommercialOperationsController extends Controller
{
    public const TRADE_KINDS = [
        'quotations' => 'quotation',
        'proformas' => 'proforma',
        'sales-orders' => 'sales_order',
        'purchase-orders' => 'purchase_order',
    ];

    public function __construct(
        private readonly CollectionsReadModel $collections,
        private readonly SalesPipelineReadModel $salesPipeline,
        private readonly StockTraceabilityReadModel $stockTraceability,
        private readonly TradeDocumentConverter $trade,
        private readonly TenantContext $tenant,
    ) {}

    public function index(Request $request, string $feature): JsonResponse
    {
        $this->trade->authorizeFeature($request, $feature, false);
        $organizationId = $this->tenant->id();

        $data = match ($feature) {
            'unallocated' => $this->collections->unallocated($request, $organizationId),
            'collections' => $this->collections->collections($organizationId),
            'ar-aging' => $this->collections->aging($organizationId, 'sale_invoice'),
            'ap-aging' => $this->collections->aging($organizationId, 'purchase_invoice'),
            'promises' => $this->collections->promises($request, $organizationId),
            'pipeline' => $this->salesPipeline->pipeline($organizationId),
            'backorders' => $this->stockTraceability->backorders($organizationId),
            'returns' => $this->stockTraceability->returns($organizationId),
            'warranties' => $this->stockTraceability->warranties($organizationId),
            'serials' => $this->stockTraceability->serials($organizationId),
            'batches' => $this->stockTraceability->batches($organizationId),
            'quotations', 'proformas', 'sales-orders', 'purchase-orders' => $this->salesPipeline->tradeDocuments($organizationId, self::TRADE_KINDS[$feature]),
            default => abort(404),
        };

        return response()->json(['data' => $data]);
    }

    public function store(Request $request, string $feature): JsonResponse
    {
        $this->trade->authorizeFeature($request, $feature, true);
        $organizationId = $this->tenant->id();

        $record = match ($feature) {
            'promises' => app(PaymentPromiseWriter::class)->create($request, $organizationId),
            'pipeline' => app(SalesOpportunityWriter::class)->create($request, $organizationId),
            'returns' => app(ReturnRequestWriter::class)->create($request, $organizationId),
            'warranties' => app(WarrantyWriter::class)->create($request, $organizationId),
            'serials' => app(SerialNumberWriter::class)->create($request, $organizationId),
            'batches' => app(BatchWriter::class)->create($request, $organizationId),
            'quotations', 'proformas', 'sales-orders', 'purchase-orders' => app(TradeDocumentWriter::class)->create($request, $organizationId, self::TRADE_KINDS[$feature]),
            default => abort(404),
        };

        return response()->json(['data' => $record], 201);
    }

    public function update(Request $request, string $feature, string $record): JsonResponse
    {
        $this->trade->authorizeFeature($request, $feature, true);
        $organizationId = $this->tenant->id();
        $id = (int) $record;

        $result = match ($feature) {
            'promises' => app(PaymentPromiseWriter::class)->update($request, $organizationId, $id),
            'pipeline' => app(SalesOpportunityWriter::class)->update($request, $organizationId, $id),
            'returns' => app(ReturnRequestWriter::class)->update($request, $organizationId, $id),
            'warranties' => app(WarrantyWriter::class)->updateStatus($request, $organizationId, 'warranty_records', $id, ['active', 'expired', 'void']),
            'serials' => app(SerialNumberWriter::class)->update($request, $organizationId, $id),
            'batches' => app(BatchWriter::class)->update($request, $organizationId, $id),
            'quotations', 'proformas', 'sales-orders', 'purchase-orders' => app(TradeDocumentWriter::class)->updateAtomically($request, $organizationId, $id, self::TRADE_KINDS[$feature]),
            default => abort(404),
        };

        return response()->json(['data' => $result]);
    }

    public function convert(Request $request, string $feature, string $record, FinanceDocumentService $financeDocuments): JsonResponse
    {
        return $this->trade->convert($request, $feature, $record, $financeDocuments);
    }

    public function claim(OpenWarrantyClaimRequest $request, string $record, OpenWarrantyClaim $claims): JsonResponse
    {
        return response()->json(['data' => $claims->execute($request->warranty(), $request->validated())], 201);
    }

    public function updateClaim(Request $request, string $record, string $claim): JsonResponse
    {
        return app(ClaimUpdater::class)->updateClaim($request, $record, $claim);
    }

    public function prepareAllocation(PrepareReceiptAllocationRequest $request, string $record, PrepareReceiptAllocation $allocation): JsonResponse
    {
        $replacement = $allocation->execute($request->user(), (int) $record);

        return response()->json(['data' => ['id' => $replacement->id, 'url' => '/app/receipts/'.$replacement->id]], 201);
    }
}
