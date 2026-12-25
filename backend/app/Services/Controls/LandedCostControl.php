<?php

namespace App\Services\Controls;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Landed cost records: list, create and update.
 */
class LandedCostControl
{
    public function landedCosts(
        int $organizationId,
    ): array {
        $rows = DB::table(
            'landed_costs as cost',
        )
            ->join(
                'financial_documents as document',
                'document.id',
                '=',
                'cost.purchase_document_id',
            )
            ->leftJoin(
                'parties as party',
                'party.id',
                '=',
                'document.party_id',
            )
            ->where(
                'cost.organization_id',
                $organizationId,
            )
            ->latest(
                'cost.id',
            )
            ->get([
                'cost.*',
                'document.number as document_number',
                'document.total as document_total',
                'document.currency as document_currency',
                'party.name as party_name',
                'party.company_name',
            ]);

        return $rows
            ->map(function ($row) use (
                $organizationId,
            ): array {
                $lines = DB::table(
                    'financial_document_lines as line',
                )
                    ->leftJoin(
                        'products as product',
                        'product.id',
                        '=',
                        'line.product_id',
                    )
                    ->where(
                        'line.organization_id',
                        $organizationId,
                    )
                    ->where(
                        'line.financial_document_id',
                        $row->purchase_document_id,
                    )
                    ->orderBy(
                        'line.position',
                    )
                    ->get([
                        'line.id',
                        'line.product_id',
                        'line.description',
                        'line.quantity',
                        'line.line_total',
                        'product.name as product',
                    ]);

                $basisValues =
                    $lines->map(
                        function ($line) use ($row): float {
                            return match (
                                $row->allocation_method
                            ) {
                                'quantity' => max(
                                    (float) $line->quantity,
                                    0,
                                ),
                                'equal' => 1.0,
                                default => max(
                                    (float) $line->line_total,
                                    0,
                                ),
                            };
                        },
                    );

                $basisTotal =
                    (float) $basisValues->sum();

                if (
                    $basisTotal <= 0.00005
                    && $lines->isNotEmpty()
                ) {
                    $basisValues =
                        $lines->map(
                            fn (): float => 1.0,
                        );
                    $basisTotal =
                        (float) $basisValues->sum();
                }

                $allocation = $lines
                    ->values()
                    ->map(
                        function (
                            $line,
                            int $index,
                        ) use (
                            $row,
                            $basisValues,
                            $basisTotal,
                        ): array {
                            $share =
                                $basisTotal > 0
                                    ? (
                                        (float) (
                                            $basisValues[$index]
                                            ?? 0
                                        )
                                        / $basisTotal
                                    )
                                    : 0;

                            $allocated =
                                round(
                                    (float) $row->amount
                                    * $share,
                                    4,
                                );

                            return [
                                'line_id' => $line->id,
                                'product_id' => $line->product_id,
                                'product' => $line->product
                                    ?: $line->description,
                                'quantity' => (string) $line->quantity,
                                'allocated_cost' => number_format(
                                    $allocated,
                                    4,
                                    '.',
                                    '',
                                ),
                                'extra_unit_cost' => number_format(
                                    (float) $line->quantity
                                        > 0
                                        ? $allocated
                                            / (float) $line->quantity
                                        : 0,
                                    4,
                                    '.',
                                    '',
                                ),
                            ];
                        },
                    )
                    ->all();

                return [
                    ...((array) $row),
                    'party' => $row->company_name
                        ?: $row->party_name,
                    'allocations' => $allocation,
                    'accounting_effect' => false,
                ];
            })
            ->all();
    }

    public function storeLandedCost(
        Request $request,
        int $organizationId,
    ): object {
        $data = $request->validate([
            'purchase_document_id' => [
                'required',
                'integer',
            ],
            'cost_type' => [
                'required',
                Rule::in([
                    'shipping',
                    'customs',
                    'insurance',
                    'handling',
                    'other',
                ]),
            ],
            'title' => [
                'required',
                'string',
                'max:180',
            ],
            'amount' => [
                'required',
                'numeric',
                'gt:0',
            ],
            'allocation_method' => [
                'required',
                Rule::in([
                    'value',
                    'quantity',
                    'equal',
                ]),
            ],
            'notes' => [
                'nullable',
                'string',
                'max:3000',
            ],
        ]);

        $document = DB::table(
            'financial_documents',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'id',
                (int) $data['purchase_document_id'],
            )
            ->where(
                'kind',
                'purchase_invoice',
            )
            ->whereIn(
                'status',
                [
                    'issued',
                    'partially_paid',
                    'paid',
                    'overpaid',
                ],
            )
            ->first();

        if (! $document) {
            throw ValidationException::withMessages([
                'purchase_document_id' => [
                    'Choose an issued purchase invoice from this workspace.',
                ],
            ]);
        }

        $id = DB::table(
            'landed_costs',
        )->insertGetId([
            'organization_id' => $organizationId,
            'purchase_document_id' => $document->id,
            'cost_type' => $data['cost_type'],
            'title' => $data['title'],
            'amount' => $data['amount'],
            'currency' => $document->currency,
            'allocation_method' => $data['allocation_method'],
            'status' => 'draft',
            'notes' => $data['notes']
                ?? null,
            'created_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table(
            'landed_costs',
        )->where(
            'id',
            $id,
        )->first();
    }

    public function updateLandedCost(
        Request $request,
        int $organizationId,
        int $record,
    ): object {
        $data = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    'draft',
                    'allocated',
                ]),
            ],
        ]);

        $current = app(ControlRecordGuards::class)->tenantRecord(
            'landed_costs',
            $record,
            $organizationId,
        );

        if (
            $current->status === 'allocated'
            && $data['status'] === 'draft'
        ) {
            throw ValidationException::withMessages([
                'status' => [
                    'Allocated landed cost worksheets are locked. Create a new adjustment instead of reopening one.',
                ],
            ]);
        }

        DB::table('landed_costs')
            ->where('id', $record)
            ->update([
                'status' => $data['status'],
                'allocated_at' => $data['status'] === 'allocated'
                        ? ($current->allocated_at ?? now())
                        : null,
                'updated_at' => now(),
            ]);

        return app(ControlRecordGuards::class)->tenantRecord(
            'landed_costs',
            $record,
            $organizationId,
        );
    }
}
