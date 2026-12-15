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
            'type' => ['nullable', Rule::in($types)],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $user = $request->user();
        abort_unless($user, 403);
        $date = $data['date'];
        $organization = app(TenantContext::class)->id();
        $allows = fn (string $permission): bool => FinanceAuthorization::allows($user, $permission);
        $canCorrect = $allows('finance.cash.correct');
        $canManageFunds = $allows('finance.cash.receive') && $allows('finance.cash.pay');
        $groups = [];
        $append = function (string $type, $query, callable $map) use (&$groups, $data): void {
            $count = (clone $query)->count();
            $page = ($data['type'] ?? null) === $type ? (int) ($data['page'] ?? 1) : 1;
            $rows = ! isset($data['type']) || $data['type'] === $type
                ? $query->orderBy('id')->forPage($page, 20)->get()->map($map)->values()
                : [];
            $groups[] = ['type' => $type, 'count' => $count, 'page' => $page, 'last_page' => max(1, (int) ceil($count / 20)), 'rows' => $rows];
        };
        $row = fn ($record, array $extra = []): array => [
            'id' => (int) $record->id,
            'number' => (string) ($record->number ?? '#'.$record->id),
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
                ->whereIn('status', ['draft', 'issued', 'partially_paid', 'paid', 'overpaid'])->whereDate('issue_date', $date);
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
            ]);
            foreach (['receipt', 'payment', 'petty', 'tax', 'cheque_return'] as $type) {
                $query = $cash();
                if ($type === 'cheque_return') {
                    $query->where('status', 'posted')->where('method', 'check')->where('check_status', 'bounced')->whereDate('check_returned_on', $date);
                } else {
                    $query->whereDate('movement_date', $date);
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
                $append($type, $query->whereNull('voided_at')->whereDate('occurred_on', $date), fn ($entry): array => $row($entry, [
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
            $query = ProductionRun::query()->with('outputs.product:id,name')->whereIn('status', ['posted', 'draft', 'partially_reversed'])->whereDate('occurred_on', $date);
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
            $append('staff', StaffEntry::query()->whereIn('staff_member_id', $payIds)->where('kind', '!=', 'terms')->whereDate('occurred_on', $date), fn (StaffEntry $entry): array => $row($entry, [
                'name' => $staff[$entry->staff_member_id]->name, 'amount' => $entry->amount, 'currency' => $staff[$entry->staff_member_id]->currency,
                'kind' => $entry->kind, 'detail' => $entry->notes,
                'editor' => isset($entry->terms['attendance_id']) || $entry->kind === 'work' ? null : 'staff',
                'target_id' => $entry->staff_member_id, 'url' => '/app/staff/payroll',
            ]));
        }

        if ($canAttendStaff) {
            $append('attendance', DB::table('staff_attendances')->whereIn('staff_member_id', $attendanceIds)->whereDate('occurred_on', $date), fn ($mark): array => $row($mark, [
                'name' => $staff[$mark->staff_member_id]->name, 'amount' => (string) $mark->quantity,
                'status' => $mark->status, 'url' => '/app/staff/attendance',
            ]));
        }

        return response()->json(['data' => $groups]);
    }
}
