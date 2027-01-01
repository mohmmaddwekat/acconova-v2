<?php

namespace App\Services\Reports;

use App\Models\Stocktake;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class FactoryCloseInputs
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function forRange(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $purchases = DB::table('financial_documents as d')
            ->join('financial_document_lines as l', 'l.financial_document_id', '=', 'd.id')
            ->leftJoin('products as p', fn ($join) => $join->on('p.id', '=', 'l.product_id')
                ->on('p.organization_id', '=', 'd.organization_id'))
            ->where('d.organization_id', $this->tenant->id())
            ->where('d.kind', 'purchase_invoice')->whereIn('d.status', IncomeStatementService::LIVE_STATUSES)
            ->where('d.issue_date', '>=', $from->toDateString())
            ->where('d.issue_date', '<', $to->addDay()->toDateString())
            ->selectRaw('p.type, sum(l.line_subtotal - coalesce(l.line_discount, 0)) as amount')
            ->groupBy('p.type')->pluck('amount', 'type');

        return [
            'opening' => $this->countAt($from->subDay()),
            'closing' => $this->countAt($to),
            'materials' => isset($purchases['raw_material']) ? round($purchases['raw_material'], 2) : null,
            'goods' => isset($purchases['product']) ? round($purchases['product'], 2) : null,
            'other' => round($purchases->except(['raw_material', 'product'])->sum(), 2),
        ];
    }

    private function countAt(CarbonImmutable $date): ?array
    {
        // A warehouse subset or a later count cannot stand in for this closing balance.
        $counts = Stocktake::query()->where('status', Stocktake::STATUS_APPROVED)
            ->whereNull('warehouse_id')->whereDate('count_date', $date->toDateString())->limit(2)->get();
        if ($counts->count() !== 1) {
            return null;
        }

        $lines = $counts->first()->lines()->with('product:id,type,organization_id')->get();
        $amounts = [];
        $missing = $counts->first()->complete_count === null || $counts->first()->complete_count ? 0 : 1;
        foreach ($lines as $line) {
            $type = $line->product?->type?->value;
            if ($line->counted_quantity === null || ! in_array($type, ['product', 'raw_material'], true)
                || ($line->counted_quantity != 0 && $line->unit_cost <= 0)) {
                $missing++;

                continue;
            }
            $amounts[$type] = ($amounts[$type] ?? 0) + $line->counted_quantity * $line->unit_cost;
        }

        return [
            'id' => $counts->first()->id,
            'missing' => $missing,
            'coverage_known' => $counts->first()->complete_count !== null,
            'materials' => ! $missing && isset($amounts['raw_material']) ? round($amounts['raw_material'], 2) : null,
            'goods' => ! $missing && isset($amounts['product']) ? round($amounts['product'], 2) : null,
        ];
    }
}
