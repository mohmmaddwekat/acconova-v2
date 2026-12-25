<?php

namespace App\Services\Parties\Statement;

use App\Models\CashMovement;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Party;
use App\Models\PartyAdjustment;
use App\Models\PartyOpeningBalance;
use Carbon\Carbon;

/**
 * Party account summaries: available advance, aging buckets, opening balance payloads and rollups.
 */
class PartyAccountSummaries
{
    public function availableAdvance(
        int $partyId,
        string $side,
        Carbon $dateTo,
        ?Carbon $cutoff = null,
    ): float {
        $direction =
            $side === 'customer'
                ? 'incoming'
                : 'outgoing';

        $category =
            $side === 'customer'
                ? 'customer_receipt'
                : 'supplier_payment';

        return (float) CashMovement::query()
            ->where(
                'party_id',
                $partyId,
            )
            ->where(
                'direction',
                $direction,
            )
            ->where(
                'category',
                $category,
            )
            ->where(
                'status',
                'posted',
            )
            ->whereDate(
                'movement_date',
                '<=',
                $dateTo
                    ->toDateString(),
            )
            ->when(
                $cutoff,
                fn ($query) => $query->whereDate(
                    'movement_date',
                    '>',
                    $cutoff
                        ->toDateString(),
                ),
            )
            ->where(function ($query): void {
                $query
                    ->where(
                        'method',
                        '!=',
                        'check',
                    )
                    ->orWhereNull(
                        'check_status',
                    )
                    ->orWhereNotIn(
                        'check_status',
                        [
                            'bounced',
                            'cancelled',
                        ],
                    );
            })
            ->withSum(
                'allocations as allocated_total',
                'amount',
            )
            ->get()
            ->sum(
                fn (
                    CashMovement $movement,
                ): float => max(
                    (float) $movement
                        ->amount
                    - (float) (
                        $movement
                            ->allocated_total
                        ?? 0
                    ),
                    0,
                ),
            );
    }

    public function aging(
        int $partyId,
        string $scope,
        bool $canSales,
        bool $canPurchases,
        Carbon $asOf,
    ): array {
        $buckets = [
            'current' => 0.0,
            'days_1_30' => 0.0,
            'days_31_60' => 0.0,
            'days_61_90' => 0.0,
            'over_90' => 0.0,
        ];

        $kinds = [];

        if (
            $scope !== 'supplier'
            && $canSales
        ) {
            $kinds[] =
                'sale_invoice';
        }

        if (
            $scope !== 'customer'
            && $canPurchases
        ) {
            $kinds[] =
                'purchase_invoice';
        }

        if ($kinds === []) {
            return array_map(
                fn (): string => number_format(
                    0,
                    4,
                    '.',
                    '',
                ),
                $buckets,
            );
        }

        FinancialDocument::query()
            ->where(
                'party_id',
                $partyId,
            )
            ->whereIn(
                'kind',
                $kinds,
            )
            ->whereIn(
                'status',
                [
                    'issued',
                    'partially_paid',
                ],
            )
            ->where(
                'balance_due',
                '>',
                0,
            )
            ->get()
            ->each(function (
                FinancialDocument $document,
            ) use (
                &$buckets,
                $asOf,
            ): void {
                $due =
                    $document->due_date
                    ?: $document->issue_date;

                $days =
                    $due->gt($asOf)
                        ? -1
                        : $due->diffInDays(
                            $asOf,
                        );

                $key =
                    match (true) {
                        $days <= 0 => 'current',
                        $days <= 30 => 'days_1_30',
                        $days <= 60 => 'days_31_60',
                        $days <= 90 => 'days_61_90',
                        default => 'over_90',
                    };

                $buckets[$key] +=
                    (float) $document
                        ->balance_due;
            });

        return collect($buckets)
            ->map(
                fn (
                    float $value,
                ): string => number_format(
                    $value,
                    4,
                    '.',
                    '',
                ),
            )
            ->all();
    }

    public function openingPayload(
        ?PartyOpeningBalance $opening,
    ): ?array {
        if (! $opening) {
            return null;
        }

        return [
            'id' => $opening->id,
            'amount' => $opening->amount,
            'as_of_date' => $opening
                ->as_of_date
                ->format(
                    'Y-m-d',
                ),
            'notes' => $opening->notes,
        ];
    }

    /**
     * Everything linked to the party at a glance: how much was sold, bought, received and paid,
     * cheques still waiting, the products moved most, and when the dealings started and last happened.
     *
     * @return array<string, mixed>
     */
    public function rollups(Party $party): array
    {
        $live = ['issued', 'partially_paid', 'paid', 'overpaid'];

        $documents = FinancialDocument::query()
            ->where('party_id', $party->id)
            ->whereIn('status', $live);

        $cash = CashMovement::query()
            ->where('party_id', $party->id)
            ->where('status', 'posted');

        $figure = fn ($query): array => [
            'count' => (int) (clone $query)->count(),
            'total' => number_format((float) (clone $query)->sum('total'), 4, '.', ''),
        ];

        $cashFigure = fn (string $direction): array => [
            'count' => (int) (clone $cash)->where('direction', $direction)->count(),
            'total' => number_format((float) (clone $cash)->where('direction', $direction)->sum('amount'), 4, '.', ''),
        ];

        $topProducts = FinancialDocumentLine::query()
            ->whereIn('financial_document_id', (clone $documents)->select('id'))
            ->whereNotNull('product_id')
            ->selectRaw('product_id, MAX(description) as description, SUM(quantity) as quantity, SUM(line_total) as total')
            ->groupBy('product_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($row): array => [
                'product_id' => (int) $row->product_id,
                'name' => (string) $row->description,
                'quantity' => number_format((float) $row->quantity, 2, '.', ''),
                'total' => number_format((float) $row->total, 4, '.', ''),
            ])
            ->all();

        $firstDocument = (clone $documents)->min('issue_date');
        $lastDocument = (clone $documents)->max('issue_date');
        $lastCash = (clone $cash)->max('movement_date');

        return [
            'sales' => $figure((clone $documents)->where('kind', 'sale_invoice')),
            'purchases' => $figure((clone $documents)->where('kind', 'purchase_invoice')),
            'receipts' => $cashFigure('incoming'),
            'payments' => $cashFigure('outgoing'),
            'cheques_waiting' => [
                'count' => (int) (clone $cash)->whereNotNull('check_number')->where('check_status', 'pending')->count(),
                'total' => number_format((float) (clone $cash)->whereNotNull('check_number')->where('check_status', 'pending')->sum('amount'), 4, '.', ''),
            ],
            'adjustments' => [
                'count' => (int) PartyAdjustment::query()->where('party_id', $party->id)->whereNull('voided_at')->count(),
            ],
            'first_date' => $firstDocument,
            'last_date' => collect([$lastDocument, $lastCash])->filter()->max(),
            'top_products' => $topProducts,
        ];
    }
}
