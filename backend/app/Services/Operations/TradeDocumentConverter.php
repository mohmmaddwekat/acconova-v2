<?php

namespace App\Services\Operations;

use App\Http\Controllers\Operations\CommercialOperationsController;
use App\Models\Party;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Finance\FinanceDocumentService;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Converts a trade document into the next document in its chain.
 */
class TradeDocumentConverter
{
    public function convert(
        Request $request,
        string $feature,
        string $record,
        FinanceDocumentService $financeDocuments,
    ): JsonResponse {
        abort_unless(
            array_key_exists($feature, CommercialOperationsController::TRADE_KINDS),
            404,
        );

        $this->authorizeFeature($request, $feature, true);

        $organizationId = app(TenantContext::class)->id();
        $kind = CommercialOperationsController::TRADE_KINDS[$feature];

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

    public function authorizeFeature(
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
