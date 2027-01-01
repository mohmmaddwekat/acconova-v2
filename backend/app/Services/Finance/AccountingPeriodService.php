<?php

namespace App\Services\Finance;

use App\Models\AccountingPeriod;
use App\Models\AccountingPeriodEvent;
use App\Models\CashMovement;
use App\Models\FinancialDocument;
use App\Models\PartyAdjustment;
use App\Models\PartySettlement;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Month-end close. A closed month is frozen: invoices and payments dated in it
 * can not be issued, voided, posted or reversed, and the ledger refuses entries
 * dated in it. Reopening needs a reason, and every close and reopen is kept.
 */
class AccountingPeriodService
{
    public function __construct(
        private readonly LedgerPostingService $posting,
        private readonly LedgerReportService $reports,
    ) {}

    /**
     * Throw when the date falls in a closed month.
     */
    public function assertOpen(mixed $date): void
    {
        if ($date === null || ! $this->isClosed($date)) {
            return;
        }

        $month = CarbonImmutable::parse($date)->format('Y-m');

        throw ValidationException::withMessages([
            'period' => ["الشهر {$month} مقفل، فلا يمكن إضافة أو تعديل أو إلغاء مستند بتاريخ فيه. أعد فتح الشهر أولاً. / The month {$month} is closed. Reopen it before posting, changing or voiding a document dated in it."],
        ]);
    }

    public function isClosed(mixed $date): bool
    {
        return AccountingPeriod::query()
            ->where('month', CarbonImmutable::parse($date)->startOfMonth()->toDateString())
            ->where('closed', true)
            ->exists();
    }

    /**
     * The last months, newest first, with whether each is closed and who last closed or reopened it.
     *
     * @return list<array{month: string, closed: bool, can_close: bool, last_event: array{action: string, reason: string|null, user: string|null, at: string}|null}>
     */
    public function months(int $count = 18): array
    {
        $current = today()->toImmutable()->startOfMonth();
        $periods = AccountingPeriod::query()->with(['events' => fn ($query) => $query->latest('id')->limit(1)->with('user:id,name')])->get()->keyBy(fn (AccountingPeriod $period): string => $period->month->format('Y-m'));
        $months = [];

        for ($i = 0; $i < $count; $i++) {
            $month = $current->subMonths($i);
            $period = $periods->get($month->format('Y-m'));
            $event = $period?->events->first();

            $months[] = [
                'month' => $month->format('Y-m'),
                'closed' => (bool) $period?->closed,
                'can_close' => $month->lt($current),
                'last_event' => $event ? [
                    'action' => $event->action,
                    'reason' => $event->reason,
                    'user' => $event->user?->name,
                    'at' => $event->created_at->toIso8601String(),
                ] : null,
            ];
        }

        return $months;
    }

    /**
     * What to review before closing a month: documents not yet posted, differences against the party balances,
     * and bank lines still waiting to be matched.
     *
     * @return array{month: string, closed: bool, unposted: list<array<string, mixed>>, unposted_count: int, receivables: array<string, mixed>, payables: array<string, mixed>, bank_unmatched: int, ready: bool}
     */
    public function review(string $month): array
    {
        [$from, $to] = $this->bounds($month);
        $unposted = [];

        $sources = [
            FinancialDocument::query()->whereIn('kind', ['sale_invoice', 'purchase_invoice'])->where('issue_date', '>=', $from->toDateString())->where('issue_date', '<', $to->addDay()->toDateString())->with('lines'),
            CashMovement::query()->where('movement_date', '>=', $from->toDateString())->where('movement_date', '<', $to->addDay()->toDateString()),
            PartyAdjustment::query()->where('adjustment_date', '>=', $from->toDateString())->where('adjustment_date', '<', $to->addDay()->toDateString()),
            PartySettlement::query()->where('settlement_date', '>=', $from->toDateString())->where('settlement_date', '<', $to->addDay()->toDateString()),
        ];

        foreach ($sources as $query) {
            foreach ($query->cursor() as $source) {
                $action = $this->posting->plan($source);

                if ($action !== null) {
                    $unposted[] = [
                        'source_type' => LedgerPostingService::typeOf($source),
                        'source_id' => (int) $source->getKey(),
                        'number' => (string) ($source->number ?? '#'.$source->getKey()),
                        'action' => $action,
                    ];
                }
            }
        }

        $reconciliation = $this->reports->reconciliation($to);

        $bank = DB::table('bank_statement_lines')
            ->where('organization_id', app(TenantContext::class)->id())
            ->where('status', 'unmatched')
            ->where('transaction_date', '>=', $from->toDateString())->where('transaction_date', '<', $to->addDay()->toDateString())
            ->count();

        $pendingAssets = collect(app(AssetRegister::class)->schedule($month))
            ->filter(fn ($asset) => isset($asset['pending'][$month]))->count();
        $receivables = $this->summarize($reconciliation['receivables']);
        $payables = $this->summarize($reconciliation['payables']);

        return [
            'month' => $month,
            'closed' => $this->isClosed($from),
            'unposted' => array_slice($unposted, 0, 50),
            'unposted_count' => count($unposted),
            'receivables' => $receivables,
            'payables' => $payables,
            'reconciliation_unavailable_reason' => $reconciliation['unavailable_reason'],
            'bank_unmatched' => $bank,
            'pending_assets' => $pendingAssets,
            'ready' => $pendingAssets === 0 && $unposted === [] && $receivables['matches'] && $payables['matches'] && $bank === 0,
        ];
    }

