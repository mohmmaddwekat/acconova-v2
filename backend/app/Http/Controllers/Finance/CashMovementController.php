<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\CashAllocation;
use App\Models\CashMovement;
use App\Models\FinanceAuditEvent;
use App\Services\Finance\CashMovementService;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Governance\ApprovalWorkflowService;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CashMovementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');

        $data = $request->validate([
            'direction' => ['nullable', Rule::in(['incoming', 'outgoing'])],
            'status' => ['nullable', Rule::in(['draft', 'posted', 'reversed'])],
            'category' => ['nullable', 'string', 'max:48'],
            'party_id' => ['nullable', 'integer'],
            'petty' => ['sometimes', 'boolean'],
            'petty_currency' => ['nullable', 'regex:/^[A-Z]{3}$/'],
            'misc' => ['sometimes', 'boolean'],
            'exclude_petty' => ['sometimes', 'boolean'],
            'government' => ['sometimes', 'boolean'],
            'method' => ['nullable', 'string', 'max:32'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'min_amount' => ['nullable', 'numeric', 'min:0'],
            'max_amount' => ['nullable', 'numeric', 'min:0'],
            'sort' => ['nullable', Rule::in(['number', 'date', 'party', 'category', 'method', 'reference', 'amount', 'status'])],
            'sort_direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'search' => ['nullable', 'string', 'max:120'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:10,100'],
        ]);

        $filtered = CashMovement::query()
            /* Walk-in (متفرقات) receipts live on their own page, not in the normal receipts list. */
            ->where('is_misc_sale', $request->boolean('misc'))
            ->when($data['direction'] ?? null, fn ($query, $direction) => $query->where('direction', $direction))
            ->when(
                $data['status'] ?? null,
                fn ($query, $status) => $query->where('status', $status),
                /* Reversed movements and their reversal entries live in the finance archive. */
                fn ($query) => $query->where('status', '!=', 'reversed')->whereNull('reversal_of_id'),
            )
            ->when($data['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->when($data['party_id'] ?? null, fn ($query, $partyId) => $query->where('party_id', $partyId))
            ->when($data['petty'] ?? false, fn ($query) => $query->whereNull('party_id')->whereNull('reversal_of_id')
                ->whereIn('category', PettyExpenseController::CATEGORIES)
                ->when($data['petty_currency'] ?? null, fn ($q, $currency) => $q->where('currency', $currency)))
            ->when($data['exclude_petty'] ?? false, fn ($query) => $query->whereNot(fn ($inner) => $inner->whereNull('party_id')->whereIn('category', PettyExpenseController::CATEGORIES)))
            ->when($data['government'] ?? false, fn ($query) => $query->whereIn('category', ['tax_payment', 'government_fee']))
            ->when($data['method'] ?? null, fn ($query, $method) => $query->where('method', $method))
            ->when($data['date_from'] ?? null, fn ($query, $date) => $query->whereDate('movement_date', '>=', $date))
            ->when($data['date_to'] ?? null, fn ($query, $date) => $query->whereDate('movement_date', '<=', $date))
            ->when($data['min_amount'] ?? null, fn ($query, $amount) => $query->where('amount', '>=', $amount))
            ->when($data['max_amount'] ?? null, fn ($query, $amount) => $query->where('amount', '<=', $amount))
            ->when($data['search'] ?? null, function ($query, $search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner
                        ->where('number', 'like', '%'.$search.'%')
                        ->orWhere('reference', 'like', '%'.$search.'%')
                        ->orWhere('notes', 'like', '%'.$search.'%')
                        ->orWhere('cost_center', 'like', '%'.$search.'%')
                        ->orWhereHas('party', fn ($party) => $party
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhere('company_name', 'like', '%'.$search.'%'));
                });
            });

        /*
         * The summary is aggregated in SQL instead of loading every matching
         * movement into memory.
         */
        $summaryGroups = (clone $filtered)
            ->toBase()
            ->reorder()
            ->selectRaw('direction, status, method, check_status, (reversal_of_id is null) as is_original, count(*) as row_count, sum(amount) as total_amount')
            ->groupBy('direction', 'status', 'method', 'check_status', 'is_original')
            ->get();
        $query = (clone $filtered)
            ->with([
                'party:id,name,company_name',
                'allocations.document:id,number',
            ])
            ->withSum(
                'allocations as allocated_total',
                'amount',
            )
            ->tap(function ($query) use ($data): void {
                $columns = [
                    'number' => 'number',
                    'date' => 'movement_date',
                    'category' => 'category',
                    'method' => 'method',
                    'reference' => 'reference',
                    'amount' => 'amount',
                    'status' => 'status',
                ];
                $sort = $data['sort'] ?? null;
                $direction = ($data['sort_direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

                if ($sort === 'party') {
                    $query->orderByRaw('(select coalesce(nullif(parties.company_name, ""), parties.name) from parties where parties.id = cash_movements.party_id) '.$direction)->orderByDesc('id');
                } elseif ($sort !== null && isset($columns[$sort])) {
                    $query->orderBy($columns[$sort], $direction)->orderByDesc('id');
                } else {
                    $query->latest('movement_date')->latest('id');
                }
            });

        $effectivePostedGroups = $summaryGroups
            ->where('status', 'posted')
            ->where('is_original', 1)
            ->filter(
                fn (object $group): bool => $group->method !== 'check'
                    || ! in_array($group->check_status, ['bounced', 'cancelled'], true),
            );
        $paginator = $query->paginate($data['per_page'] ?? 20);
        $draftIds = $paginator->getCollection()->where('status', 'draft')->pluck('id');
        $pending = ($request->boolean('petty') && $draftIds->isNotEmpty())
            ? DB::table('approval_requests')
                ->where('organization_id', app(TenantContext::class)->id())
                ->where('subject_type', 'cash_movement')->where('status', 'pending')
                ->whereIn('subject_id', $draftIds)->pluck('subject_id')->flip()
            : collect();

        return response()->json([
            'data' => collect($paginator->items())->map(fn (CashMovement $movement): array => [
                ...$this->row($movement),
                ...($request->boolean('petty') ? ['has_pending_approval' => $pending->has($movement->id)] : []),
            ])->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'summary' => [
                'count' => (int) $summaryGroups->sum('row_count'),
                'posted_incoming' => number_format(
                    (float) $effectivePostedGroups->where('direction', 'incoming')->sum('total_amount'),
                    4,
                    '.',
                    '',
                ),
                'posted_outgoing' => number_format(
                    (float) $effectivePostedGroups->where('direction', 'outgoing')->sum('total_amount'),
                    4,
                    '.',
                    '',
                ),
                'drafts' => (int) $summaryGroups->where('status', 'draft')->sum('row_count'),
                'reversed' => (int) $summaryGroups->where('status', 'reversed')->sum('row_count'),
                'methods' => $effectivePostedGroups
                    ->groupBy('method')
                    ->map(
                        fn ($groups): array => [
                            'count' => (int) $groups->sum('row_count'),
                            'amount' => number_format((float) $groups->sum('total_amount'), 4, '.', ''),
                        ],
                    )
                    ->all(),
            ],
        ]);
    }

    public function show(Request $request, string $movement): JsonResponse
    {
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');
        $movement = CashMovement::query()->findOrFail($movement);
        $movement->load([
            'party.roles',
            'governmentObligation.taxRule',
            'department',
            'allocations.document.party',
        ]);

        return response()->json([
            'data' => $this->detail($movement),
            'audit' => FinanceAuditEvent::query()
                ->where('auditable_type', 'CashMovement')
                ->where('auditable_id', $movement->id)
                ->latest('id')
                ->limit(100)
                ->get()
                ->map(fn (FinanceAuditEvent $event) => [
                    'id' => $event->id,
                    'action' => $event->action,
                    'reason' => $event->reason,
                    'created_at' => $event->created_at?->toIso8601String(),
                ]),
        ]);
    }

    /**
     * Received cheques still on hand, offered when paying by endorsing a cheque.
     */
    public function chequesOnHand(Request $request, CashMovementService $service): JsonResponse
    {
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');

        $data = $request->validate([
            'exclude_id' => ['nullable', 'integer'],
        ]);

        return response()->json([
            'data' => $service->chequesOnHand($data['exclude_id'] ?? null)
                ->map(fn (CashMovement $movement): array => [
                    'id' => $movement->id,
                    'number' => $movement->number,
                    'amount' => $movement->amount,
                    'currency' => $movement->currency,
                    'check_number' => $movement->check_number,
                    'check_bank' => $movement->check_bank,
                    'check_due_date' => $movement->check_due_date?->format('Y-m-d'),
                    'party_name' => $movement->party?->company_name ?: $movement->party?->name,
                ])
                ->values(),
        ]);
    }

    public function duplicateCheck(Request $request): JsonResponse
    {
        FinanceAuthorization::authorize(
            $request->user(),
            'finance.cash.view',
        );

        $data = $request->validate([
            'direction' => [
                'required',
                Rule::in([
                    'incoming',
                    'outgoing',
                ]),
            ],
            'party_id' => ['nullable', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'movement_date' => ['required', 'date_format:Y-m-d'],
            'method' => ['required', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:160'],
            'exclude_id' => ['nullable', 'integer'],
        ]);

        $date = Carbon::parse(
            $data['movement_date'],
        );

        $query = CashMovement::query()
            ->where('direction', $data['direction'])
            ->whereIn('status', [
                'draft',
                'posted',
            ])
            ->whereBetween('movement_date', [
                $date->copy()->subDays(3)->toDateString(),
                $date->copy()->addDays(3)->toDateString(),
            ])
            ->whereRaw(
                'ABS(amount - ?) <= 0.0001',
                [(float) $data['amount']],
            );

        if (! empty($data['party_id'])) {
            $query->where(
                'party_id',
                (int) $data['party_id'],
            );
        }

        if (! empty($data['exclude_id'])) {
            $query->where(
                'id',
                '!=',
                (int) $data['exclude_id'],
            );
        }

        $candidates = $query
            ->latest('movement_date')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (CashMovement $movement): array => [
                'id' => $movement->id,
                'number' => $movement->number,
                'status' => $movement->status,
                'movement_date' => $movement->movement_date?->format('Y-m-d'),
                'amount' => $movement->amount,
                'method' => $movement->method,
                'reference' => $movement->reference,
                'party_id' => $movement->party_id,
                'same_method' => $movement->method === $data['method'],
                'same_reference' => ! empty($data['reference'])
                    && $movement->reference === $data['reference'],
            ])
            ->values();

        return response()->json([
            'data' => $candidates,
        ]);
    }

    public function store(Request $request, CashMovementService $service): JsonResponse
    {
        FinanceAuthorization::authorize($request->user(), 'finance.cash.view');

        $data = $this->validatedMovement($request);
        $this->authorizeDirection($request, $data['direction']);
        $movement = $service->createDraft($data, $request->user()->id);

        return response()->json(['data' => $this->detail($movement)], 201);
    }

    public function update(Request $request, string $movement, CashMovementService $service): JsonResponse
    {
        $movement = CashMovement::query()->findOrFail($movement);
        $this->authorizeDirection($request, $movement->direction);
        $data = $this->validatedMovement($request, $movement->direction, $movement->method);
        $movement = $service->updateDraft($movement, $data, $request->user()->id);

        return response()->json(['data' => $this->detail($movement)]);
    }

    public function post(
        Request $request,
        string $movement,
        CashMovementService $service,
        ApprovalWorkflowService $approvals,
    ): JsonResponse {
        $movement = CashMovement::query()->findOrFail($movement);
        $this->authorizeDirection($request, $movement->direction);

        $data = $request->validate([
            'acknowledge_duplicate' => ['sometimes', 'boolean'],
        ]);

        $duplicateQuery = CashMovement::query()
            ->where('id', '!=', $movement->id)
            ->where('direction', $movement->direction)
            ->whereIn('status', [
                'draft',
                'posted',
            ])
            ->whereBetween('movement_date', [
                $movement->movement_date
                    ->copy()
                    ->subDays(3)
                    ->toDateString(),
                $movement->movement_date
                    ->copy()
                    ->addDays(3)
                    ->toDateString(),
            ])
            ->whereRaw(
                'ABS(amount - ?) <= 0.0001',
                [(float) $movement->amount],
            );

        if ($movement->party_id) {
            $duplicateQuery->where(
                'party_id',
                $movement->party_id,
            );
        }

        /*
         * A correction draft intentionally resembles the movement it replaces.
         * The source movement must not block its own correction as a duplicate,
         * while every other similar movement remains protected by the guard.
         */
        if ($movement->corrected_from_id) {
            $duplicateQuery->where(
                'id',
                '!=',
                $movement->corrected_from_id,
            );
        }

        $duplicates = $duplicateQuery
            ->latest('movement_date')
            ->latest('id')
            ->limit(5)
            ->get([
                'id',
                'number',
                'movement_date',
                'amount',
                'method',
                'reference',
            ]);

        if (
            $duplicates->isNotEmpty()
            && ! (bool) (
                $data['acknowledge_duplicate']
                ?? false
            )
        ) {
            throw ValidationException::withMessages([
                'duplicate' => [
                    'Possible duplicate cash movement detected: '
                    .$duplicates
                        ->pluck('number')
                        ->filter()
                        ->join(', ')
                    .'. Review the similar movement(s) and explicitly acknowledge before posting.',
                ],
            ]);
        }

        $approvals->assertPaymentApproved(
            $movement,
            $request->user()->id,
        );

        $movement = $service->post($movement, $request->user()->id);

        return response()->json(['data' => $this->detail($movement)]);
    }

    public function reverse(Request $request, string $movement, CashMovementService $service): JsonResponse
    {
        FinanceAuthorization::authorize($request->user(), 'finance.cash.correct');
        $movement = CashMovement::query()->findOrFail($movement);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $reversal = $service->reverse($movement, $data['reason'], $request->user()->id);

        return response()->json(['data' => $this->detail($reversal)], 201);
    }

    public function correct(Request $request, string $movement, CashMovementService $service): JsonResponse
    {
        FinanceAuthorization::authorize($request->user(), 'finance.cash.correct');
        $movement = CashMovement::query()->findOrFail($movement);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $replacement = $service->startCorrection($movement, $data['reason'], $request->user()->id);

        return response()->json(['data' => $this->detail($replacement)], 201);
    }

    public function checkStatus(Request $request, string $movement, CashMovementService $service): JsonResponse
    {
        FinanceAuthorization::authorize($request->user(), 'finance.cash.correct');
        $movement = CashMovement::query()->findOrFail($movement);
        $data = $request->validate([
            'status' => ['required', Rule::in(['pending', 'cleared', 'bounced', 'cancelled'])],
        ]);

        $movement = $service->updateCheckStatus($movement, $data['status'], $request->user()->id);

        return response()->json(['data' => $this->detail($movement)]);
    }

    /** @return array<string, mixed> */
    /**
     * @param  string|null  $currentMethod  The method the edited movement already uses; it stays allowed
     *                                      even if workspace settings no longer list it (for example imported records).
     */
    private function validatedMovement(Request $request, ?string $forcedDirection = null, ?string $currentMethod = null): array
    {
        $data = $request->validate([
            'direction' => [$forcedDirection ? 'sometimes' : 'required', Rule::in(['incoming', 'outgoing'])],
            'party_id' => ['nullable', 'integer'],
            'government_obligation_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'category' => ['required', Rule::in([
                'customer_receipt',
                'supplier_payment',
                'raw_material',
                'goods_for_resale',
                'packaging',
                'operating_expense',
                'rent',
                'utilities',
                'shipping_customs',
                'maintenance',
                'marketing',
                'tax_payment',
                'government_fee',
                'loan',
                'capital',
                'asset_purchase',
                'asset_sale',
                'refund',
                'other_income',
                'other_expense',
                'other',
            ])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'movement_date' => ['required', 'date_format:Y-m-d'],
            'method' => ['required', Rule::in(['cash', 'bank_transfer', 'check', 'card', 'electronic_wallet', 'direct_debit', 'other'])],
            'account_label' => ['nullable', 'string', 'max:160'],
            'branch_label' => ['nullable', 'string', 'max:120'],
            'cost_center' => ['nullable', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:160'],
            'check_number' => ['nullable', 'required_if:method,check', 'string', 'max:120'],
            'check_bank' => ['nullable', 'required_if:method,check', 'string', 'max:160'],
            'check_due_date' => ['nullable', 'required_if:method,check', 'date_format:Y-m-d'],
            'check_status' => ['nullable', Rule::in(['pending', 'cleared', 'bounced', 'cancelled'])],
            'method_details' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'allocations' => ['sometimes', 'array', 'max:250'],
            'allocations.*.financial_document_id' => ['required', 'integer'],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
        ]);

        if ($forcedDirection) {
            $data['direction'] = $forcedDirection;
        }

        $organization = app(TenantContext::class)->organization();
        $preferences = $organization->preferences ?? [];
        $allowedMethods = array_values($preferences['payment_methods'] ?? [
            'bank_transfer',
            'card',
            'cash',
            'check',
        ]);

        if (! in_array($data['method'], $allowedMethods, true) && $data['method'] !== $currentMethod) {
            throw ValidationException::withMessages([
                'method' => [app()->getLocale() === 'ar'
                    ? 'طريقة الدفع هذه غير مفعّلة في إعدادات مساحة العمل.'
                    : 'This payment method is disabled in workspace settings.'],
            ]);
        }

        if (
            $data['method'] === 'check'
            && ($preferences['validate_check_date'] ?? true)
            && ! empty($data['check_due_date'])
            && ! empty($data['movement_date'])
            && $data['check_due_date'] < $data['movement_date']
        ) {
            throw ValidationException::withMessages([
                'check_due_date' => ['Check due date cannot be earlier than the movement date.'],
            ]);
        }

        $data['currency'] = strtoupper((string) ($preferences['currency'] ?? 'ILS'));
        $data['check_status'] = ($data['method'] ?? null) === 'check'
            ? 'pending'
            : null;

        if (in_array($data['category'], ['customer_receipt', 'supplier_payment'], true) && empty($data['party_id'])) {
            throw ValidationException::withMessages([
                'party_id' => ['A saved customer or supplier is required for invoice settlements and advance balances.'],
            ]);
        }

        return $data;
    }

    private function authorizeDirection(Request $request, string $direction): void
    {
        FinanceAuthorization::authorize(
            $request->user(),
            $direction === 'incoming' ? 'finance.cash.receive' : 'finance.cash.pay',
        );
    }

    /** @return array<string, mixed> */
    private function row(CashMovement $movement): array
    {
        return [
            'id' => $movement->id,
            'number' => $movement->number,
            'direction' => $movement->direction,
            'status' => $movement->status,
            'category' => $movement->category,
            'cost_center' => $movement->cost_center,
            'party' => $movement->party ? [
                'id' => $movement->party->id,
                'name' => $movement->party->company_name ?: $movement->party->name,
            ] : null,
            'amount' => $movement->amount,
            'currency' => $movement->currency,
            'movement_date' => $movement->movement_date->format('Y-m-d'),
            'method' => $movement->method,
            'reference' => $movement->reference,
            'notes' => $movement->notes,
            'allocated_total' => number_format(
                (float) (
                    $movement->allocated_total
                    ?? $movement->allocations->sum(
                        fn ($allocation): float => (float) $allocation->amount,
                    )
                ),
                4,
                '.',
                '',
            ),
            'unallocated_total' => number_format(
                max(
                    ($movement->category === 'refund' ? 0 : (float) $movement->amount - (float) $movement->refunded_advance)
                    - (float) (
                        $movement->allocated_total
                        ?? $movement->allocations->sum(
                            fn ($allocation): float => (float) $allocation->amount,
                        )
                    ),
                    0,
                ),
                4,
                '.',
                '',
            ),
            'applied_to' => $movement->allocations
                ->map(
                    fn ($allocation): array => [
                        'document_id' => $allocation->financial_document_id,
                        'document_number' => $allocation->document?->number,
                        'amount' => $allocation->amount,
                    ],
                )
                ->values(),
            'check_number' => $movement->check_number,
            'check_due_date' => $movement->check_due_date?->format('Y-m-d'),
            'check_status' => $movement->check_status,
        ];
    }

    /** @return array<string, mixed> */
    private function detail(CashMovement $movement): array
    {
        return [
            ...$this->row($movement),
            'party_id' => $movement->party_id,
            'government_obligation_id' => $movement->government_obligation_id,
            'department_id' => $movement->department_id,
            'corrected_from_id' => $movement->corrected_from_id,
            'reversal_of_id' => $movement->reversal_of_id,
            'account_label' => $movement->account_label,
            'branch_label' => $movement->branch_label,
            'cost_center' => $movement->cost_center,
            'check_bank' => $movement->check_bank,
            'method_details' => $movement->method_details,
            'notes' => $movement->notes,
            'correction_reason' => $movement->correction_reason,
            'posted_at' => $movement->posted_at?->toIso8601String(),
            'allocations' => $movement->allocations->map(fn ($allocation) => [
                'id' => $allocation->id,
                'financial_document_id' => $allocation->financial_document_id,
                'document_number' => $allocation->document?->number,
                'document_total' => $allocation->document?->total,
                'document_balance_due' => $this->availableInvoiceBalance($movement, $allocation),
                'amount' => $allocation->amount,
            ])->values(),
            'government_obligation' => $movement->governmentObligation ? [
                'id' => $movement->governmentObligation->id,
                'title' => $movement->governmentObligation->title,
                'authority_name' => $movement->governmentObligation->authority_name,
                'balance_due' => $movement->governmentObligation->balance_due,
            ] : null,
        ];
    }

    /**
     * Balance a draft can still allocate to the invoice. A correction draft
     * replaces its posted source, whose allocation is reversed on posting, so
     * that amount counts as available again.
     */
    private function availableInvoiceBalance(CashMovement $movement, CashAllocation $allocation): ?string
    {
        $balance = $allocation->document?->balance_due;

        if ($balance === null || $movement->status !== 'draft' || ! $movement->corrected_from_id) {
            return $balance;
        }

        $released = (float) CashAllocation::query()
            ->where('cash_movement_id', $movement->corrected_from_id)
            ->where('financial_document_id', $allocation->financial_document_id)
            ->sum('amount');

        return number_format((float) $balance + $released, 4, '.', '');
    }
}
