<?php

namespace App\Services\Inventory;

use App\Models\GovernmentObligation;
use App\Models\Party;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Finance\LedgerReportService;
use App\Services\Parties\PartyBalanceSummary;
use App\Services\Reports\CashBoxReportService;
use App\Services\Staff\StaffPayrollSummaryService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The whole-business count: cash, what customers owe, what is owed to suppliers, stock and every
 * ledger account (staff, partners and the rest) as at a date. Read-only, built from the existing report services.
 */
class BusinessPositionReport
{
    public function __construct(
        private LedgerReportService $ledger,
        private PartyBalanceSummary $balances,
        private CashBoxReportService $cash,
        private StaffPayrollSummaryService $payroll,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, CarbonImmutable $today): array
    {
        $customers = $this->partyBalances($today, 'owed_to_us');
        $suppliers = $this->partyBalances($today, 'we_owe');
        $sheet = $this->ledger->balanceSheet($today);
        $staff = $this->staff();
        $obligations = $this->obligations();

        return [
            'as_of' => $today->toDateString(),
            'cash' => FinanceAuthorization::allows($user, 'finance.cash.view') ? round((float) $this->cash->forRange($today, $today)['closing'], 2) : null,
            'stock_value' => $sheet['stock_check']['counted'],
            'customers' => ['total' => round($customers->sum('amount'), 2), 'count' => $customers->count(), 'top' => $customers->take(500)->all()],
            'suppliers' => ['total' => round($suppliers->sum('amount'), 2), 'count' => $suppliers->count(), 'top' => $suppliers->take(500)->all()],
            'staff' => ['due_total' => round($staff->sum('due'), 2), 'debt_total' => round($staff->sum('debt'), 2), 'count' => $staff->count(), 'rows' => $staff->all()],
            'obligations' => ['total' => round($obligations->sum('amount'), 2), 'count' => $obligations->count(), 'rows' => $obligations->all()],
            'assets' => $sheet['assets'],
            'assets_total' => $sheet['assets_total'],
            'liabilities' => $sheet['liabilities'],
            'liabilities_total' => $sheet['liabilities_total'],
            'equity' => $sheet['equity'],
            'equity_total' => $sheet['equity_total'],
        ];
    }

    /**
     * Parties with a balance in the given direction, largest first.
     *
     * @param  string  $key  owed_to_us (customers) or we_owe (suppliers)
     * @return Collection<int, array{id: int, name: string, amount: float}>
     */
    private function partyBalances(CarbonImmutable $today, string $key): Collection
    {
        $parties = Party::query()->get(['id', 'name', 'company_name']);
        $positions = $this->balances->forParties($parties, true, true, true, Carbon::instance($today)->endOfDay());
        $names = $parties->mapWithKeys(fn (Party $party): array => [$party->id => trim((string) $party->name) !== '' ? $party->name : (trim((string) $party->company_name) !== '' ? $party->company_name : '#'.$party->id)]);

        return collect($positions)
            ->filter(fn (array $position): bool => $position[$key] > 0.0001)
            ->map(fn (array $position, int $id): array => ['id' => $id, 'name' => (string) ($names[$id] ?? '#'.$id), 'amount' => round($position[$key], 2)])
            ->sortByDesc('amount')
            ->values();
    }

    /**
     * Active staff who are owed pay or owe the business, biggest first.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function staff(): Collection
    {
        return StaffMember::query()->where('active', true)->orderBy('name')->get()->map(function (StaffMember $member): array {
            $summary = $this->payroll->summarize($member);

            return [
                'id' => $member->id,
                'name' => (string) $member->name,
                'job_title' => $member->job_title,
                'due' => round((float) $summary['remaining_due'], 2),
                'debt' => round((float) $summary['employee_debt_or_overpayment'], 2),
            ];
        })->filter(fn (array $row): bool => $row['due'] > 0 || $row['debt'] > 0)
            ->sortByDesc(fn (array $row): float => max($row['due'], $row['debt']))->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function obligations(): Collection
    {
        return GovernmentObligation::query()->where('status', '!=', 'paid')->where('balance_due', '>', 0)->orderBy('due_date')->get()
            ->map(fn (GovernmentObligation $obligation): array => [
                'id' => $obligation->id,
                'name' => (string) ($obligation->title ?: $obligation->authority_name),
                'authority' => $obligation->authority_name,
                'due_date' => $obligation->due_date?->toDateString(),
                'amount' => round((float) $obligation->balance_due, 2),
            ]);
    }
}
