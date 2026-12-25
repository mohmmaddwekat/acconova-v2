<?php

namespace App\Services\Operations;

use App\Services\Finance\FinanceAuthorization;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Receivables screens: unallocated receipts, collections overview, aging buckets and payment promises.
 */
class CollectionsReadModel
{
    public function __construct(private readonly ActiveReceiptTotals $receiptTotals) {}

    public function unallocated(
        Request $request,
        int $organizationId,
    ): array {
        $allocations = DB::table('cash_allocations')
            ->selectRaw(
                'cash_movement_id, SUM(amount) as allocated',
            )
            ->groupBy('cash_movement_id');

        return DB::table('cash_movements as movement')
            ->leftJoinSub(
                $allocations,
                'allocation_totals',
                'allocation_totals.cash_movement_id',
                '=',
                'movement.id',
            )
            ->leftJoin(
                'parties as party',
                'party.id',
                '=',
                'movement.party_id',
            )
            ->where('movement.organization_id', $organizationId)
            ->where('movement.status', 'posted')
            ->where('movement.direction', 'incoming')
            ->where('movement.category', 'customer_receipt')
            ->whereNotNull('movement.party_id')
            ->whereNull('movement.reversal_of_id')
            ->where(function ($query): void {
                $query
                    ->where('movement.method', '!=', 'check')
                    ->orWhereNull('movement.check_status')
                    ->orWhereNotIn(
                        'movement.check_status',
                        ['bounced', 'cancelled'],
                    );
            })
            ->orderByDesc('movement.movement_date')
            ->get([
                'movement.id',
                'movement.number',
                'movement.direction',
                'movement.movement_date',
                'movement.amount',
                'movement.currency',
                'movement.method',
                'party.name',
                'party.company_name',
                DB::raw('COALESCE(allocation_totals.allocated, 0) as allocated'),
            ])
            ->map(function ($row) use ($request): ?array {
                $unallocated =
                    (float) $row->amount
                    - (float) $row->allocated;

                if ($unallocated <= 0.00005) {
                    return null;
                }

                return [
                    'id' => $row->id,
                    'number' => $row->number,
                    'direction' => $row->direction,
                    'date' => $row->movement_date,
                    'party' => $row->company_name ?: $row->name,
                    'amount' => (string) $row->amount,
                    'allocated' => (string) $row->allocated,
                    'unallocated' => number_format(
                        $unallocated,
                        4,
                        '.',
                        '',
                    ),
                    'currency' => $row->currency,
                    'method' => $row->method,
                    'can_allocate' => FinanceAuthorization::allows(
                        $request->user(),
                        'finance.cash.correct',
                    ),
                    'url' => '/app/receipts/'.$row->id,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function collections(int $organizationId): array
    {
        $rows = DB::table('financial_documents as document')
            ->leftJoin(
                'parties as party',
                'party.id',
                '=',
                'document.party_id',
            )
            ->where('document.organization_id', $organizationId)
            ->where('document.kind', 'sale_invoice')
            ->whereIn(
                'document.status',
                ['issued', 'partially_paid'],
            )
            ->where('document.balance_due', '>', 0)
            ->orderBy('document.due_date')
            ->get([
                'document.id',
                'document.party_id',
                'document.number',
                'document.due_date',
                'document.balance_due',
                'document.currency',
                'party.name',
                'party.company_name',
                'party.phone',
                'party.email',
            ]);

        $workspaceCurrency = strtoupper(
            (string) (
                app(TenantContext::class)
                    ->organization()
                    ->preferences['currency']
                ?? 'ILS'
            ),
        );

        $promiseRows = DB::table(
            'payment_promises as promise',
        )
            ->leftJoin(
                'financial_documents as promise_document',
                'promise_document.id',
                '=',
                'promise.financial_document_id',
            )
            ->where(
                'promise.organization_id',
                $organizationId,
            )
            ->whereIn(
                'promise.status',
                ['open', 'missed'],
            )
            ->orderBy('promise.promised_on')
            ->get([
                'promise.*',
                'promise_document.currency as promise_currency',
            ])
            ->groupBy('party_id');

        return $rows
            ->groupBy(
                fn ($row): string => (string) $row->party_id
                    .'|'
                    .$row->currency,
            )
            ->map(function ($partyRows) use (
                $promiseRows,
                $workspaceCurrency,
            ): array {
                $first = $partyRows->first();
                $partyId =
                    (int) $first->party_id;
                $promises = $promiseRows->get(
                    $partyId,
                    collect(),
                )->filter(
                    fn ($promise): bool => $promise->promise_currency
                            ? $promise->promise_currency
                                === $first->currency
                            : $first->currency
                                === $workspaceCurrency,
                );
                $nextPromise = $promises->first();
                $oldestDue = $partyRows
                    ->pluck('due_date')
                    ->filter()
                    ->min();

                $overdueDays = $oldestDue
                    ? max(
                        0,
                        CarbonImmutable::parse($oldestDue)
                            ->diffInDays(
                                CarbonImmutable::today(),
                                false,
                            ),
                    )
                    : 0;

                $needsContact =
                    $overdueDays > 0
                    || (
                        $nextPromise
                        && $nextPromise->promised_on
                            <= now()->toDateString()
                    );

                return [
                    'party_id' => (int) $partyId,
                    'party' => $first->company_name ?: $first->name,
                    'phone' => $first->phone,
                    'email' => $first->email,
                    'invoice_count' => $partyRows->count(),
                    'outstanding' => number_format(
                        (float) $partyRows->sum(
                            fn ($row): float => (float) $row->balance_due,
                        ),
                        4,
                        '.',
                        '',
                    ),
                    'currency' => $first->currency,
                    'oldest_due' => $oldestDue,
                    'overdue_days' => $overdueDays,
                    'promise_on' => $nextPromise?->promised_on,
                    'promise_amount' => $nextPromise?->amount,
                    'promise_status' => $nextPromise?->status,
                    'expected_collection' => number_format(
                        min(
                            (float) $partyRows->sum(
                                fn ($row): float => (float) $row->balance_due,
                            ),
                            $nextPromise
                                ? (float) $nextPromise->amount
                                : (float) $partyRows->sum(
                                    fn ($row): float => (float) $row->balance_due,
                                ),
                        ),
                        4,
                        '.',
                        '',
                    ),
                    'contact_today' => $needsContact,
                    'url' => '/app/parties?focus='.$partyId,
                ];
            })
            ->sort(function (array $left, array $right): int {
                return [
                    $right['contact_today'] ? 1 : 0,
                    $right['overdue_days'],
                    (float) $right['outstanding'],
                ] <=> [
                    $left['contact_today'] ? 1 : 0,
                    $left['overdue_days'],
                    (float) $left['outstanding'],
                ];
            })
            ->values()
            ->all();
    }

    public function aging(
        int $organizationId,
        string $kind,
    ): array {
        $rows = DB::table('financial_documents as document')
            ->leftJoin(
                'parties as party',
                'party.id',
                '=',
                'document.party_id',
            )
            ->where('document.organization_id', $organizationId)
            ->where('document.kind', $kind)
            ->whereIn(
                'document.status',
                ['issued', 'partially_paid'],
            )
            ->where('document.balance_due', '>', 0)
            ->get([
                'document.party_id',
                'document.due_date',
                'document.balance_due',
                'document.currency',
                'party.name',
                'party.company_name',
            ]);

        return $rows
            ->groupBy(
                fn ($row): string => (string) $row->party_id
                    .'|'
                    .$row->currency,
            )
            ->map(function ($partyRows): array {
                $first = $partyRows->first();
                $partyId =
                    (int) $first->party_id;
                $buckets = [
                    'current' => 0.0,
                    '0_30' => 0.0,
                    '31_60' => 0.0,
                    '61_90' => 0.0,
                    '90_plus' => 0.0,
                ];

                foreach ($partyRows as $row) {
                    $days = $row->due_date
                        ? CarbonImmutable::parse(
                            $row->due_date,
                        )->diffInDays(
                            CarbonImmutable::today(),
                            false,
                        )
                        : 0;

                    $bucket = match (true) {
                        $days <= 0 => 'current',
                        $days <= 30 => '0_30',
                        $days <= 60 => '31_60',
                        $days <= 90 => '61_90',
                        default => '90_plus',
                    };

                    $buckets[$bucket] +=
                        (float) $row->balance_due;
                }

                return [
                    'party_id' => (int) $partyId,
                    'party' => $first->company_name ?: $first->name,
                    'currency' => $first->currency,
                    'current' => number_format(
                        $buckets['current'],
                        4,
                        '.',
                        '',
                    ),
                    '0_30' => number_format($buckets['0_30'], 4, '.', ''),
                    '31_60' => number_format($buckets['31_60'], 4, '.', ''),
                    '61_90' => number_format($buckets['61_90'], 4, '.', ''),
                    '90_plus' => number_format($buckets['90_plus'], 4, '.', ''),
                    'total' => number_format(
                        array_sum($buckets),
                        4,
                        '.',
                        '',
                    ),
                    'url' => '/app/parties?focus='.$partyId,
                ];
            })
            ->sortByDesc(
                fn (array $row): float => (float) $row['total'],
            )
            ->values()
            ->all();
    }

    public function promises(
        Request $request,
        int $organizationId,
    ): array {
        $workspaceCurrency = strtoupper(
            (string) (
                app(TenantContext::class)
                    ->organization()
                    ->preferences['currency']
                ?? 'ILS'
            ),
        );

        $openPromises = DB::table(
            'payment_promises',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where('status', 'open')
            ->get();

        foreach ($openPromises as $promise) {
            $currentReceived =
                $promise->financial_document_id
                    ? $this->receiptTotals->forInvoice(
                        $organizationId,
                        (int) $promise->financial_document_id,
                    )
                    : $this->receiptTotals->forParty(
                        $organizationId,
                        (int) $promise->party_id,
                        $workspaceCurrency,
                    );

            $baseline =
                $promise->baseline_received_total;

            if ($baseline === null) {
                DB::table('payment_promises')
                    ->where(
                        'organization_id',
                        $organizationId,
                    )
                    ->where('id', $promise->id)
                    ->update([
                        'baseline_received_total' => number_format(
                            $currentReceived,
                            4,
                            '.',
                            '',
                        ),
                        'updated_at' => now(),
                    ]);

                continue;
            }

            if (
                $currentReceived
                - (float) $baseline
                + 0.00005
                >= (float) $promise->amount
            ) {
                DB::table('payment_promises')
                    ->where(
                        'organization_id',
                        $organizationId,
                    )
                    ->where('id', $promise->id)
                    ->update([
                        'status' => 'fulfilled',
                        'fulfilled_at' => now(),
                        'updated_at' => now(),
                    ]);
            }
        }

        DB::table('payment_promises')
            ->where('organization_id', $organizationId)
            ->where('status', 'open')
            ->whereDate(
                'promised_on',
                '<',
                now()->toDateString(),
            )
            ->update([
                'status' => 'missed',
                'updated_at' => now(),
            ]);

        $query = DB::table('payment_promises as promise')
            ->leftJoin(
                'parties as party',
                'party.id',
                '=',
                'promise.party_id',
            )
            ->leftJoin(
                'financial_documents as document',
                'document.id',
                '=',
                'promise.financial_document_id',
            )
            ->where('promise.organization_id', $organizationId)
            ->orderBy('promise.promised_on')
            ->orderByDesc('promise.id');

        if ($request->filled('party_id')) {
            $query->where(
                'promise.party_id',
                (int) $request->input('party_id'),
            );
        }

        return $query
            ->get([
                'promise.id',
                'promise.party_id',
                'promise.financial_document_id',
                'promise.amount',
                'promise.baseline_received_total',
                'promise.promised_on',
                'promise.status',
                'promise.note',
                'promise.fulfilled_at',
                'party.name',
                'party.company_name',
                'document.number as document_number',
                'document.currency as document_currency',
            ])
            ->map(function ($row) use (
                $organizationId,
                $workspaceCurrency,
            ): array {
                $currentReceived =
                    $row->financial_document_id
                        ? $this->receiptTotals->forInvoice(
                            $organizationId,
                            (int) $row->financial_document_id,
                        )
                        : $this->receiptTotals->forParty(
                            $organizationId,
                            (int) $row->party_id,
                            $workspaceCurrency,
                        );

                $receivedSincePromise = max(
                    $currentReceived
                    - (float) (
                        $row->baseline_received_total
                        ?? $currentReceived
                    ),
                    0,
                );

                return [
                    'id' => $row->id,
                    'party_id' => $row->party_id,
                    'party' => $row->company_name
                        ?: $row->name,
                    'financial_document_id' => $row->financial_document_id,
                    'document_number' => $row->document_number,
                    'amount' => (string) $row->amount,
                    'currency' => $row->document_currency
                        ?: $workspaceCurrency,
                    'received_since_promise' => number_format(
                        $receivedSincePromise,
                        4,
                        '.',
                        '',
                    ),
                    'promise_remaining' => number_format(
                        max(
                            (float) $row->amount
                            - $receivedSincePromise,
                            0,
                        ),
                        4,
                        '.',
                        '',
                    ),
                    'promised_on' => $row->promised_on,
                    'status' => $row->status,
                    'note' => $row->note,
                    'fulfilled_at' => $row->fulfilled_at,
                ];
            })
            ->all();
    }
}
