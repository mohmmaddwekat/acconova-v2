<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Staff\StaffController;
use App\Models\CashMovement;
use App\Models\FinancePartnerEntry;
use App\Models\FinanceSavingsEntry;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Party;
use App\Models\ProductionRun;
use App\Models\StaffEntry;
use App\Models\StaffMember;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Finance\PartnerCashEntries;
use App\Services\Finance\QuickEntryService;
use App\Services\Finance\SettlementDiscountService;
use App\Services\Parties\PartyBalanceSummary;
use App\Support\ProductionRunAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class QuickEntryController extends Controller
{
    public function store(Request $request, QuickEntryService $service): JsonResponse
    {
        // Each row type is authorized again inside the service.
        abort_unless($request->user() !== null, 403);

        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:100'],
            'rows.*.type' => ['required', Rule::in(['sale', 'purchase', 'misc', 'receipt', 'payment', 'petty', 'prod', 'staff', 'attendance', 'partner', 'savings', 'tax', 'cheque_return'])],
            'rows.*.movement_id' => ['nullable', 'integer', 'min:1'],
            'rows.*.return_confirmed' => ['nullable', 'boolean'],
            'rows.*.attendance_status' => ['nullable', Rule::in(['present', 'absent'])],
            'rows.*.financial_kind' => ['nullable', 'string', 'max:32'],
            'rows.*.financial_method' => ['nullable', Rule::in(['cash', 'bank_transfer', 'check'])],
            'rows.*.category' => ['nullable', 'string', 'max:60'],
            'rows.*.item' => ['nullable', 'string', 'max:80'],
            'rows.*.amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'rows.*.notes' => ['nullable', 'string', 'max:1000'],
            'rows.*.product_id' => ['nullable', 'integer'],
            'rows.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'rows.*.staff_id' => ['nullable', 'integer'],
            'rows.*.overtime_hours' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'rows.*.extra_pieces' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'rows.*.extra_piece_rate' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'rows.*.overtime_rate' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'rows.*.day_amount_override' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'rows.*.deduction_override' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'rows.*.staff_kind' => ['nullable', Rule::in(['payment', 'bonus', 'allowance', 'deduction', 'advance'])],
            'rows.*.warehouse_id' => ['nullable', 'integer'],
            'rows.*.affects_stock' => ['nullable', 'boolean'],
            'rows.*.allow_duplicate' => ['nullable', 'boolean'],
            'rows.*.settlement_discount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'rows.*.date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'rows.*.reference' => ['nullable', 'string', 'max:96'],
            'rows.*.party_id' => ['nullable', 'integer'],
            'rows.*.lines' => ['nullable', 'array', 'max:250'],
            'rows.*.lines.*.product_id' => ['required', 'integer'],
            'rows.*.lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'rows.*.lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'rows.*.discount_type' => ['nullable', Rule::in(['percent', 'fixed'])],
            'rows.*.tax_rule_id' => ['nullable', 'integer'],
            'rows.*.discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'rows.*.payment' => ['nullable', 'array'],
            'rows.*.payment.amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'rows.*.payment.full' => ['nullable', 'boolean'],
            'rows.*.payment.method' => ['nullable', Rule::in(['cash', 'transfer', 'check'])],
            'rows.*.payment.endorsed_movement_id' => ['nullable', 'integer'],
            'rows.*.payment.check_number' => ['nullable', 'string', 'max:120'],
            'rows.*.payment.check_bank' => ['nullable', 'string', 'max:120'],
            'rows.*.payment.check_due_date' => ['nullable', 'date_format:Y-m-d'],
            'rows.*.payment.extra' => ['nullable', 'array', 'max:10'],
            'rows.*.payment.extra.*.amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'rows.*.payment.extra.*.method' => ['required', Rule::in(['cash', 'transfer', 'check'])],
            'rows.*.payment.extra.*.endorsed_movement_id' => ['nullable', 'integer'],
            'rows.*.payment.extra.*.check_number' => ['nullable', 'string', 'max:120'],
            'rows.*.payment.extra.*.check_bank' => ['nullable', 'string', 'max:120'],
            'rows.*.payment.extra.*.check_due_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return response()->json([
            'data' => $service->process($data['rows'], $request->user()),
        ]);
    }

    /**
     * What the system already holds for one party (or the day's walk-in sales) on one date,
     * so the page can warn before the same invoice or payment is typed in twice.
     */
    public function existing(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user !== null, 403);

        $data = $request->validate([
            'type' => ['required', Rule::in(['sale', 'purchase', 'misc', 'receipt', 'payment', 'petty', 'prod', 'staff', 'attendance', 'partner', 'savings', 'tax'])],
            'date' => ['required', 'date_format:Y-m-d'],
            'party_id' => ['nullable', 'integer', 'required_if:type,sale,purchase,receipt,payment'],
            'product_id' => ['nullable', 'integer', 'required_if:type,prod'],
            'staff_id' => ['nullable', 'integer', 'required_if:type,staff,attendance'],
            'category' => ['nullable', 'string', 'max:60'],
        ]);

        if (in_array($data['type'], ['partner', 'savings', 'tax'], true)) {
            FinanceAuthorization::authorize($user, 'finance.cash.view');
            FinanceAuthorization::authorize($user, 'finance.cash.pay');
            $organization = app(TenantContext::class)->id();
            if ($data['type'] === 'tax') {
                $rows = CashMovement::query()->where('direction', 'outgoing')->whereIn('status', ['posted', 'draft'])
                    ->whereNull('reversal_of_id')->whereIn('category', ['tax_payment', 'government_fee'])
                    ->where('government_obligation_id', $data['party_id'] ?? null)->whereDate('movement_date', $data['date'])->get();
            } else {
                $table = $data['type'] === 'partner' ? 'finance_partner_entries' : 'finance_savings_entries';
                $target = $data['type'] === 'partner' ? 'partner_id' : 'group_id';
                $rows = DB::table($table)->where('organization_id', $organization)->whereNull('voided_at')
                    ->where($target, $data['party_id'] ?? null)->whereDate('occurred_on', $data['date'])->get();
            }

            return response()->json(['data' => $rows->map(fn ($row) => [
                'number' => $row->number ?? ('#'.$row->id), 'amount' => (string) $row->amount,
                'method' => $row->method, 'check_number' => $row->check_number ?? null,
                'label' => $row->kind ?? $row->category ?? null, 'lines' => [],
            ])->values()]);
        }

        if (in_array($data['type'], ['petty', 'prod', 'staff', 'attendance'], true)) {
            return response()->json(['data' => $this->existingOther($data, $user)]);
        }

        $permission = match ($data['type']) {
            'sale', 'misc' => 'finance.sales.manage',
            'purchase' => 'finance.purchases.manage',
            'receipt' => 'finance.cash.receive',
            default => 'finance.cash.pay',
        };

        abort_unless(FinanceAuthorization::allows($user, $permission), 403);

        if (in_array($data['type'], ['receipt', 'payment'], true)) {
            $incoming = $data['type'] === 'receipt';

            $entries = CashMovement::query()
                ->where('status', 'posted')
                ->whereNull('reversal_of_id')
                ->where('direction', $incoming ? 'incoming' : 'outgoing')
                ->where('category', $incoming ? 'customer_receipt' : 'supplier_payment')
                ->where('party_id', $data['party_id'])
                ->whereDate('movement_date', $data['date'])
                ->orderBy('id')
                ->get()
                ->map(fn (CashMovement $movement): array => [
                    'number' => $movement->number,
                    'amount' => $movement->amount,
                    'method' => $movement->method,
                    'check_number' => $movement->check_number,
                    'lines' => [],
                ]);

            return response()->json(['data' => $entries->values()]);
        }

        $documents = FinancialDocument::query()
            ->where('kind', $data['type'] === 'purchase' ? 'purchase_invoice' : 'sale_invoice')
            ->where('is_misc_sale', $data['type'] === 'misc')
            ->whereIn('status', ['issued', 'partially_paid', 'paid', 'overpaid'])
            ->whereDate('issue_date', $data['date'])
            ->when($data['type'] !== 'misc', fn ($query) => $query->where('party_id', $data['party_id']))
            ->with('lines:id,financial_document_id,description,quantity,unit_price,line_total')
            ->orderBy('id')
            ->get()
            ->map(fn (FinancialDocument $document): array => [
                'number' => $document->number,
                'amount' => $document->total,
                'method' => null,
                'check_number' => null,
                'lines' => $document->lines->map(fn ($line): array => [
                    'name' => $line->description,
                    'quantity' => $line->quantity,
                    'unit_price' => $line->unit_price,
                    'total' => $line->line_total,
                ])->values(),
            ]);

        return response()->json(['data' => $documents->values()]);
    }

    /**
     * Entries already saved for the same day as a petty expense, production run, staff payment or attendance mark.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function existingOther(array $data, $user): array
    {
        $entry = fn (?string $number, string $amount, string $label): array => [
            'number' => $number,
            'amount' => $amount,
            'method' => null,
            'check_number' => null,
            'label' => $label,
            'lines' => [],
        ];

        if ($data['type'] === 'petty') {
            abort_unless(FinanceAuthorization::allows($user, 'finance.cash.pay'), 403);

            return CashMovement::query()
                ->where('status', 'posted')
                ->whereNull('reversal_of_id')
                ->where('direction', 'outgoing')
                ->whereNull('party_id')
                ->whereIn('category', PettyExpenseController::CATEGORIES)
                ->when(! empty($data['category']), fn ($query) => $query->where('category', $data['category']))
                ->whereDate('movement_date', $data['date'])
                ->orderBy('id')
                ->get()
                ->map(fn (CashMovement $movement): array => $entry($movement->number, (string) $movement->amount, (string) $movement->category))
                ->values()
                ->all();
        }

        if ($data['type'] === 'prod') {
            abort_unless(ProductionRunAccess::canManage($user), 403);

            return ProductionRun::query()
                ->whereIn('status', ['posted', 'draft', 'partially_reversed'])
                ->whereDate('occurred_on', $data['date'])
                ->whereHas('outputs', fn ($query) => $query->where('product_id', $data['product_id']))
                ->with(['outputs' => fn ($query) => $query->where('product_id', $data['product_id'])])
                ->orderBy('id')
                ->get()
                ->map(fn (ProductionRun $run): array => $entry($run->run_number, number_format((float) $run->outputs->sum('quantity'), 4, '.', ''), ''))
                ->values()
                ->all();
        }

        if ($data['type'] === 'staff') {
            abort_unless(StaffController::allowed('staff.pay') || StaffController::allowed('staff.team_pay'), 403);

            return StaffEntry::query()
                ->where('staff_member_id', $data['staff_id'])
                ->where('kind', '!=', 'terms')
                ->whereDate('occurred_on', $data['date'])
                ->orderBy('id')
                ->get()
                ->map(fn (StaffEntry $staffEntry): array => [...$entry(null, (string) $staffEntry->amount, (string) $staffEntry->kind), 'id' => (int) $staffEntry->id, 'source' => 'staff_entry'])
                ->values()
                ->all();
        }

        abort_unless(StaffController::allowed('staff.attendance') || StaffController::allowed('staff.team_attendance'), 403);

        return DB::table('staff_attendances')
            ->whereIn('staff_member_id', StaffMember::query()->where('id', $data['staff_id'])->select('id'))
            ->whereDate('occurred_on', $data['date'])
            ->get()
            ->map(fn ($mark): array => [...$entry(null, (string) $mark->quantity, (string) $mark->status), 'id' => (int) $mark->id, 'source' => 'attendance'])
            ->values()
            ->all();
    }

    /**
     * Saved balances of the parties shown in the table, so each row can say how much
     * the party owes us or we owe it before and after the rows still waiting to be saved.
     */
    /**
     * The item names already used on petty expenses (فطور، ضيافة…), most used first, so a new row can pick one
     * instead of typing it again a little differently.
     */
    public function pettyItems(QuickEntryService $service): JsonResponse
    {
        abort_unless(FinanceAuthorization::allows(request()->user(), 'finance.cash.pay') || FinanceAuthorization::allows(request()->user(), 'finance.cash.view'), 403);

        return response()->json(['data' => $service->pettyItemNames()]);
    }

    /**
     * How often each party and product has been used, so the pickers can list the most used first:
     * typing "محمد" then shows the Mohammad you deal with most before the others.
     */
    public function usage(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user !== null
            && (FinanceAuthorization::allows($user, 'finance.sales.view')
                || FinanceAuthorization::allows($user, 'finance.purchases.view')
                || FinanceAuthorization::allows($user, 'finance.cash.view')),
            403,
        );

        $documents = FinancialDocument::query()->whereNotIn('status', ['draft', 'voided', 'superseded']);

        $parties = (clone $documents)->whereNotNull('party_id')
            ->selectRaw('party_id, COUNT(*) as uses')->groupBy('party_id')->pluck('uses', 'party_id');

        CashMovement::query()->where('status', 'posted')->whereNotNull('party_id')
            ->selectRaw('party_id, COUNT(*) as uses')->groupBy('party_id')->pluck('uses', 'party_id')
            ->each(function ($uses, $partyId) use (&$parties): void {
                $parties[$partyId] = ($parties[$partyId] ?? 0) + $uses;
            });

        $products = FinancialDocumentLine::query()
            ->whereIn('financial_document_id', (clone $documents)->select('id'))
            ->whereNotNull('product_id')
            ->selectRaw('product_id, COUNT(*) as uses')->groupBy('product_id')->pluck('uses', 'product_id');

        return response()->json(['data' => ['parties' => (object) $parties->all(), 'products' => (object) $products->all()]]);
    }

    public function balances(Request $request, PartyBalanceSummary $summary): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
        ]);

        $user = $request->user();
        $canSales = FinanceAuthorization::allows($user, 'finance.sales.view');
        $canPurchases = FinanceAuthorization::allows($user, 'finance.purchases.view');
        $canCash = FinanceAuthorization::allows($user, 'finance.cash.view');

        $parties = Party::query()->whereIn('id', array_map('intval', $data['ids']))->get(['id']);
        $balances = $summary->forParties($parties, $canSales, $canPurchases, $canCash);

        return response()->json([
            'data' => $parties->mapWithKeys(fn (Party $party): array => [
                $party->id => [
                    'owed_to_us' => round((float) ($balances[$party->id]['owed_to_us'] ?? 0), 4),
                    'we_owe' => round((float) ($balances[$party->id]['we_owe'] ?? 0), 4),
                ],
            ]),
        ]);
    }

    /**
     * Where the user stopped entering paper records: for each entry type the last
     * date and reference, and how many records exist on each day.
     */
    public function progress(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
        ]);

        $from = $data['from'];
        $docs = fn (string $kind, bool $misc) => FinancialDocument::query()
            ->where('kind', $kind)
            ->where('is_misc_sale', $misc)
            ->whereIn('status', ['issued', 'partially_paid', 'paid', 'overpaid']);
        $cash = fn (string $direction, string $category) => CashMovement::query()
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->where('direction', $direction)
            ->where('category', $category);

        $petty = CashMovement::query()
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->where('direction', 'outgoing')
            ->whereNull('party_id')
            ->whereIn('category', PettyExpenseController::CATEGORIES);

        $sources = [
            'sale' => [$docs('sale_invoice', false), 'issue_date', 'number'],
            'purchase' => [$docs('purchase_invoice', false), 'issue_date', 'number'],
            'misc' => [$docs('sale_invoice', true), 'issue_date', 'number'],
            'receipt' => [$cash('incoming', 'customer_receipt'), 'movement_date', 'number'],
            'payment' => [$cash('outgoing', 'supplier_payment'), 'movement_date', 'number'],
            'petty' => [$petty, 'movement_date', 'number'],
            'prod' => [ProductionRun::query()->whereIn('status', ['posted', 'draft', 'partially_reversed']), 'occurred_on', 'run_number'],
            'staff' => [StaffEntry::query()->where('kind', '!=', 'terms'), 'occurred_on', 'kind'],
        ];

        if (FinanceAuthorization::allows($request->user(), 'finance.cash.view')) {
            $sources['partner'] = [FinancePartnerEntry::query()->whereNull('voided_at')->whereIn('kind', [...PartnerCashEntries::INCOMING, ...PartnerCashEntries::OUTGOING]), 'occurred_on', 'kind'];
            $sources['savings'] = [FinanceSavingsEntry::query()->whereNull('voided_at'), 'occurred_on', 'kind'];
            $sources['cheque_return'] = [CashMovement::query()->where('method', 'check')->where('status', 'posted')->whereNull('reversal_of_id')->where('check_status', 'bounced')->whereNotNull('check_returned_on'), 'check_returned_on', 'number'];
            $sources['tax'] = [CashMovement::query()->where('direction', 'outgoing')->where('status', 'posted')->whereNull('reversal_of_id')->whereIn('category', ['tax_payment', 'government_fee']), 'movement_date', 'number'];
        }

        $attendance = DB::table('staff_attendances')->whereIn('staff_member_id', StaffMember::query()->select('id'));

        $result = [];

        foreach ($sources as $type => [$query, $dateColumn, $refColumn]) {
            $days = (clone $query)
                ->whereDate($dateColumn, '>=', $from)
                ->selectRaw("DATE({$dateColumn}) as day, COUNT(*) as total")
                ->groupBy('day')
                ->pluck('total', 'day');

            $latest = (clone $query)->orderByDesc($dateColumn)->orderByDesc('id')->first();

            $result[$type] = [
                'last' => $latest ? substr((string) $latest->getRawOriginal($dateColumn), 0, 10) : null,
                'ref' => $latest ? (string) $latest->{$refColumn} : null,
                'days' => $days->map(fn ($count): int => (int) $count),
            ];
        }

        $result['attendance'] = [
            'last' => ($last = (clone $attendance)->max('occurred_on')) ? substr((string) $last, 0, 10) : null,
            'ref' => null,
            'days' => (clone $attendance)
                ->whereDate('occurred_on', '>=', $from)
                ->selectRaw('DATE(occurred_on) as day, COUNT(*) as total')
                ->groupBy('day')
                ->pluck('total', 'day')
                ->map(fn ($count): int => (int) $count),
        ];

        return response()->json(['data' => $result]);
    }

    /**
     * A discount typed by hand on what is left after a payment (see SettlementDiscountService).
     */
    public function settlementDiscount(Request $request, SettlementDiscountService $service): JsonResponse
    {
        $data = $request->validate([
            'party_id' => ['required', 'integer'],
            'side' => ['required', Rule::in(['customer', 'supplier'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:200'],
        ]);

        $party = Party::query()->findOrFail((int) $data['party_id']);
        abort_unless($request->user()?->can('view', $party), 403);

        $applied = $service->apply($party, $data['side'] === 'customer', $data['date'], (float) $data['amount'], $data['notes'] ?? null, $request->user());

        return response()->json(['data' => ['discount' => number_format($applied, 4, '.', '')]], 201);
    }
}
