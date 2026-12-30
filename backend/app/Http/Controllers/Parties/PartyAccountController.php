<?php

namespace App\Http\Controllers\Parties;

use App\Http\Controllers\Controller;
use App\Models\CashMovement;
use App\Models\FinanceAuditEvent;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Party;
use App\Models\PartyAdjustment;
use App\Models\PartyOpeningBalance;
use App\Models\PartySettlement;
use App\Services\Finance\FinanceAuthorization;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class PartyAccountController extends Controller
{
    public function show(
        Request $request,
        string $party,
    ): JsonResponse {
        $party = Party::withTrashed()
            ->with('roles')
            ->findOrFail($party);

        abort_unless(
            $request->user()?->can('view', $party),
            403,
        );

        $canSales =
            FinanceAuthorization::allows(
                $request->user(),
                'finance.sales.view',
            );

        $canPurchases =
            FinanceAuthorization::allows(
                $request->user(),
                'finance.purchases.view',
            );

        $canCash =
            FinanceAuthorization::allows(
                $request->user(),
                'finance.cash.view',
            );

        abort_unless(
            $canSales
            || $canPurchases
            || $canCash,
            403,
        );

        $data = $request->validate([
            'scope' => [
                'sometimes',
                Rule::in([
                    'all',
                    'customer',
                    'supplier',
                ]),
            ],
            'date_from' => [
                'sometimes',
                'date_format:Y-m-d',
            ],
            'date_to' => [
                'sometimes',
                'date_format:Y-m-d',
                'after_or_equal:date_from',
            ],
        ]);

        $organization =
            app(TenantContext::class)
                ->organization();

        $preferences =
            $organization->preferences
            ?? [];

        $currency =
            strtoupper(
                (string) (
                    $preferences['currency']
                    ?? 'ILS'
                ),
            );

        $dateFrom = isset($data['date_from'])
            ? Carbon::parse($data['date_from'])->startOfDay()
            : now()->startOfYear();

        $dateTo = isset($data['date_to'])
            ? Carbon::parse($data['date_to'])->endOfDay()
            : now()->endOfDay();

        $roles =
            $party->roles
                ->pluck('role')
                ->map(
                    fn ($role): string => $role instanceof \BackedEnum
                            ? (string) $role->value
                            : (string) $role,
                )
                ->values()
                ->all();

        $scope =
            (string) (
                $data['scope']
                ?? (
                    in_array(
                        'customer',
                        $roles,
                        true,
                    )
                    && in_array(
                        'supplier',
                        $roles,
                        true,
                    )
                        ? 'all'
                        : (
                            in_array(
                                'supplier',
                                $roles,
                                true,
                            )
                                ? 'supplier'
                                : 'customer'
                        )
                )
            );

        $openingRows =
            PartyOpeningBalance::query()
                ->where(
                    'party_id',
                    $party->id,
                )
                ->get()
                ->keyBy('side');

        $customerOpening =
            $openingRows->get('customer');

        $supplierOpening =
            $openingRows->get('supplier');

        $customerCutoff =
            $customerOpening?->as_of_date
                ? $customerOpening
                    ->as_of_date
                    ->copy()
                    ->startOfDay()
                : null;

        $supplierCutoff =
            $supplierOpening?->as_of_date
                ? $supplierOpening
                    ->as_of_date
                    ->copy()
                    ->startOfDay()
                : null;

        $entries = collect();

        if (
            $customerOpening
            && $canSales
        ) {
            $entries->push(
                $this->openingEntry(
                    $customerOpening,
                    'customer',
                    $currency,
                ),
            );
        }

        if (
            $supplierOpening
            && $canPurchases
        ) {
            $entries->push(
                $this->openingEntry(
                    $supplierOpening,
                    'supplier',
                    $currency,
                ),
            );
        }

        $activeStatuses = [
            'issued',
            'partially_paid',
            'paid',
            'overpaid',
        ];

        if ($canSales) {
            FinancialDocument::query()
                ->with('lines')
                ->where(
                    'party_id',
                    $party->id,
                )
                ->where(
                    'kind',
                    'sale_invoice',
                )
                ->whereIn(
                    'status',
                    $activeStatuses,
                )
                ->when(
                    $customerCutoff,
                    fn ($query) => $query->whereDate(
                        'issue_date',
                        '>',
                        $customerCutoff
                            ->toDateString(),
                    ),
                )
                ->whereDate(
                    'issue_date',
                    '<=',
                    $dateTo
                        ->toDateString(),
                )
                ->orderBy('issue_date')
                ->orderBy('id')
                ->get()
                ->each(
                    fn (
                        FinancialDocument $document,
                    ) => $entries->push(
                        $this->documentEntry(
                            $document,
                            'customer',
                        ),
                    ),
                );
        }

        if ($canPurchases) {
            FinancialDocument::query()
                ->with('lines')
                ->where(
                    'party_id',
                    $party->id,
                )
                ->where(
                    'kind',
                    'purchase_invoice',
                )
                ->whereIn(
                    'status',
                    $activeStatuses,
                )
                ->when(
                    $supplierCutoff,
                    fn ($query) => $query->whereDate(
                        'issue_date',
                        '>',
                        $supplierCutoff
                            ->toDateString(),
                    ),
                )
                ->whereDate(
                    'issue_date',
                    '<=',
                    $dateTo
                        ->toDateString(),
                )
                ->orderBy('issue_date')
                ->orderBy('id')
                ->get()
                ->each(
                    fn (
                        FinancialDocument $document,
                    ) => $entries->push(
                        $this->documentEntry(
                            $document,
                            'supplier',
                        ),
                    ),
                );
        }

        if ($canCash) {
            CashMovement::query()
                ->where(
                    'party_id',
                    $party->id,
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
                                'cancelled',
                            ],
                        );
                })
                ->withSum(
                    'allocations as allocated_total',
                    'amount',
                )
                ->orderBy(
                    'movement_date',
                )
                ->orderBy('id')
                ->get()
                ->each(function (
                    CashMovement $movement,
                ) use (
                    $entries,
                    $customerCutoff,
                    $supplierCutoff,
                ): void {
                    $side =
                        $this->movementSide(
                            $movement,
                        );

                    if ($side === null) {
                        return;
                    }

                    $cutoff =
                        $side === 'customer'
                            ? $customerCutoff
                            : $supplierCutoff;

                    if (
                        $cutoff
                        && $movement
                            ->movement_date
                            ->lte($cutoff)
                    ) {
                        return;
                    }

                    $entry = $this->cashEntry($movement, $side);
                    if ($movement->method === 'check' && $movement->check_status === 'bounced') {
                        // Keep the original and its reversal visible without changing
                        // the existing current-status accounting basis of the cash box.
                        $entry['status'] = 'bounced';
                        $entry['allocated'] = '0.0000';
                        $entry['unallocated'] = '0.0000';
                        $entries->push($entry, $this->returnedChequeEntry($movement, $entry));

                        return;
                    }

                    $entries->push($entry);
                });
        }

        PartySettlement::query()
            ->where('party_id', $party->id)
            ->where('status', PartySettlement::STATUS_POSTED)
            ->whereDate('settlement_date', '<=', $dateTo->toDateString())
            ->orderBy('settlement_date')
            ->orderBy('id')
            ->get()
            ->each(function (PartySettlement $settlement) use ($entries, $canSales, $canPurchases, $customerCutoff, $supplierCutoff): void {
                foreach (['customer' => $canSales, 'supplier' => $canPurchases] as $side => $visible) {
                    $cutoff = $side === 'customer' ? $customerCutoff : $supplierCutoff;

                    if (! $visible || ($cutoff && $settlement->settlement_date->lte($cutoff))) {
                        continue;
                    }

                    $entries->push($this->settlementEntry($settlement, $side));
                }
            });

        PartyAdjustment::query()
            ->with('document:id,number')
            ->where('party_id', $party->id)
            ->where('status', PartyAdjustment::STATUS_POSTED)
            ->whereDate('adjustment_date', '<=', $dateTo->toDateString())
            ->orderBy('adjustment_date')
            ->orderBy('id')
            ->get()
            ->each(function (PartyAdjustment $adjustment) use ($entries, $canSales, $canPurchases, $customerCutoff, $supplierCutoff): void {
                $visible = $adjustment->side === 'customer' ? $canSales : $canPurchases;
                $cutoff = $adjustment->side === 'customer' ? $customerCutoff : $supplierCutoff;

                if ($visible && ! ($cutoff && $adjustment->adjustment_date->lte($cutoff))) {
                    $entries->push($this->adjustmentEntry($adjustment));
                }
            });

        $entries =
            $entries
                ->sortBy(
                    fn (
                        array $entry,
                    ): string => $entry['date']
                        .'|'
                        .$entry['sort_key'],
                )
                ->values();

        $customerEntries =
            $entries->where(
                'side',
                'customer',
            );

        $supplierEntries =
            $entries->where(
                'side',
                'supplier',
            );

        $customerPosition =
            $this->positionAt(
                $customerEntries,
                $dateTo,
                'customer',
            );

        $supplierPosition =
            $this->positionAt(
                $supplierEntries,
                $dateTo,
                'supplier',
            );

        $customerAdvance =
            $this->availableAdvance(
                $party->id,
                'customer',
                $dateTo,
                $customerCutoff,
            );

        $supplierAdvance =
            $this->availableAdvance(
                $party->id,
                'supplier',
                $dateTo,
                $supplierCutoff,
            );

        $selected =
            $entries->filter(
                fn (
                    array $entry,
                ): bool => $scope === 'all'
                    || $entry['side']
                        === $scope,
            );

        $openingBalance =
            $selected
                ->filter(
                    function (
                        array $entry,
                    ) use (
                        $dateFrom,
                    ): bool {
                        $date =
                            Carbon::parse(
                                $entry['date'],
                            );

                        if (
                            $entry['type']
                            === 'opening_balance'
                        ) {
                            return $date
                                ->lte(
                                    $dateFrom,
                                );
                        }

                        return $date
                            ->lt(
                                $dateFrom,
                            );
                    },
                )
                ->sum(
                    fn (
                        array $entry,
                    ): float => $this->scopeEffect(
                        $entry,
                        $scope,
                    ),
                );

        $periodRows =
            $selected
                ->filter(
                    function (
                        array $entry,
                    ) use (
                        $dateFrom,
                        $dateTo,
                    ): bool {
                        $date =
                            Carbon::parse(
                                $entry['date'],
                            );

                        if (
                            $entry['type']
                            === 'opening_balance'
                            && $date
                                ->lte(
                                    $dateFrom,
                                )
                        ) {
                            return false;
                        }

                        return $date
                            ->gte(
                                $dateFrom,
                            )
                            && $date
                                ->lte(
                                    $dateTo,
                                );
                    },
                )
                ->values();

        if ($scope === 'all') {
            $periodRows = $this->collapseOffsetRows($periodRows);
        }

        $running =
            (float) $openingBalance;

        $rows =
            $periodRows
                ->map(
                    function (
                        array $entry,
                    ) use (
                        &$running,
                        $scope,
                    ): array {
                        $effect =
                            $this->scopeEffect(
                                $entry,
                                $scope,
                            );

                        $running +=
                            $effect;

                        return [
                            ...$entry,
                            'debit' => number_format(
                                max(
                                    $effect,
                                    0,
                                ),
                                4,
                                '.',
                                '',
                            ),
                            'credit' => number_format(
                                max(
                                    -$effect,
                                    0,
                                ),
                                4,
                                '.',
                                '',
                            ),
                            'balance' => number_format(
                                $running,
                                4,
                                '.',
                                '',
                            ),
                        ];
                    },
                )
                ->values();

        $invoiceTotal =
            $periodRows
                ->where(
                    'type',
                    'invoice',
                )
                ->sum(
                    fn (
                        array $entry,
                    ): float => (float) $entry['amount'],
                );

        $cashTotal =
            $periodRows
                ->where(
                    'type',
                    'cash',
                )
                ->where('status', '!=', 'bounced')
                ->sum(
                    fn (
                        array $entry,
                    ): float => (float) $entry['amount'],
                );

        /*
         * Aging uses today's open balances. The statement itself can be
         * filtered to a historical period, but current balance_due values
         * must not be presented as if they were a historical aging snapshot.
         */
        $agingAsOf =
            now()->endOfDay();

        $aging =
            $this->aging(
                $party->id,
                $scope,
                $canSales,
                $canPurchases,
                $agingAsOf,
            );

        $sides = [];

        foreach (['customer', 'supplier'] as $side) {
            $own = $entries->where('side', $side);
            $inPeriod = fn (array $entry): bool => Carbon::parse($entry['date'])->gte($dateFrom)
                && Carbon::parse($entry['date'])->lte($dateTo)
                && ! ($entry['type'] === 'opening_balance' && Carbon::parse($entry['date'])->lte($dateFrom));
            $before = fn (array $entry): bool => $entry['type'] === 'opening_balance'
                ? Carbon::parse($entry['date'])->lte($dateFrom)
                : Carbon::parse($entry['date'])->lt($dateFrom);
            $effect = fn (array $entry): float => $this->scopeEffect($entry, $side);
            $sum = fn ($rows): float => (float) $rows->sum($effect);
            $opening = $sum($own->filter($before));
            $period = $own->filter($inPeriod);
            $invoices = $sum($period->where('type', 'invoice'));
            $payments = $sum($period->where('type', 'cash')->where('status', '!=', 'bounced'));
            $settlements = $sum($period->where('type', 'settlement'));
            $closing = $this->positionAt($own, $dateTo, $side);

            $sides[$side] = array_map(
                fn (float $value): string => number_format($value, 4, '.', ''),
                [
                    'opening' => $opening,
                    'invoices' => $invoices,
                    'payments' => $payments,
                    'settlements' => $settlements,
                    'other' => $closing - $opening - $invoices - $payments - $settlements,
                    'closing' => $closing,
                ],
            );
        }

        $pendingSettlement = (float) PartySettlement::query()
            ->where('party_id', $party->id)
            ->where('status', PartySettlement::STATUS_PENDING)
            ->sum('amount');

        $reconciliation = [
            'customer_receivable' => number_format(max($customerPosition, 0), 4, '.', ''),
            'supplier_payable' => number_format(max($supplierPosition, 0), 4, '.', ''),
            'net' => number_format($customerPosition - $supplierPosition, 4, '.', ''),
            'nettable' => number_format(max(min($customerPosition, $supplierPosition) - $pendingSettlement, 0), 4, '.', ''),
            'pending_settlement' => number_format($pendingSettlement, 4, '.', ''),
            'auto_netting' => false,
        ];

        return response()->json([
            'party' => [
                'id' => $party->id,
                'type' => $party->type instanceof \BackedEnum
                    ? $party->type->value
                    : (string) $party->type,
                'name' => $party->company_name
                    ?: $party->name,
                'company_name' => $party->company_name,
                'contact_name' => $party->name,
                'email' => $party->email,
                'phone' => $party->phone,
                'tax_number' => $party->tax_number,
                'credit_limit' => $party->credit_limit,
                'address' => [
                    'line_1' => $party->address_line_1,
                    'line_2' => $party->address_line_2,
                    'city' => $party->city,
                    'state' => $party->state,
                    'postal_code' => $party->postal_code,
                    'country_code' => $party->country_code,
                ],
                'notes' => $party->notes,
                'roles' => $roles,
                'archived' => $party->trashed(),
            ],
            'scope' => $scope,
            'currency' => $currency,
            'period' => [
                'date_from' => $dateFrom->toDateString(),
                'date_to' => $dateTo->toDateString(),
            ],
            'summary' => [
                'opening_balance' => number_format(
                    (float) $openingBalance,
                    4,
                    '.',
                    '',
                ),
                'invoice_total' => number_format(
                    (float) $invoiceTotal,
                    4,
                    '.',
                    '',
                ),
                'cash_total' => number_format(
                    (float) $cashTotal,
                    4,
                    '.',
                    '',
                ),
                'closing_balance' => number_format(
                    (float) $running,
                    4,
                    '.',
                    '',
                ),
                'transaction_count' => $rows->count(),
            ],
            'positions' => [
                'customer' => number_format(
                    $customerPosition,
                    4,
                    '.',
                    '',
                ),
                'supplier' => number_format(
                    $supplierPosition,
                    4,
                    '.',
                    '',
                ),
                'net' => number_format(
                    $customerPosition
                    - $supplierPosition,
                    4,
                    '.',
                    '',
                ),
                'customer_advance' => number_format(
                    $customerAdvance,
                    4,
                    '.',
                    '',
                ),
                'supplier_advance' => number_format(
                    $supplierAdvance,
                    4,
                    '.',
                    '',
                ),
            ],
            'sides' => $sides,
            'reconciliation' => $reconciliation,
            'opening_balances' => [
                'customer' => $this->openingPayload(
                    $customerOpening,
                ),
                'supplier' => $this->openingPayload(
                    $supplierOpening,
                ),
            ],
            'rollups' => $this->rollups($party),
            'aging' => $aging,
            'aging_as_of' => $agingAsOf->toDateString(),
            'aging_breakdown' => [
                'customer' => $this->aging(
                    $party->id,
                    'customer',
                    $canSales,
                    false,
                    $agingAsOf,
                ),
                'supplier' => $this->aging(
                    $party->id,
                    'supplier',
                    false,
                    $canPurchases,
                    $agingAsOf,
                ),
            ],
            'transactions' => $this->withCarriedForward(
                $rows,
                (float) $openingBalance,
                $dateFrom,
                $scope,
                $currency,
            ),
            'permissions' => [
                'sales_view' => $canSales,
                'sales_manage' => FinanceAuthorization::allows(
                    $request->user(),
                    'finance.sales.manage',
                ),
                'purchases_view' => $canPurchases,
                'purchases_manage' => FinanceAuthorization::allows(
                    $request->user(),
                    'finance.purchases.manage',
                ),
                'cash_view' => $canCash,
                'cash_receive' => FinanceAuthorization::allows(
                    $request->user(),
                    'finance.cash.receive',
                ),
                'cash_pay' => FinanceAuthorization::allows(
                    $request->user(),
                    'finance.cash.pay',
                ),
                'party_edit' => $request->user()?->can(
                    'update',
                    $party,
                )
                    ?? false,
            ],
        ]);
    }

    public function updateOpeningBalances(
        Request $request,
        string $party,
    ): JsonResponse {
        $party = Party::withTrashed()
            ->findOrFail($party);

        abort_unless(
            $request->user()?->can(
                'update',
                $party,
            ),
            403,
        );

        $data = $request->validate([
            'customer' => [
                'sometimes',
                'array',
            ],
            'customer.amount' => [
                'required_with:customer',
                'numeric',
                'between:-999999999999,999999999999',
            ],
            'customer.as_of_date' => [
                'required_with:customer',
                'date_format:Y-m-d',
            ],
            'customer.notes' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'supplier' => [
                'sometimes',
                'array',
            ],
            'supplier.amount' => [
                'required_with:supplier',
                'numeric',
                'between:-999999999999,999999999999',
            ],
            'supplier.as_of_date' => [
                'required_with:supplier',
                'date_format:Y-m-d',
            ],
            'supplier.notes' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ]);

        foreach (
            [
                'customer',
                'supplier',
            ] as $side
        ) {
            if (
                ! array_key_exists(
                    $side,
                    $data,
                )
            ) {
                continue;
            }

            if (
                $side === 'customer'
                && ! FinanceAuthorization::allows(
                    $request->user(),
                    'finance.sales.manage',
                )
            ) {
                abort(403);
            }

            if (
                $side === 'supplier'
                && ! FinanceAuthorization::allows(
                    $request->user(),
                    'finance.purchases.manage',
                )
            ) {
                abort(403);
            }

            $existing =
                PartyOpeningBalance::query()
                    ->where(
                        'party_id',
                        $party->id,
                    )
                    ->where(
                        'side',
                        $side,
                    )
                    ->first();

            $before =
                $existing
                    ? [
                        'amount' => $existing->amount,
                        'as_of_date' => $existing
                            ->as_of_date
                            ?->format(
                                'Y-m-d',
                            ),
                        'notes' => $existing->notes,
                    ]
                    : null;

            $opening =
                PartyOpeningBalance::query()
                    ->updateOrCreate(
                        [
                            'party_id' => $party->id,
                            'side' => $side,
                        ],
                        [
                            'amount' => number_format(
                                (float) $data[
                                    $side
                                ]['amount'],
                                4,
                                '.',
                                '',
                            ),
                            'as_of_date' => $data[
                                    $side
                                ]['as_of_date'],
                            'notes' => $data[
                                    $side
                                ]['notes']
                                ?? null,
                            'updated_by' => $request
                                ->user()
                                ->id,
                        ],
                    );

            FinanceAuditEvent::create([
                'auditable_type' => 'PartyOpeningBalance',
                'auditable_id' => $opening->id,
                'action' => $existing
                        ? 'opening_balance_updated'
                        : 'opening_balance_created',
                'reason' => $opening->notes,
                'before_payload' => $before,
                'after_payload' => [
                    'party_id' => $party->id,
                    'side' => $side,
                    'amount' => $opening->amount,
                    'as_of_date' => $opening
                        ->as_of_date
                        ?->format(
                            'Y-m-d',
                        ),
                    'notes' => $opening->notes,
                ],
                'created_by' => $request
                    ->user()
                    ->id,
                'created_at' => now(),
            ]);
        }

        return response()->json([
            'message' => 'Opening balances updated.',
        ]);
    }

    public function deleteOpeningBalance(
        Request $request,
        string $party,
        string $side,
    ): Response {
        $party = Party::withTrashed()
            ->findOrFail($party);

        abort_unless(
            $request->user()?->can(
                'update',
                $party,
            ),
            403,
        );

        abort_unless(
            in_array(
                $side,
                [
                    'customer',
                    'supplier',
                ],
                true,
            ),
            404,
        );

        if (
            $side === 'customer'
            && ! FinanceAuthorization::allows(
                $request->user(),
                'finance.sales.manage',
            )
        ) {
            abort(403);
        }

        if (
            $side === 'supplier'
            && ! FinanceAuthorization::allows(
                $request->user(),
                'finance.purchases.manage',
            )
        ) {
            abort(403);
        }

        $opening =
            PartyOpeningBalance::query()
                ->where(
                    'party_id',
                    $party->id,
                )
                ->where(
                    'side',
                    $side,
                )
                ->firstOrFail();

        $before = [
            'party_id' => $party->id,
            'side' => $side,
            'amount' => $opening->amount,
            'as_of_date' => $opening
                ->as_of_date
                ?->format(
                    'Y-m-d',
                ),
            'notes' => $opening->notes,
        ];

        FinanceAuditEvent::create([
            'auditable_type' => 'PartyOpeningBalance',
            'auditable_id' => $opening->id,
            'action' => 'opening_balance_removed',
            'reason' => 'Opening balance removed from Party account.',
            'before_payload' => $before,
            'after_payload' => null,
            'created_by' => $request
                ->user()
                ->id,
            'created_at' => now(),
        ]);

        $opening->delete();

        return response()
            ->noContent();
    }

    private function openingEntry(
        PartyOpeningBalance $opening,
        string $side,
        string $currency,
    ): array {
        return [
            'id' => 'opening-'
                .$side
                .'-'
                .$opening->id,
            'source_id' => $opening->id,
            'side' => $side,
            'type' => 'opening_balance',
            'date' => $opening
                ->as_of_date
                ->format(
                    'Y-m-d',
                ),
            'reference' => $side === 'customer'
                    ? 'OPEN-CUSTOMER'
                    : 'OPEN-SUPPLIER',
            'description' => $opening->notes
                ?: (
                    $side
                    === 'customer'
                        ? 'Customer carried balance'
                        : 'Supplier carried balance'
                ),
            'amount' => number_format(
                abs(
                    (float) $opening
                        ->amount,
                ),
                4,
                '.',
                '',
            ),
            'currency' => $currency,
            'effect_customer' => $side === 'customer'
                    ? (float) $opening
                        ->amount
                    : 0.0,
            'effect_supplier' => $side === 'supplier'
                    ? (float) $opening
                        ->amount
                    : 0.0,
            'url' => null,
            'status' => 'opening',
            'method' => null,
            'sort_key' => '0-'
                .str_pad(
                    (string) $opening->id,
                    12,
                    '0',
                    STR_PAD_LEFT,
                ),
        ];
    }

    /**
     * Put the balance that existed before the selected period on the first line
     * of the statement, so the running balance can be followed from the top.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function withCarriedForward(
        Collection $rows,
        float $openingBalance,
        Carbon $dateFrom,
        string $scope,
        string $currency,
    ): Collection {
        if (abs($openingBalance) < 0.00005) {
            return $rows;
        }

        return $rows->prepend([
            'id' => 'carried-forward',
            'source_id' => 0,
            'side' => $scope === 'supplier' ? 'supplier' : 'customer',
            'type' => 'opening_balance',
            'date' => $dateFrom->format('Y-m-d'),
            'reference' => '',
            'description' => 'Balance brought forward',
            'amount' => number_format(abs($openingBalance), 4, '.', ''),
            'currency' => $currency,
            'debit' => number_format(max($openingBalance, 0), 4, '.', ''),
            'credit' => number_format(max(-$openingBalance, 0), 4, '.', ''),
            'balance' => number_format($openingBalance, 4, '.', ''),
            'url' => null,
            'status' => 'posted',
            'method' => null,
        ])->values();
    }

    private function documentEntry(
        FinancialDocument $document,
        string $side,
    ): array {
        return [
            'id' => 'document-'
                .$document->id,
            'source_id' => $document->id,
            'side' => $side,
            'type' => 'invoice',
            'date' => $document
                ->issue_date
                ->format(
                    'Y-m-d',
                ),
            'reference' => $document->number,
            'description' => $side === 'customer'
                    ? 'Sales invoice'
                    : 'Purchase invoice',
            'items' => $document->lines
                ->map(fn (FinancialDocumentLine $line): array => [
                    'description' => $line->description,
                    'quantity' => (string) $line->quantity,
                    'unit_price' => (string) $line->unit_price,
                    'line_subtotal' => (string) $line->line_subtotal,
                    'discount_percent' => (string) $line->discount_percent,
                    'line_discount' => (string) $line->line_discount,
                    'line_total' => (string) $line->line_total,
                ])
                ->values()
                ->all(),
            'amount' => $document->total,
            'balance_due' => $document->balance_due,
            'currency' => $document->currency,
            'effect_customer' => $side === 'customer'
                    ? (float) $document
                        ->total
                    : 0.0,
            'effect_supplier' => $side === 'supplier'
                    ? (float) $document
                        ->total
                    : 0.0,
            'url' => $side === 'customer'
                    ? '/app/invoices/sales/'
                        .$document->id
                    : '/app/invoices/purchases/'
                        .$document->id,
            'status' => $document->status,
            'method' => null,
            'sort_key' => '1-'
                .str_pad(
                    (string) $document->id,
                    12,
                    '0',
                    STR_PAD_LEFT,
                ),
        ];
    }

    /**
     * One side's half of an approved settlement, shown as a payment-like line.
     *
     * @return array<string, mixed>
     */
    private function settlementEntry(PartySettlement $settlement, string $side): array
    {
        $amount = (float) $settlement->amount;

        return [
            'id' => 'settlement-'.$settlement->id.'-'.$side,
            'source_id' => $settlement->id,
            'side' => $side,
            'type' => 'settlement',
            'date' => $settlement->settlement_date->format('Y-m-d'),
            'reference' => $settlement->agreement_reference,
            'description' => 'Agreed settlement against the '.($side === 'customer' ? 'supplier' : 'customer').' account',
            'amount' => $settlement->amount,
            'currency' => $settlement->currency,
            'effect_customer' => $side === 'customer' ? -$amount : 0.0,
            'effect_supplier' => $side === 'supplier' ? -$amount : 0.0,
            'url' => null,
            'status' => $settlement->status,
            'method' => 'settlement',
            'sort_key' => '3-'.str_pad((string) $settlement->id, 12, '0', STR_PAD_LEFT),
        ];
    }

    /**
     * A posted difference entry ("قيد فروقات"); it moves only its own side.
     *
     * @return array<string, mixed>
     */
    private function adjustmentEntry(PartyAdjustment $adjustment): array
    {
        return [
            'id' => 'adjustment-'.$adjustment->id,
            'source_id' => $adjustment->id,
            'side' => $adjustment->side,
            'type' => 'adjustment',
            'date' => $adjustment->adjustment_date->format('Y-m-d'),
            'reference' => $adjustment->number,
            'description' => $adjustment->document
                ? $adjustment->reason.' — '.$adjustment->document->number
                : $adjustment->reason,
            'amount' => $adjustment->amount,
            'currency' => $adjustment->currency,
            'effect_customer' => $adjustment->customerEffect(),
            'effect_supplier' => $adjustment->supplierEffect(),
            'url' => null,
            'status' => $adjustment->status,
            'method' => null,
            'return_id' => $adjustment->return_request_id,
            'editable' => ! $adjustment->return_request_id && $adjustment->status === PartyAdjustment::STATUS_POSTED && $adjustment->offset_group === null,
            'offset_group' => $adjustment->offset_group,
            'document_number' => $adjustment->document?->number,
            'adjustment_reason' => $adjustment->reason,
            'adjustment_notes' => $adjustment->notes,
            'sort_key' => '4-'.str_pad((string) $adjustment->id, 12, '0', STR_PAD_LEFT),
        ];
    }

    private function cashEntry(
        CashMovement $movement,
        string $side,
    ): array {
        $customerEffect =
            $side === 'customer'
                ? (
                    $movement->direction
                    === 'incoming'
                        ? -(
                            (float) $movement
                                ->amount
                        )
                        : (float) $movement
                            ->amount
                )
                : 0.0;

        $supplierEffect =
            $side === 'supplier'
                ? (
                    $movement->direction
                    === 'outgoing'
                        ? -(
                            (float) $movement
                                ->amount
                        )
                        : (float) $movement
                            ->amount
                )
                : 0.0;

        return [
            'id' => 'cash-'
                .$movement->id,
            'source_id' => $movement->id,
            'side' => $side,
            'type' => 'cash', 'refund_of_id' => $movement->refund_of_id,
            'date' => $movement
                ->movement_date
                ->format(
                    'Y-m-d',
                ),
            'reference' => $movement->number,
            'description' => $movement->reference
                ?: $movement->category,
            'amount' => $movement->amount,
            'currency' => $movement->currency,
            'effect_customer' => $customerEffect,
            'effect_supplier' => $supplierEffect,
            'url' => $movement->direction
                    === 'incoming'
                    ? '/app/receipts/'
                        .$movement->id
                    : '/app/payments/'
                        .$movement->id,
            'status' => $movement->status,
            'method' => $movement->method,
            'check_number' => $movement->check_number,
            'check_status' => $movement->check_status,
            'allocated' => number_format(
                (float) (
                    $movement
                        ->allocated_total
                    ?? 0
                ),
                4,
                '.',
                '',
            ),
            'unallocated' => number_format(
                max(
                    ($movement->category === 'refund' ? 0 : (float) $movement->amount - (float) $movement->refunded_advance)
                    - (float) (
                        $movement
                            ->allocated_total
                        ?? 0
                    ),
                    0,
                ),
                4,
                '.',
                '',
            ),
            'sort_key' => '2-'
                .str_pad(
                    (string) $movement->id,
                    12,
                    '0',
                    STR_PAD_LEFT,
                ),
        ];
    }

    /** @param array<string, mixed> $original */
    private function returnedChequeEntry(CashMovement $movement, array $original): array
    {
        return [
            ...$original,
            'id' => 'cheque-return-'.$movement->id,
            'type' => 'cheque_return',
            'description' => 'Returned cheque',
            'status' => 'bounced',
            'effect_customer' => -$original['effect_customer'],
            'effect_supplier' => -$original['effect_supplier'],
            'returned_on' => $movement->check_returned_on?->toDateString(),
            'return_reason' => $movement->check_return_reason,
            'allocated' => '0.0000',
            'unallocated' => '0.0000',
            'sort_key' => $original['sort_key'].'-return',
        ];
    }

    private function movementSide(
        CashMovement $movement,
    ): ?string {
        if (
            $movement->category
            === 'customer_receipt'
        ) {
            return 'customer';
        }

        if (
            $movement->category
            === 'supplier_payment'
        ) {
            return 'supplier';
        }

        if (
            $movement->category
            === 'refund'
        ) {
            return $movement->direction
                === 'outgoing'
                    ? 'customer'
                    : 'supplier';
        }

        return null;
    }

    /**
     * A balanced invoice offset is one non-cash event in the combined statement.
     * Keep raw entries for side positions and preserve unmatched entries (for example,
     * when permissions or different opening-balance cutoffs hide one side).
     */
    private function collapseOffsetRows(Collection $entries): Collection
    {
        $keyFor = static fn (array $entry): string => $entry['offset_group'].'|'.$entry['date'].'|'.$entry['currency'];
        $groups = $entries->filter(fn (array $entry): bool => ! empty($entry['offset_group']))->groupBy($keyFor);
        $merged = [];

        foreach ($groups as $key => $group) {
            $customer = round((float) $group->sum('effect_customer'), 4);
            $supplier = round((float) $group->sum('effect_supplier'), 4);
            if ($customer >= 0 || abs($customer - $supplier) > 0.00005) {
                continue;
            }

            $first = $group->first();
            $merged[$key] = [
                ...$first,
                'id' => 'offset-'.$key,
                'side' => 'both',
                'type' => 'offset',
                'reference' => $group->pluck('reference')->implode(' / '),
                'description' => $group->pluck('document_number')->filter()->unique()->implode(' / '),
                'offset_sale_numbers' => $group->where('side', 'customer')->pluck('document_number')->filter()->unique()->values()->all(),
                'offset_purchase_numbers' => $group->where('side', 'supplier')->pluck('document_number')->filter()->unique()->values()->all(),
                'amount' => number_format(-$customer, 4, '.', ''),
                'effect_customer' => $customer,
                'effect_supplier' => $supplier,
                'editable' => false,
            ];
        }

        return $entries->map(function (array $entry) use ($keyFor, &$merged): ?array {
            if (empty($entry['offset_group'])) {
                return $entry;
            }

            $key = $keyFor($entry);
            if (! array_key_exists($key, $merged)) {
                return $entry;
            }

            $row = $merged[$key];
            $merged[$key] = null;

            return $row;
        })->filter()->values();
    }

    private function scopeEffect(
        array $entry,
        string $scope,
    ): float {
        $customer =
            (float) (
                $entry[
                    'effect_customer'
                ]
                ?? 0
            );

        $supplier =
            (float) (
                $entry[
                    'effect_supplier'
                ]
                ?? 0
            );

        return match ($scope) {
            'customer' => $customer,
            'supplier' => $supplier,
            default => $customer
                - $supplier,
        };
    }

    private function positionAt(
        Collection $entries,
        Carbon $date,
        string $scope,
    ): float {
        return (float) $entries
            ->filter(
                fn (
                    array $entry,
                ): bool => Carbon::parse(
                    $entry['date'],
                )->lte($date),
            )
            ->sum(
                fn (
                    array $entry,
                ): float => $this->scopeEffect(
                    $entry,
                    $scope,
                ),
            );
    }

    private function availableAdvance(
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
                    ($movement->category === 'refund' ? 0 : (float) $movement->amount - (float) $movement->refunded_advance)
                    - (float) (
                        $movement
                            ->allocated_total
                        ?? 0
                    ),
                    0,
                ),
            );
    }

    private function aging(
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

    private function openingPayload(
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
    private function rollups(Party $party): array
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
