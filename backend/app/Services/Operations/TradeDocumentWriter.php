<?php

namespace App\Services\Operations;

use App\Models\Product;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates and updates quotations, proformas, sales orders and purchase orders.
 */
class TradeDocumentWriter
{
    public function __construct(private readonly CommercialRecordGuards $guards) {}

    public function create(
        Request $request,
        int $organizationId,
        string $kind,
    ): object {
        $data = $request->validate([
            'party_id' => ['required', 'integer'],
            'issue_date' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'expected_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:1', 'max:250'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.warehouse_id' => ['nullable', 'integer'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0'],
            'lines.*.affects_inventory' => ['sometimes', 'boolean'],
        ]);

        $this->guards->assertPartyRole(
            (int) $data['party_id'],
            $kind === 'purchase_order'
                ? 'supplier'
                : 'customer',
        );

        foreach ($data['lines'] as $index => $line) {
            $product = null;

            if (! empty($line['product_id'])) {
                $this->guards->assertTenantRecord(
                    'products',
                    (int) $line['product_id'],
                    $organizationId,
                );

                $product = Product::query()
                    ->find((int) $line['product_id']);
            }

            if (! empty($line['warehouse_id'])) {
                $this->guards->assertTenantRecord(
                    'warehouses',
                    (int) $line['warehouse_id'],
                    $organizationId,
                );
            }

            $affectsInventory =
                (bool) (
                    $line['affects_inventory']
                    ?? false
                );

            if (
                $affectsInventory
                && (
                    ! $product
                    || ! $product->tracksInventory()
                    || empty($line['warehouse_id'])
                )
            ) {
                throw ValidationException::withMessages([
                    "lines.$index.affects_inventory" => [
                        'Inventory impact requires a tracked product and warehouse.',
                    ],
                ]);
            }
        }

        $currency = strtoupper(
            (string) (
                app(TenantContext::class)
                    ->organization()
                    ->preferences['currency']
                ?? 'ILS'
            ),
        );

        $total = collect($data['lines'])
            ->sum(
                fn (array $line): float => (float) $line['quantity']
                    * (float) $line['unit_price'],
            );

