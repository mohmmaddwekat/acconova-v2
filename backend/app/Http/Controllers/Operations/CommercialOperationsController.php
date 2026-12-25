<?php

namespace App\Http\Controllers\Operations;

use App\Http\Controllers\Controller;
use App\Models\CashMovement;
use App\Models\Party;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Finance\CashMovementService;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Finance\FinanceDocumentService;
use App\Services\Operations\BatchWriter;
use App\Services\Operations\CollectionsReadModel;
use App\Services\Operations\PaymentPromiseWriter;
use App\Services\Operations\ReturnRequestWriter;
use App\Services\Operations\SalesOpportunityWriter;
use App\Services\Operations\SalesPipelineReadModel;
use App\Services\Operations\SerialNumberWriter;
use App\Services\Operations\StockTraceabilityReadModel;
use App\Services\Operations\TradeDocumentWriter;
use App\Services\Operations\WarrantyWriter;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CommercialOperationsController extends Controller
{
    public function __construct(
        private readonly CollectionsReadModel $collections,
        private readonly SalesPipelineReadModel $salesPipeline,
        private readonly StockTraceabilityReadModel $stockTraceability,
    ) {}

    private const TRADE_KINDS = [
        'quotations' => 'quotation',
        'proformas' => 'proforma',
        'sales-orders' => 'sales_order',
        'purchase-orders' => 'purchase_order',
    ];

    public function index(Request $request, string $feature): JsonResponse
    {
        $this->authorizeFeature($request, $feature, false);

        $organizationId = app(TenantContext::class)->id();

        $data = match ($feature) {
            'unallocated' => $this->collections->unallocated(
                $request,
                $organizationId,
            ),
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
            'quotations', 'proformas', 'sales-orders', 'purchase-orders' => $this->salesPipeline->tradeDocuments(
                $organizationId,
                self::TRADE_KINDS[$feature],
            ),
            default => abort(404),
        };

        return response()->json([
            'data' => $data,
        ]);
    }

    public function store(Request $request, string $feature): JsonResponse
    {
        $this->authorizeFeature($request, $feature, true);

        $organizationId = app(TenantContext::class)->id();

        $record = match ($feature) {
            'promises' => app(PaymentPromiseWriter::class)->create($request, $organizationId),
            'pipeline' => app(SalesOpportunityWriter::class)->create($request, $organizationId),
            'returns' => app(ReturnRequestWriter::class)->create($request, $organizationId),
            'warranties' => app(WarrantyWriter::class)->create($request, $organizationId),
            'serials' => app(SerialNumberWriter::class)->create($request, $organizationId),
            'batches' => app(BatchWriter::class)->create($request, $organizationId),
            'quotations', 'proformas', 'sales-orders', 'purchase-orders' => app(TradeDocumentWriter::class)->create(
                $request,
                $organizationId,
                self::TRADE_KINDS[$feature],
            ),
            default => abort(404),
        };

        return response()->json([
            'data' => $record,
        ], 201);
    }

    public function update(
        Request $request,
        string $feature,
        string $record,
    ): JsonResponse {
        $this->authorizeFeature($request, $feature, true);

        $organizationId = app(TenantContext::class)->id();

        $result = match ($feature) {
            'promises' => app(PaymentPromiseWriter::class)->update(
                $request,
                $organizationId,
                (int) $record,
            ),
            'pipeline' => app(SalesOpportunityWriter::class)->update(
                $request,
                $organizationId,
                (int) $record,
            ),
            'returns' => app(ReturnRequestWriter::class)->update(
                $request,
                $organizationId,
                (int) $record,
            ),
            'warranties' => app(WarrantyWriter::class)->updateStatus(
                $request,
                $organizationId,
                'warranty_records',
                (int) $record,
                ['active', 'expired', 'void'],
            ),
            'serials' => app(SerialNumberWriter::class)->update(
                $request,
                $organizationId,
                (int) $record,
            ),
            'batches' => app(BatchWriter::class)->update(
                $request,
                $organizationId,
                (int) $record,
            ),
            'quotations', 'proformas', 'sales-orders', 'purchase-orders' => DB::transaction(fn () => app(TradeDocumentWriter::class)->update(
                $request,
                $organizationId,
                (int) $record,
                self::TRADE_KINDS[$feature],
            )),
            default => abort(404),
        };

        return response()->json([
            'data' => $result,
        ]);
    }

    public function convert(
        Request $request,
        string $feature,
        string $record,
        FinanceDocumentService $financeDocuments,
    ): JsonResponse {
        abort_unless(
            array_key_exists($feature, self::TRADE_KINDS),
            404,
        );

        $this->authorizeFeature($request, $feature, true);

        $organizationId = app(TenantContext::class)->id();
        $kind = self::TRADE_KINDS[$feature];

        $document = DB::table('trade_documents')
            ->where('organization_id', $organizationId)
            ->where('id', (int) $record)
            ->where('kind', $kind)
            ->first();

        abort_unless($document, 404);

        $isOrder = in_array(
            $kind,
            ['sales_order', 'purchase_order'],
            true,
        );

        if (
            (
                ! $isOrder
                && in_array(
                    $document->status,
                    ['rejected', 'expired', 'cancelled'],
                    true,
                )
            )
            || (
                $isOrder
                && $document->status === 'cancelled'
            )
        ) {
            throw ValidationException::withMessages([
                'status' => [
                    'Rejected, expired or cancelled documents cannot be converted.',
                ],
            ]);
        }

        $lines = DB::table('trade_document_lines')
            ->where('organization_id', $organizationId)
            ->where('trade_document_id', $document->id)
            ->orderBy('id')
            ->get();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'lines' => ['At least one document line is required.'],
            ]);
        }

        if (! $isOrder && $document->converted_financial_document_id) {
            throw ValidationException::withMessages([
                'status' => ['This document was already converted.'],
            ]);
        }

        $convertible = $lines
            ->map(function ($line) use ($isOrder): array {
                $quantity = $isOrder
                    ? max(
                        (float) $line->fulfilled_quantity
                        - (float) $line->invoiced_quantity,
                        0,
                    )
                    : (float) $line->quantity;

                return [
                    'line' => $line,
                    'quantity' => $quantity,
                ];
            })
            ->filter(
                fn (array $item): bool => $item['quantity'] > 0.00005,
            )
            ->values();

        if ($convertible->isEmpty()) {
            throw ValidationException::withMessages([
                'status' => [
                    $isOrder
                        ? 'Record delivered or received quantities before creating an invoice.'
                        : 'Nothing is available to convert.',
                ],
            ]);
        }

        $invoiceKind =
            $kind === 'purchase_order'
                ? 'purchase_invoice'
                : 'sale_invoice';

        $invoice = $financeDocuments->createDraft([
            'kind' => $invoiceKind,
            'party_id' => (int) $document->party_id,
            'warehouse_id' => null,
            'department_id' => null,
            'external_number' => $document->number,
            'issue_date' => now()->toDateString(),
            'due_date' => null,
            'activity_type' => null,
            'market_type' => null,
            'branch_label' => null,
            'currency' => $document->currency,
            'exchange_rate' => '1',
            'shipping_total' => '0',
            'payment_terms' => null,
            'notes' => 'Converted from '.$document->number,
            'internal_notes' => null,
            'lines' => $convertible
                ->map(fn (array $item): array => [
                    'product_id' => $item['line']->product_id,
                    'warehouse_id' => $item['line']->warehouse_id,
                    'tax_rule_id' => null,
                    'description' => $item['line']->description,
                    'unit' => null,
                    'quantity' => (string) $item['quantity'],
                    'unit_price' => (string) $item['line']->unit_price,
                    'price_status' => 'final',
                    'discount_percent' => '0',
                    'discount_type' => 'percent',
                    'discount_value' => '0',
                    'tax_rate' => '0',
                    'affects_inventory' => (bool) $item['line']->affects_inventory,
                ])
                ->all(),
        ], $request->user()->id);

        DB::transaction(function () use (
            $organizationId,
            $document,
            $invoice,
            $convertible,
            $isOrder,
        ): void {
            DB::table('trade_document_conversions')
                ->insert([
                    'organization_id' => $organizationId,
                    'trade_document_id' => $document->id,
                    'financial_document_id' => $invoice->id,
                    'converted_quantity' => number_format(
                        (float) $convertible->sum(
                            fn (array $item): float => (float) $item['quantity'],
                        ),
                        4,
                        '.',
                        '',
                    ),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($isOrder) {
                foreach ($convertible as $item) {
                    DB::table('trade_document_lines')
                        ->where('organization_id', $organizationId)
                        ->where('id', $item['line']->id)
                        ->update([
                            'invoiced_quantity' => (float) $item['line']->invoiced_quantity
                                + $item['quantity'],
                            'updated_at' => now(),
                        ]);
                }
            }

            $lineState = DB::table('trade_document_lines')
                ->where('organization_id', $organizationId)
                ->where('trade_document_id', $document->id)
                ->selectRaw(
                    'SUM(quantity) as ordered,
                     SUM(fulfilled_quantity) as fulfilled,
                     SUM(invoiced_quantity) as invoiced',
                )
                ->first();

            $orderStatus = 'invoiced';

            if ($isOrder) {
                $ordered = (float) ($lineState?->ordered ?? 0);
                $fulfilled = (float) ($lineState?->fulfilled ?? 0);
                $invoiced = (float) ($lineState?->invoiced ?? 0);

                $orderStatus = (
                    $fulfilled + 0.00005 >= $ordered
                    && $invoiced + 0.00005 >= $fulfilled
                )
                    ? 'invoiced'
                    : 'partial_invoiced';
            }

            DB::table('trade_documents')
                ->where('organization_id', $organizationId)
                ->where('id', $document->id)
                ->update([
                    'converted_financial_document_id' => $invoice->id,
                    'status' => $isOrder
                        ? $orderStatus
                        : 'converted',
                    'updated_at' => now(),
                ]);
        });

        return response()->json([
            'data' => [
                'financial_document_id' => $invoice->id,
                'kind' => $invoice->kind,
                'url' => $invoice->kind === 'sale_invoice'
                    ? '/app/invoices/sales/'.$invoice->id
                    : '/app/invoices/purchases/'.$invoice->id,
            ],
        ], 201);
    }

    public function claim(
        Request $request,
        string $record,
    ): JsonResponse {
        $this->authorizeFeature($request, 'warranties', true);

        $organizationId = app(TenantContext::class)->id();

        $warranty = DB::table('warranty_records')
            ->where('organization_id', $organizationId)
            ->where('id', (int) $record)
            ->first();

        abort_unless($warranty, 404);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:180'],
            'claimed_on' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $claimedOn =
            $data['claimed_on']
            ?? now()->toDateString();

        if (
            $warranty->status === 'void'
            || $claimedOn < $warranty->starts_on
            || $claimedOn > $warranty->ends_on
        ) {
            throw ValidationException::withMessages([
                'claimed_on' => [
                    'The warranty claim date must fall inside an active warranty period.',
                ],
            ]);
        }

        $id = DB::table('warranty_claims')->insertGetId([
            'organization_id' => $organizationId,
            'warranty_record_id' => (int) $record,
            'claimed_on' => $claimedOn,
            'status' => 'open',
            'reason' => $data['reason'],
            'resolution' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'data' => DB::table('warranty_claims')
                ->where('organization_id', $organizationId)
                ->where('id', $id)
                ->first(),
        ], 201);
    }

    public function updateClaim(
        Request $request,
        string $record,
        string $claim,
    ): JsonResponse {
        $this->authorizeFeature(
            $request,
            'warranties',
            true,
        );

        $organizationId =
            app(TenantContext::class)->id();

        $warranty = DB::table('warranty_records')
            ->where('organization_id', $organizationId)
            ->where('id', (int) $record)
            ->first();

        abort_unless($warranty, 404);

        $claimRecord = DB::table('warranty_claims')
            ->where('organization_id', $organizationId)
            ->where('warranty_record_id', $warranty->id)
            ->where('id', (int) $claim)
            ->first();

        abort_unless($claimRecord, 404);

        $data = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    'open',
                    'in_progress',
                    'resolved',
                    'rejected',
                ]),
            ],
            'resolution' => [
                'nullable',
                'string',
                'max:5000',
                'required_if:status,resolved',
            ],
        ]);

        $claimTransitions = [
            'open' => [
                'in_progress',
                'resolved',
                'rejected',
            ],
            'in_progress' => [
                'resolved',
                'rejected',
            ],
            'resolved' => [],
            'rejected' => [],
        ];

        if (
            $data['status'] !== $claimRecord->status
            && ! in_array(
                $data['status'],
                $claimTransitions[
                    $claimRecord->status
                ] ?? [],
                true,
            )
        ) {
            throw ValidationException::withMessages([
                'status' => [
                    'This warranty claim status transition is not allowed.',
                ],
            ]);
        }

        DB::table('warranty_claims')
            ->where('organization_id', $organizationId)
            ->where('id', $claimRecord->id)
            ->update([
                'status' => $data['status'],
                'resolution' => $data['resolution'] ?? null,
                'updated_at' => now(),
            ]);

        return response()->json([
            'data' => DB::table('warranty_claims')
                ->where('organization_id', $organizationId)
                ->where('id', $claimRecord->id)
                ->first(),
        ]);
    }

    public function prepareAllocation(
        Request $request,
        string $record,
        CashMovementService $cashMovements,
    ): JsonResponse {
        FinanceAuthorization::authorize(
            $request->user(),
            'finance.cash.correct',
        );

        $movement = CashMovement::query()
            ->with('allocations')
            ->findOrFail((int) $record);

        if (
            $movement->status !== 'posted'
            || $movement->direction !== 'incoming'
            || $movement->category !== 'customer_receipt'
            || ! $movement->party_id
            || $movement->reversal_of_id
        ) {
            throw ValidationException::withMessages([
                'movement' => [
                    'Only posted customer receipts can be prepared for allocation.',
                ],
            ]);
        }

        $allocated = (float) $movement
            ->allocations
            ->sum(
                fn ($allocation): float => (float) $allocation->amount,
            );

        if (
            (float) $movement->amount
            - $allocated
            <= 0.00005
        ) {
            throw ValidationException::withMessages([
                'movement' => [
                    'This receipt is already fully allocated.',
                ],
            ]);
        }

        $replacement = $cashMovements->startCorrection(
            $movement,
            'Allocate previously unallocated receipt to customer invoice',
            $request->user()->id,
        );

        return response()->json([
            'data' => [
                'id' => $replacement->id,
                'url' => '/app/receipts/'.$replacement->id,
            ],
        ], 201);
    }

    private function authorizeFeature(
        Request $request,
        string $feature,
        bool $manage,
    ): void {
        $slug = [
            'ar-aging' => 'ar_aging',
            'ap-aging' => 'ap_aging',
            'sales-orders' => 'sales_orders',
            'purchase-orders' => 'purchase_orders',
        ][$feature] ?? $feature;

        $permission =
            'operations.'
            .$slug
            .(
                $manage
                    ? '.manage'
                    : '.view'
            );

        if (
            WorkspaceFeaturePermissions::allows(
                $request->user(),
                $permission,
            )
        ) {
            return;
        }

        if (
            in_array(
                $feature,
                [
                    'collections',
                    'ar-aging',
                    'promises',
                    'quotations',
                    'proformas',
                    'sales-orders',
                    'backorders',
                ],
                true,
            )
        ) {
            FinanceAuthorization::authorize(
                $request->user(),
                $manage
                    ? 'finance.sales.manage'
                    : 'finance.sales.view',
            );

            return;
        }

        if (
            in_array(
                $feature,
                [
                    'ap-aging',
                    'purchase-orders',
                ],
                true,
            )
        ) {
            FinanceAuthorization::authorize(
                $request->user(),
                $manage
                    ? 'finance.purchases.manage'
                    : 'finance.purchases.view',
            );

            return;
        }

        if ($feature === 'unallocated') {
            FinanceAuthorization::authorize(
                $request->user(),
                'finance.cash.view',
            );

            return;
        }

        if ($feature === 'returns') {
            abort_unless(
                FinanceAuthorization::allows(
                    $request->user(),
                    $manage
                        ? 'finance.sales.manage'
                        : 'finance.sales.view',
                )
                || FinanceAuthorization::allows(
                    $request->user(),
                    $manage
                        ? 'finance.purchases.manage'
                        : 'finance.purchases.view',
                ),
                403,
            );

            return;
        }

        if ($feature === 'pipeline') {
            abort_unless(
                $request->user()?->can(
                    $manage ? 'create' : 'viewAny',
                    Party::class,
                ),
                403,
            );

            return;
        }

        if ($feature === 'warranties') {
            abort_unless(
                $request->user()?->can(
                    $manage ? 'create' : 'viewAny',
                    Product::class,
                ),
                403,
            );

            return;
        }

        if (
            in_array(
                $feature,
                ['serials', 'batches'],
                true,
            )
        ) {
            abort_unless(
                $request->user()?->can(
                    $manage ? 'create' : 'viewAny',
                    Warehouse::class,
                ),
                403,
            );

            return;
        }

        abort(404);
    }
}
