<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Staff\StaffController;
use App\Models\CashMovement;
use App\Models\FinancePartnerEntry;
use App\Models\FinanceSavingsEntry;
use App\Models\FinancialDocument;
use App\Models\ProductionRun;
use App\Models\StaffEntry;
use App\Models\StaffMember;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Finance\PartnerCashEntries;
use App\Services\Production\ProductionRunService;
use App\Support\ProductionRunAccess;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class QuickEntryHistoryController extends Controller
{
    public function correctProduction(Request $request, string $run, ProductionRunService $service): JsonResponse
    {
        abort_unless(ProductionRunAccess::canManage($request->user()), 403);
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:1900'],
            'outputs' => ['required', 'array', 'min:1', 'max:100'],
            'outputs.*.product_id' => ['distinct', 'required', 'integer', 'min:1'],
            'outputs.*.warehouse_id' => ['required', 'integer', 'min:1'],
            'outputs.*.quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/'],
            'outputs.*.recipe_id' => ['nullable', 'integer', 'min:1'],
            'outputs.*.selections' => ['sometimes', 'array', 'max:50'],
            'outputs.*.selections.*' => ['integer', 'min:1'],
            'outputs.*.materials' => ['required', 'array', 'min:1', 'max:100'],
            'outputs.*.materials.*.raw_material_id' => ['required', 'integer', 'min:1'],
            'outputs.*.materials.*.warehouse_id' => ['required', 'integer', 'min:1'],
            'outputs.*.materials.*.actual_quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/'],
            'outputs.*.materials.*.note' => ['nullable', 'string', 'max:500'],
        ]);
        $actor = (int) $request->user()->id;

        $replacement = DB::transaction(function () use ($run, $service, $data, $actor): ProductionRun {
            $original = ProductionRun::query()->lockForUpdate()->findOrFail($run);
            // Reversal and replacement posting must succeed or roll back together.
            $service->reverseRun($original, (int) $data['expected_revision'], $data['reason'], $actor);
            $draft = $service->createDraft([
                ...$data,
                'note' => trim('Correction of '.$original->run_number."\n".($data['note'] ?? '')),
            ], $actor);

            return $service->post($draft, $draft->revision, $actor);
        }, 3);

        return response()->json(['data' => ['id' => $replacement->id, 'number' => $replacement->run_number]]);
    }

    public function index(Request $request): JsonResponse
    {
        $types = ['sale', 'purchase', 'misc', 'receipt', 'payment', 'petty', 'prod', 'staff', 'attendance', 'partner', 'savings', 'tax', 'cheque_return'];
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date', 'before_or_equal:today'],
            'days' => ['nullable', 'array', 'min:1', 'max:366'],
            'days.*' => ['date_format:Y-m-d', 'before_or_equal:today', 'distinct'],
            'unified' => ['nullable', 'boolean'],
            'type' => ['nullable', Rule::in($types)],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $user = $request->user();
        abort_unless($user, 403);
        $date = $data['date'];
        $endDate = $data['end_date'] ?? $date;
        $within = function ($query, string $column) use ($date, $endDate, $data) {
            if (! empty($data['days'])) {
                return $query->whereIn(DB::raw('DATE('.$column.')'), $data['days']);
            }

            return $query->whereDate($column, '>=', $date)->whereDate($column, '<=', $endDate);
        };
        $organization = app(TenantContext::class)->id();
        $allows = fn (string $permission): bool => FinanceAuthorization::allows($user, $permission);
        $canCorrect = $allows('finance.cash.correct');
        $canManageFunds = $allows('finance.cash.receive') && $allows('finance.cash.pay');
        $groups = [];
        $sources = [];
        $unified = (bool) ($data['unified'] ?? false);
        $page = (int) ($data['page'] ?? 1);
        $append = function (string $type, $query, callable $map, string $column = 'occurred_on') use (&$groups, &$sources, $data, $unified, $page): void {
            $count = (clone $query)->count();
            $included = ! isset($data['type']) || $data['type'] === $type;
            $rows = $included && ! $unified
                ? $query->orderBy($column)->orderBy('id')->forPage($page, 20)->get()->map($map)->values()
                : [];
            $groups[] = ['type' => $type, 'count' => $count, 'page' => $page, 'last_page' => max(1, (int) ceil($count / 20)), 'rows' => $rows];
            if ($unified && $included && $count > 0) {
                $sources[$type] = ['query' => $query, 'map' => $map, 'column' => $column, 'count' => $count];
            }
        };
        $row = fn ($record, array $extra = []): array => [
            'id' => (int) $record->id,
            'number' => (string) ($record->number ?? '#'.$record->id),
            'date' => substr((string) ($record->issue_date ?? $record->movement_date ?? $record->occurred_on ?? ''), 0, 10),
            'name' => null,
            'amount' => null,
            'currency' => null,
            'status' => 'posted',
            'detail' => null,
            'url' => null,
            'editor' => null,
            ...$extra,
        ];

        foreach (['sale', 'purchase', 'misc'] as $type) {
            $purchase = $type === 'purchase';
            $permission = $purchase ? 'finance.purchases' : 'finance.sales';
            if (! $allows($permission.'.view')) {
                continue;
            }

            $query = FinancialDocument::query()->with('party:id,name,company_name')->withCount('lines')
                ->where('kind', $purchase ? 'purchase_invoice' : 'sale_invoice')->where('is_misc_sale', $type === 'misc')
                ->whereIn('status', ['draft', 'issued', 'partially_paid', 'paid', 'overpaid']);
            $within($query, 'issue_date');
            $append($type, $query, fn (FinancialDocument $doc): array => $row($doc, [
                'name' => $doc->party?->company_name ?: $doc->party?->name,
                'amount' => $doc->total, 'currency' => $doc->currency, 'status' => $doc->status,
                'detail' => $doc->external_number,
                'line_count' => $doc->lines_count,
                'url' => '/app/invoices/'.($purchase ? 'purchases/' : 'sales/').$doc->id,
                'editor' => $type === 'misc'
                    ? ($doc->status === 'paid' && $allows('finance.sales.manage') && $allows('finance.documents.correct') && $allows('finance.cash.receive') && $canCorrect ? 'misc' : null)
                    : ($allows($permission.'.manage') && ($doc->status === 'draft' || $allows('finance.documents.correct')) ? 'document' : null),
            ]), 'issue_date');
        }

        if ($allows('finance.cash.view')) {
            $cash = fn () => CashMovement::query()->with(['party:id,name,company_name', 'governmentObligation:id,title'])->whereIn('status', ['posted', 'draft'])->whereNull('reversal_of_id');
            $cashRow = fn (CashMovement $movement, string $type): array => $row($movement, [
                'name' => $type === 'petty' ? $movement->cost_center : ($movement->party?->company_name ?: ($movement->party?->name ?: $movement->governmentObligation?->title)),
                'amount' => $movement->amount, 'currency' => $movement->currency,
                'status' => $movement->method === 'check' && $movement->check_status === 'bounced' ? 'bounced' : $movement->status,
                'detail' => $type === 'cheque_return' ? $movement->check_return_reason : ($movement->notes ?: $movement->reference),
                'kind' => $movement->category, 'method' => $movement->method, 'check_number' => $movement->check_number,
                'reference' => $movement->reference,
                'url' => '/app/'.($movement->direction === 'incoming' ? 'receipts/' : 'payments/').$movement->id,
                'editor' => $type === 'cheque_return' && $canCorrect ? 'cheque_return' : ($type !== 'cheque_return' && ! $movement->is_misc_sale && $movement->check_status !== 'bounced' && ($movement->direction === 'incoming' ? $allows('finance.cash.receive') : $allows('finance.cash.pay')) && ($movement->status === 'draft' || $canCorrect) ? 'cash' : null),
                'direction' => $movement->direction,
                'date' => substr((string) ($type === 'cheque_return' ? $movement->check_returned_on : $movement->movement_date), 0, 10),
            ]);
            foreach (['receipt', 'payment', 'petty', 'tax', 'cheque_return'] as $type) {
                $query = $cash();
                if ($type === 'cheque_return') {
                    $within($query->where('status', 'posted')->where('method', 'check')->where('check_status', 'bounced'), 'check_returned_on');
                } else {
                    $within($query, 'movement_date');
                    match ($type) {
                        'receipt' => $query->where('direction', 'incoming')->where('category', 'customer_receipt'),
                        'payment' => $query->where('direction', 'outgoing')->where('category', 'supplier_payment'),
                        'petty' => $query->where('direction', 'outgoing')->whereNull('party_id')->whereIn('category', PettyExpenseController::CATEGORIES),
                        'tax' => $query->where('direction', 'outgoing')->whereIn('category', ['tax_payment', 'government_fee']),
                    };
                }

                $append($type, $query, fn (CashMovement $movement): array => $cashRow($movement, $type), $type === 'cheque_return' ? 'check_returned_on' : 'movement_date');
            }

            foreach (['partner', 'savings'] as $type) {
                $partner = $type === 'partner';
                $query = $partner ? FinancePartnerEntry::query()->whereIn('kind', [...PartnerCashEntries::INCOMING, ...PartnerCashEntries::OUTGOING]) : FinanceSavingsEntry::query();
                $table = $partner ? 'finance_partners' : 'finance_savings_groups';
                $names = DB::table($table)->where('organization_id', $organization)->pluck('name', 'id');
                $append($type, $within($query->whereNull('voided_at'), 'occurred_on'), fn ($entry): array => $row($entry, [
                    'name' => $names[$partner ? $entry->partner_id : $entry->group_id] ?? null,
                    'amount' => $entry->amount, 'currency' => $entry->currency, 'detail' => $entry->notes,
                    'kind' => $entry->kind, 'method' => $entry->method,
                    'url' => $partner ? '/app/finance/partners' : '/app/finance/savings-groups',
                    'editor' => $canManageFunds && (! $partner || ! $entry->distribution_id) ? $type : null,
                    'target_id' => $partner ? $entry->partner_id : $entry->group_id,
                    'reference' => $entry->reference ?? null,
                ]));
            }
        }

        if (ProductionRunAccess::canView($user)) {
            $query = ProductionRun::query()->with('outputs.product:id,name')->whereIn('status', ['posted', 'draft', 'partially_reversed']);
            $within($query, 'occurred_on');
            $append('prod', $query, fn (ProductionRun $run): array => $row($run, [
                'number' => $run->run_number,
                'name' => $run->outputs->map(fn ($output) => $output->product?->name)->filter()->unique()->implode(' / '),
                'amount' => (string) $run->outputs->whereNull('reversed_at')->sum('quantity'),
                'status' => $run->status->value, 'url' => '/app/inventory/production',
                'editor' => ProductionRunAccess::canManage($user) ? 'production' : null,
            ]));
        }

        // Team-only payroll/attendance permissions must never expose another department.
        $canPayStaff = StaffController::allowed('staff.pay') || StaffController::allowed('staff.team_pay');
        $canAttendStaff = StaffController::allowed('staff.attendance') || StaffController::allowed('staff.team_attendance');
        $staff = ($canPayStaff || $canAttendStaff ? StaffMember::query()->get() : collect())->filter(fn (StaffMember $member): bool => StaffController::canPay($member) || StaffController::canRecordAttendance($member))->keyBy('id');
        $payIds = $staff->filter(fn (StaffMember $member): bool => StaffController::canPay($member))->keys()->all();
        $attendanceIds = $staff->filter(fn (StaffMember $member): bool => StaffController::canRecordAttendance($member))->keys()->all();
        if ($canPayStaff) {
            $append('staff', $within(StaffEntry::query()->whereIn('staff_member_id', $payIds)->where('kind', '!=', 'terms'), 'occurred_on'), fn (StaffEntry $entry): array => $row($entry, [
                'name' => $staff[$entry->staff_member_id]->name, 'amount' => $entry->amount, 'currency' => $entry->terms['currency'] ?? $staff[$entry->staff_member_id]->currency,
                'kind' => $entry->kind, 'detail' => $entry->notes,
                'editor' => in_array($entry->kind, ['payment', 'advance', 'bonus', 'allowance', 'deduction'], true)
                    && ! isset($entry->terms['attendance_id']) && ! isset($entry->terms['adjustment_id'])
                    && ! ($entry->terms['accrual'] ?? false) ? 'staff' : null,
                'target_id' => $entry->staff_member_id, 'url' => '/app/staff/payroll',
            ]));
        }

        if ($canAttendStaff) {
            $append('attendance', $within(DB::table('staff_attendances')->where('organization_id', $organization)->whereIn('staff_member_id', $attendanceIds), 'occurred_on'), fn ($mark): array => $row($mark, [
                'name' => $staff[$mark->staff_member_id]->name, 'amount' => (string) $mark->quantity,
                'status' => $mark->status, 'url' => '/app/staff/attendance',
                'editor' => 'attendance', 'target_id' => (int) $mark->staff_member_id,
                'detail' => $mark->notes,
                'attendance' => [
                    'overtime_hours' => (string) $mark->overtime_hours,
                    'overtime_rate' => (string) $mark->overtime_rate,
                    'deduction_override' => $mark->deduction_override,
                    'day_amount_override' => $mark->day_amount_override,
                ],
            ]));
        }

        if (! $unified) {
            return response()->json(['data' => $groups]);
        }

        // Page the combined key set before hydrating records, keeping tenant and permission scopes.
        $union = null;
        foreach ($sources as $type => $source) {
            $keys = (clone $source['query'])->select('id')->selectRaw('DATE('.$source['column'].') as entry_date')->selectRaw('? as entry_type', [$type]);
            $keys = $keys instanceof Builder ? $keys->toBase() : $keys;
            $union = $union === null ? $keys : $union->unionAll($keys);
        }
        $total = array_sum(array_column($sources, 'count'));
        $lastPage = max(1, (int) ceil($total / 50));
        $page = min($page, $lastPage);
        $keys = $union === null ? collect() : DB::query()->fromSub($union, 'history_keys')
            ->orderBy('entry_date')->orderBy('entry_type')->orderBy('id')->forPage($page, 50)->get();
        foreach ($groups as &$group) {
            $type = $group['type'];
            $ids = $keys->where('entry_type', $type)->pluck('id');
            if ($ids->isNotEmpty()) {
                $source = $sources[$type];
                $group['rows'] = $source['query']->whereIn('id', $ids)->get()->map($source['map'])->values();
            }
        }
        unset($group);

        return response()->json(['data' => $groups, 'pagination' => ['page' => $page, 'last_page' => $lastPage, 'total' => $total]]);
    }
}