        return DB::transaction(function () use (
            $data,
            $organizationId,
            $kind,
            $currency,
            $total,
        ): object {
            $id = DB::table('trade_documents')->insertGetId([
                'organization_id' => $organizationId,
                'party_id' => (int) $data['party_id'],
                'kind' => $kind,
                'number' => 'PENDING-'.uniqid(),
                'status' => 'draft',
                'issue_date' => $data['issue_date']
                    ?? now()->toDateString(),
                'valid_until' => $data['valid_until'] ?? null,
                'expected_on' => $data['expected_on'] ?? null,
                'currency' => $currency,
                'total' => number_format($total, 4, '.', ''),
                'notes' => $data['notes'] ?? null,
                'converted_financial_document_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $prefix = match ($kind) {
                'quotation' => 'QUO',
                'proforma' => 'PRO',
                'sales_order' => 'SO',
                'purchase_order' => 'PO',
                default => 'DOC',
            };

            DB::table('trade_documents')
                ->where('id', $id)
                ->where('organization_id', $organizationId)
                ->update([
                    'number' => $prefix
                        .'-'
                        .now()->format('Y')
                        .'-'
                        .str_pad((string) $id, 5, '0', STR_PAD_LEFT),
                ]);

            foreach ($data['lines'] as $line) {
                DB::table('trade_document_lines')->insert([
                    'organization_id' => $organizationId,
                    'trade_document_id' => $id,
                    'product_id' => $line['product_id'] ?? null,
                    'warehouse_id' => $line['warehouse_id'] ?? null,
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'fulfilled_quantity' => 0,
                    'invoiced_quantity' => 0,
                    'affects_inventory' => (bool) ($line['affects_inventory'] ?? false),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return DB::table('trade_documents')
                ->where('organization_id', $organizationId)
                ->where('id', $id)
                ->first();
        });
    }

    /**
     * Update a trade document and everything it touches in one transaction.
     */
    public function updateAtomically(Request $request, int $organizationId, int $record, string $kind): object
    {
        return DB::transaction(fn () => $this->update($request, $organizationId, $record, $kind));
    }

    public function update(
        Request $request,
        int $organizationId,
        int $record,
        string $kind,
    ): object {
        $document = DB::table('trade_documents')
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->where('kind', $kind)
            ->lockForUpdate()->first();

        abort_unless($document, 404);

        if (
            in_array(
                $kind,
                ['sales_order', 'purchase_order'],
                true,
            )
            && $request->has('fulfilled_quantity')
        ) {
            if (
                in_array(
                    $document->status,
                    ['cancelled', 'invoiced'],
                    true,
                )
            ) {
                throw ValidationException::withMessages([
                    'status' => [
                        'Cancelled or fully invoiced orders cannot be fulfilled again.',
                    ],
                ]);
            }

            $data = $request->validate([
                'line_id' => ['required', 'integer'],
                'fulfilled_quantity' => [
                    'required',
                    'numeric',
                    'min:0',
                    'decimal:0,4',
                ],
                'previous_fulfilled_quantity' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
                'actual_receipt_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.CarbonImmutable::parse($document->issue_date)->toDateString()],
                'quality_result' => ['nullable', Rule::in(['accepted', 'issue', 'not_checked'])],
                'receipt_note' => ['nullable', 'string', 'max:500'],
            ]);

            $line = DB::table('trade_document_lines')
                ->where('organization_id', $organizationId)
                ->where('trade_document_id', $record)
                ->where('id', (int) $data['line_id'])
                ->lockForUpdate()->first();

            abort_unless($line, 404);

            if (
                (float) $data['fulfilled_quantity']
                > (float) $line->quantity
            ) {
                throw ValidationException::withMessages([
                    'fulfilled_quantity' => [
                        'Fulfilled quantity cannot exceed ordered quantity.',
                    ],
                ]);
            }

            if (
                (float) $data['fulfilled_quantity']
                + 0.00005
                < (float) $line->invoiced_quantity
            ) {
                throw ValidationException::withMessages([
                    'fulfilled_quantity' => [
                        'Fulfilled quantity cannot be lower than the quantity already invoiced.',
                    ],
                ]);
            }

            if ($kind === 'purchase_order') {
                $before = (float) $line->fulfilled_quantity;
                $after = (float) $data['fulfilled_quantity'];
                $delta = round($after - $before, 4);
                if (isset($data['previous_fulfilled_quantity']) && abs((float) $data['previous_fulfilled_quantity'] - $before) > 0.00005) {
                    throw ValidationException::withMessages(['fulfilled_quantity' => 'The receipt quantity changed. Reload this order before recording another receipt.']);
                }
                if ($delta < 0 && trim((string) ($data['receipt_note'] ?? '')) === '') {
                    throw ValidationException::withMessages(['receipt_note' => 'A receipt quantity correction needs a reason.']);
                }
                if (abs($delta) > 0.00005) {
                    if ($delta < 0 && (! empty($data['actual_receipt_on']) || ! empty($data['quality_result']))) {
                        throw ValidationException::withMessages(['actual_receipt_on' => 'A correction is not a new physical receipt.']);
                    }
                    if (empty($data['actual_receipt_on']) && ! empty($data['quality_result']) && $data['quality_result'] !== 'not_checked') {
                        throw ValidationException::withMessages(['quality_result' => 'Record the actual receipt date before recording quality.']);
                    }

                    DB::table('purchase_receipt_events')->insert([
                        'organization_id' => $organizationId,
                        'trade_document_line_id' => $line->id,
                        'created_by' => $request->user()->id,
                        'event_kind' => $delta < 0 ? 'correction' : (empty($data['actual_receipt_on']) ? 'undated_increase' : 'receipt'),
                        'previous_quantity' => $before,
                        'new_quantity' => $after,
                        'quantity_delta' => $delta,
                        'received_on' => $data['actual_receipt_on'] ?? null,
                        'expected_on_snapshot' => $document->expected_on,
                        'quality_result' => ! empty($data['actual_receipt_on']) ? ($data['quality_result'] ?? 'not_checked') : null,
                        'note' => $data['receipt_note'] ?? null,
                        'created_at' => now(),
                    ]);
                }
            }

            DB::table('trade_document_lines')
                ->where('organization_id', $organizationId)
                ->where('id', $line->id)
                ->update([
                    'fulfilled_quantity' => $data['fulfilled_quantity'],
                    'updated_at' => now(),
                ]);

            $totals = DB::table('trade_document_lines')
                ->where('organization_id', $organizationId)
                ->where('trade_document_id', $record)
                ->selectRaw(
                    'SUM(quantity) as quantity,
                     SUM(fulfilled_quantity) as fulfilled,
                     SUM(invoiced_quantity) as invoiced',
                )
                ->first();

            $ordered =
                (float) ($totals->quantity ?? 0);
            $fulfilled =
                (float) ($totals->fulfilled ?? 0);
            $invoiced =
                (float) ($totals->invoiced ?? 0);

            $status = match (true) {
                $fulfilled <= 0.00005 => $document->status === 'confirmed'
                        ? 'confirmed'
                        : 'draft',
                $fulfilled + 0.00005 >= $ordered
                    && $invoiced + 0.00005 >= $fulfilled => 'invoiced',
                $invoiced > 0.00005 => 'partial_invoiced',
                $fulfilled + 0.00005 >= $ordered => 'fulfilled',
                default => 'partial',
            };

            DB::table('trade_documents')
                ->where('organization_id', $organizationId)
                ->where('id', $record)
                ->update([
                    'status' => $status,
                    'updated_at' => now(),
                ]);
        } else {
            $allowed = match ($kind) {
                'quotation' => [
                    'draft',
                    'sent',
                    'accepted',
                    'rejected',
                    'expired',
                    'converted',
                ],
                'proforma' => [
                    'draft',
                    'sent',
                    'accepted',
                    'cancelled',
                    'converted',
                ],
                'sales_order', 'purchase_order' => [
                    'confirmed',
                    'cancelled',
                ],
                default => [],
            };

            $data = $request->validate([
                'status' => [
                    'required',
                    Rule::in($allowed),
                ],
            ]);

            if (
                in_array(
                    $kind,
                    ['sales_order', 'purchase_order'],
                    true,
                )
            ) {
                if (
                    $data['status'] === 'confirmed'
                    && $document->status !== 'draft'
                ) {
                    throw ValidationException::withMessages([
                        'status' => [
                            'Only a draft order can be confirmed.',
                        ],
                    ]);
                }

                if (
                    $data['status'] === 'cancelled'
                    && in_array(
                        $document->status,
                        ['cancelled', 'invoiced'],
                        true,
                    )
                ) {
                    throw ValidationException::withMessages([
                        'status' => [
                            'This order can no longer be cancelled.',
                        ],
                    ]);
                }

                if ($data['status'] === 'cancelled') {
                    $lineState = DB::table(
                        'trade_document_lines',
                    )
                        ->where(
                            'organization_id',
                            $organizationId,
                        )
                        ->where(
                            'trade_document_id',
                            $record,
                        )
                        ->selectRaw(
                            'SUM(fulfilled_quantity) as fulfilled,
                             SUM(invoiced_quantity) as invoiced',
                        )
                        ->first();

                    if (
                        (float) ($lineState?->fulfilled ?? 0)
                        >
                        (float) ($lineState?->invoiced ?? 0)
                            + 0.00005
                    ) {
                        throw ValidationException::withMessages([
                            'status' => [
                                'Invoice fulfilled quantities before cancelling the remaining order.',
                            ],
                        ]);
                    }
                }
            }

            DB::table('trade_documents')
                ->where('organization_id', $organizationId)
                ->where('id', $record)
                ->update([
                    'status' => $data['status'],
                    'updated_at' => now(),
                ]);
        }

        return DB::table('trade_documents')
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->first();
    }
}