    /**
     * Close a finished month. When the review still shows open items the caller must acknowledge them.
     */
    public function close(string $month, int $userId, bool $acknowledge): AccountingPeriod
    {
        [$from, $to] = $this->bounds($month);

        if ($to->gte(today()->toImmutable())) {
            throw ValidationException::withMessages(['month' => ['لا يمكن إقفال شهر لم ينتهِ بعد. / A month can only be closed after it has ended.']]);
        }

        $review = $this->review($month);

        if (! $review['ready'] && ! $acknowledge) {
            throw ValidationException::withMessages(['review' => ['ما زال في الشهر بنود غير محلولة. راجعها أو أكّد الإقفال رغم ذلك. / The month still has open items. Review them, or confirm the close anyway.']]);
        }

        return DB::transaction(function () use ($from, $userId, $review): AccountingPeriod {
            DB::table('organizations')->where('id', app(TenantContext::class)->id())->lockForUpdate()->first();
            foreach (app(AssetRegister::class)->schedule($from->format('Y-m')) as $asset) {
                if (isset($asset['pending'][$from->format('Y-m')])) {
                    throw ValidationException::withMessages(['depreciation' => ['Post depreciation before closing this month.']]);
                }
            }
            $period = AccountingPeriod::query()->firstOrCreate(['month' => $from->toDateString()], ['closed' => false]);

            if ($period->closed) {
                throw ValidationException::withMessages(['month' => ['الشهر مقفل أصلاً. / The month is already closed.']]);
            }

            $period->update(['closed' => true]);
            $this->record($period, $userId, 'closed', $review['ready'] ? null : 'Closed with open items');

            return $period;
        });
    }

    public function reopen(string $month, int $userId, string $reason): AccountingPeriod
    {
        [$from] = $this->bounds($month);

        return DB::transaction(function () use ($from, $userId, $reason): AccountingPeriod {
            $period = AccountingPeriod::query()->where('month', $from->toDateString())->lockForUpdate()->first();

            if (! $period || ! $period->closed) {
                throw ValidationException::withMessages(['month' => ['الشهر غير مقفل. / The month is not closed.']]);
            }

            $period->update(['closed' => false]);
            $this->record($period, $userId, 'reopened', $reason);

            return $period;
        });
    }

    /**
     * @param  array<string, mixed>|null  $side
     * @return array{matches: bool, difference: float|null, parties: int|null}
     */
    private function summarize(?array $side): array
    {
        if ($side === null) {
            return ['matches' => false, 'difference' => null, 'parties' => null];
        }

        return [
            'matches' => (bool) $side['matches'],
            'difference' => (float) $side['difference'],
            'parties' => count($side['differences']),
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function bounds(string $month): array
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw ValidationException::withMessages(['month' => ['Use the YYYY-MM format.']]);
        }

        $from = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->startOfDay();

        return [$from, $from->endOfMonth()->startOfDay()];
    }

    private function record(AccountingPeriod $period, int $userId, string $action, ?string $reason): void
    {
        AccountingPeriodEvent::query()->create([
            'period_id' => $period->id,
            'user_id' => $userId,
            'action' => $action,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }
}
