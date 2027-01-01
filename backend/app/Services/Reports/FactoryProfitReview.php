<?php

namespace App\Services\Reports;

use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FactoryProfitReview
{
    public function __construct(private TenantContext $tenant, private IncomeStatementService $income) {}

    public function latest(CarbonImmutable $from, CarbonImmutable $to, string $currency): ?array
    {
        $row = DB::table('factory_profit_reviews')->where('organization_id', $this->tenant->id())
            ->where('start_date', $from->toDateString())->where('end_date', $to->toDateString())
            ->where('currency', $currency)->latest('id')->first();

        return $row ? ['id' => $row->id, 'saved' => $row->created_at, ...json_decode($row->snapshot, true, flags: JSON_THROW_ON_ERROR)] : null;
    }

    public function save(array $data, int $user): array
    {
        return DB::transaction(function () use ($data, $user): array {
            $from = CarbonImmutable::parse($data['from']);
            $to = CarbonImmutable::parse($data['to']);
            $statement = $this->income->forRange($from, $to);
            $totals = $statement['totals'];
            $cents = static fn ($value): int => (int) round($value * 100);
            $sales = $cents($totals['revenue']) - $cents($totals['sales_discounts']);
            $expenses = $cents($totals['expenses_total']) + $cents($totals['wages']);
            if ($sales !== $cents($data['sales']) || $expenses !== $cents($data['expenses']) || $statement['currency'] !== $data['currency']) {
                throw ValidationException::withMessages(['sales' => ['The report changed. Reload and review before saving.']]);
            }
            [$raw, $purchases, $rawEnd, $wip, $wipEnd, $goods, $goodsEnd, $resale, $factory, $extra, $income, $losses, $tax, $returns] = array_map($cents, $data['inputs']);
            $materials = $raw + $purchases - $rawEnd;
            $manufactured = $materials + $factory + $extra + $wip - $wipEnd;
            $sold = $goods + $manufactured + $resale - $goodsEnd;
            if ($factory > $expenses || min($materials, $manufactured, $sold) < 0) {
                throw ValidationException::withMessages(['inputs' => ['Invalid cost or production allocation.']]);
            }
            $net = $sales - $returns - $sold - ($expenses - $factory) + $income - $losses - $tax;
            $snapshot = [
                'inputs' => array_map('floatval', $data['inputs']), 'sales' => $sales / 100, 'expenses' => $expenses / 100,
                'materials' => $materials / 100, 'manufactured' => $manufactured / 100, 'sold' => $sold / 100, 'net' => $net / 100,
            ];
            DB::table('factory_profit_reviews')->insert([
                'organization_id' => $this->tenant->id(), 'created_by' => $user, 'created_at' => now(),
                'start_date' => $data['from'], 'end_date' => $data['to'], 'currency' => $data['currency'],
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            ]);

            return $this->latest($from, $to, $data['currency']);
        });
    }
}
