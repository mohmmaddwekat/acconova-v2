<?php

namespace App\Services\Finance;

use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class YearCloseService
{
    public function __construct(private AccountingPeriodService $periods, private LedgerReportService $ledger, private AssetRegister $assets) {}

    public function review(int $year): array
    {
        if ($year < 1900 || $year >= today()->year) {
            throw ValidationException::withMessages(['year' => ['Select a completed calendar year.']]);
        }
        $start = CarbonImmutable::create($year, 1, 1);
        $end = $start->endOfYear()->startOfDay();
        $months = [];
        for ($i = 0; $i < 12; $i++) {
            $review = $this->periods->review($start->addMonths($i)->format('Y-m'));
            unset($review['unposted']);
            $months[] = $review;
        }
        $sheet = $this->ledger->balanceSheet($end);
        $opening = [...$sheet['assets'], ...$sheet['liabilities'], ...$sheet['equity']];
        $pending = collect($this->assets->schedule($year.'-12'))->where('due', '>', 0)->count();

        return [
            'year' => $year, 'months' => $months, 'pending_assets' => $pending,
            'closed' => collect($months)->every('closed', true),
            'ready' => $pending === 0 && $sheet['balanced'] && collect($months)->every('ready', true),
            'balanced' => $sheet['balanced'], 'currency' => $sheet['currency'],
            'opening' => $opening,
        ];
    }

    public function close(int $year, int $user): array
    {
        return DB::transaction(function () use ($year, $user): array {
            DB::table('organizations')->where('id', app(TenantContext::class)->id())->lockForUpdate()->first();
            $result = $this->review($year);
            if (! $result['ready'] || $result['closed']) {
                throw ValidationException::withMessages(['year' => ['Review outstanding items or an already closed year.']]);
            }
            foreach ($result['months'] as &$month) {
                if (! $month['closed']) {
                    $this->periods->close($month['month'], $user, false);
                    $month['closed'] = true;
                }
            }
            $result['closed'] = true;

            return $result;
        });
    }
}
