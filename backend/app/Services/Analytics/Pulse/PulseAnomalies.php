<?php

namespace App\Services\Analytics\Pulse;

use App\Models\Product;
use App\Services\Finance\FinanceAuthorization;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Detects anomalies in the business pulse.
 */
class PulseAnomalies
{
    public function anomalies(
        Request $request,
    ): JsonResponse {
        $organizationId = app(TenantContext::class)->id();
        $items = collect();

        if (FinanceAuthorization::allows(
            $request->user(),
            'finance.sales.view',
        )) {
            $balances = DB::table('financial_documents as d')
                ->leftJoin('parties as p', 'p.id', '=', 'd.party_id')
                ->where('d.organization_id', $organizationId)
                ->where('d.kind', 'sale_invoice')
                ->whereIn('d.status', PulseCashflowAndFollowUps::OPEN_DOCUMENT_STATUSES)
                ->where('d.balance_due', '>', 0)
                ->whereNotNull('d.party_id')
                ->selectRaw(
                    'd.party_id,
                     COALESCE(p.company_name, p.name) as party_name,
                     SUM(d.balance_due) as outstanding,
                     MIN(d.currency) as currency',
                )
                ->groupBy(
                    'd.party_id',
                    'p.company_name',
                    'p.name',
                )
                ->get();

            $positiveAverage = (float) (
                $balances->avg(
                    fn ($row) => (float) $row->outstanding,
                )
                ?: 0
            );

            if ($positiveAverage > 0) {
                $balances
                    ->filter(
                        fn ($row) => (float) $row->outstanding
                            >= $positiveAverage * 3,
                    )
                    ->sortByDesc(
                        fn ($row) => (float) $row->outstanding,
                    )
                    ->take(20)
                    ->each(function ($row) use ($items, $positiveAverage): void {
                        $items->push([
                            'key' => 'party-balance-'.$row->party_id,
                            'severity' => 'review',
                            'kind' => 'unusual_customer_balance',
                            'title' => $row->party_name
                                ?: '#'.$row->party_id,
                            'detail' => number_format(
                                (float) $row->outstanding,
                                2,
                            )
                                .' '.$row->currency
                                .' · ~'
                                .number_format(
                                    (float) $row->outstanding
                                    / $positiveAverage,
                                    1,
                                )
                                .'× average open customer balance',
                            'url' => '/app/parties?focus='.$row->party_id,
                        ]);
                    });
            }
        }

        Product::query()
            ->where(function ($query): void {
                $query
                    ->whereNull('cost_price')
                    ->orWhere('cost_price', '<=', 0);
            })
            ->limit(50)
            ->get([
                'id',
                'name',
                'sku',
            ])
            ->each(function (Product $product) use ($items): void {
                $items->push([
                    'key' => 'no-cost-'.$product->id,
                    'severity' => 'warning',
                    'kind' => 'product_without_cost',
                    'title' => $product->name,
                    'detail' => $product->sku,
                    'url' => '/app/products?focus='.$product->id,
                ]);
            });

        if (
            FinanceAuthorization::allows(
                $request->user(),
                'finance.sales.view',
            )
            || FinanceAuthorization::allows(
                $request->user(),
                'finance.purchases.view',
            )
        ) {
            DB::table('financial_documents')
                ->where('organization_id', $organizationId)
                ->whereNotIn('status', ['draft', 'voided'])
                ->selectRaw(
                    'kind, party_id, issue_date, total, COUNT(*) as duplicate_count, MIN(id) as first_id',
                )
                ->groupBy(
                    'kind',
                    'party_id',
                    'issue_date',
                    'total',
                )
                ->havingRaw('COUNT(*) > 1')
                ->limit(30)
                ->get()
                ->each(function ($duplicate) use ($items): void {
                    $items->push([
                        'key' => 'duplicate-'.$duplicate->first_id,
                        'severity' => 'review',
                        'kind' => 'possible_duplicate_invoice',
                        'title' => 'Possible duplicate invoice',
                        'detail' => $duplicate->duplicate_count
                            .' records · '
                            .$duplicate->issue_date
                            .' · '
                            .$duplicate->total,
                        'url' => $duplicate->kind === 'sale_invoice'
                            ? '/app/invoices/sales/'.$duplicate->first_id
                            : '/app/invoices/purchases/'.$duplicate->first_id,
                    ]);
                });

            DB::table('financial_document_lines as l')
                ->join(
                    'financial_documents as d',
                    'd.id',
                    '=',
                    'l.financial_document_id',
                )
                ->leftJoin(
                    'products as p',
                    'p.id',
                    '=',
                    'l.product_id',
                )
                ->where('d.organization_id', $organizationId)
                ->whereNotIn('d.status', ['draft', 'voided'])
                ->whereNotNull('l.product_id')
                ->orderByDesc('l.id')
                ->limit(1500)
                ->get([
                    'l.id',
                    'l.product_id',
                    'l.unit_price',
                    'l.description',
                    'd.id as document_id',
                    'd.kind',
                    'p.name as product_name',
                    'p.unit_price as catalog_price',
                    'p.cost_price as cost_price',
                ])
                ->filter(function ($row): bool {
                    $baseline = $row->kind === 'sale_invoice'
                        ? (float) $row->catalog_price
                        : (float) $row->cost_price;
                    $entered = (float) $row->unit_price;

                    if ($baseline <= 0 || $entered <= 0) {
                        return false;
                    }

                    $ratio = $entered / $baseline;

                    return $ratio >= 3
                        || $ratio <= (1 / 3);
                })
                ->take(40)
                ->each(function ($row) use ($items): void {
                    $items->push([
                        'key' => 'price-'.$row->id,
                        'severity' => 'warning',
                        'kind' => 'unusual_price',
                        'title' => $row->product_name
                            ?: $row->description,
                        'detail' => $row->unit_price,
                        'url' => $row->kind === 'sale_invoice'
                            ? '/app/invoices/sales/'.$row->document_id
                            : '/app/invoices/purchases/'.$row->document_id,
                    ]);
                });
        }

        if (FinanceAuthorization::allows(
            $request->user(),
            'finance.cash.view',
        )) {
            $recent = DB::table('cash_movements')
                ->where('organization_id', $organizationId)
                ->where('status', 'posted')
                ->where('direction', 'outgoing')
                ->latest('movement_date')
                ->limit(200)
                ->get([
                    'id',
                    'number',
                    'amount',
                    'currency',
                ]);

            $average = $recent->avg(
                fn ($row) => (float) $row->amount,
            ) ?: 0;

            if ($average > 0) {
                $recent
                    ->filter(
                        fn ($row) => (float) $row->amount
                            >= $average * 3,
                    )
                    ->take(20)
                    ->each(function ($row) use ($items, $average): void {
                        $items->push([
                            'key' => 'cash-'.$row->id,
                            'severity' => 'review',
                            'kind' => 'large_payment',
                            'title' => $row->number,
                            'detail' => number_format(
                                (float) $row->amount,
                                2,
                            )
                                .' '.$row->currency
                                .' · ~'
                                .number_format(
                                    (float) $row->amount / $average,
                                    1,
                                )
                                .'× recent average',
                            'url' => '/app/payments/'.$row->id,
                        ]);
                    });
            }
        }

        return response()->json([
            'data' => [
                'items' => $items->values(),
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }
}
