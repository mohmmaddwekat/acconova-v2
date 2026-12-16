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
use App\Support\ProductionRunAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class QuickEntryHistoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $types = ['sale', 'purchase', 'misc', 'receipt', 'payment', 'petty', 'prod', 'staff', 'attendance', 'partner', 'savings', 'tax', 'cheque_return'];
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date', 'before_or_equal:today'],
            'type' => ['nullable', Rule::in($types)],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $user = $request->user();
        abort_unless($user, 403);
        $date = $data['date'];
        $endDate = $data['end_date'] ?? $date;
        $within = fn ($query, string $column) => $query->whereDate($column, '>=', $date)->whereDate($column, '<=', $endDate);
        $organization = app(TenantContext::class)->id();
        $allows = fn (string $permission): bool => FinanceAuthorization::allows($user, $permission);
        $canCorrect = $allows('finance.cash.correct');
        $canManageFunds = $allows('finance.cash.receive') && $allows('finance.cash.pay');
        $groups = [];
        $append = function (string $type, $query, callable $map) use (&$groups, $data): void {
            $count = (clone $query)->count();
            $page = (int) ($data['page'] ?? 1);
            $rows = ! isset($data['type']) || $data['type'] === $type
                ? $query->orderBy('id')->forPage($page, 20)->get()->map($map)->values()
                : [];
            $groups[] = ['type' => $type, 'count' => $count, 'page' => $page, 'last_page' => max(1, (int) ceil($count / 20)), 'rows' => $rows];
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
                'editor' => $type !== 'misc' && $allows($permission.'.manage') && ($doc->status === 'draft' || $allows('finance.documents.correct')) ? 'document' : null,
            ]));
        }

        if ($allows('finance.cash.view')) {
            $cash = fn () => CashMovement::query()->with(['party:id,name,company_name', 'governmentObligation:id,title'])->whereIn('status', ['posted', 'draft'])->whereNull('reversal_of_id');
            $cashRow = fn (CashMovement $movement, string $type): array => $row($movement, [
                'name' => $movement->party?->company_name ?: ($movement->party?->name ?: $movement->governmentObligation?->title),
                'amount' => $movement->amount, 'currency' => $movement->currency,
                'status' => $movement->method === 'check' && $movement->check_status === 'bounced' ? 'bounced' : $movement->status,
                'detail' => $type === 'cheque_return' ? $movement->check_return_reason : ($movement->notes ?: $movement->reference),
                'kind' => $movement->category, 'method' => $movement->method, 'check_number' => $movement->check_number,
                'url' => '/app/'.($movement->direction === 'incoming' ? 'receipts/' : 'payments/').$movement->id,
                'editor' => $type !== 'cheque_return' && $movement->check_status !== 'bounced' && ($movement->direction === 'incoming' ? $allows('finance.cash.receive') : $allows('finance.cash.pay')) && ($movement->status === 'draft' || $canCorrect) ? 'cash' : null,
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

                $append($type, $query, fn (CashMovement $movement): array => $cashRow($movement, $type));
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
                'name' => $staff[$entry->staff_member_id]->name, 'amount' => $entry->amount, 'currency' => $staff[$entry->staff_member_id]->currency,
                'kind' => $entry->kind, 'detail' => $entry->notes,
                'editor' => isset($entry->terms['attendance_id']) || $entry->kind === 'work' ? null : 'staff',
                'target_id' => $entry->staff_member_id, 'url' => '/app/staff/payroll',
            ]));
        }

        if ($canAttendStaff) {
            $append('attendance', $within(DB::table('staff_attendances')->whereIn('staff_member_id', $attendanceIds), 'occurred_on'), fn ($mark): array => $row($mark, [
                'name' => $staff[$mark->staff_member_id]->name, 'amount' => (string) $mark->quantity,
                'status' => $mark->status, 'url' => '/app/staff/attendance',
            ]));
        }

        return response()->json(['data' => $groups]);
    }
}
