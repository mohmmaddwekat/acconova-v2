<?php

namespace App\Services\Controls;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Read-only control insights: exchange rates, data quality and department spend.
 */
class ControlInsights
{
    public function exchangeRates(
        int $organizationId,
    ): array {
        return DB::table(
            'exchange_rate_history as rate',
        )
            ->leftJoin(
                'financial_documents as document',
                'document.id',
                '=',
                'rate.financial_document_id',
            )
            ->leftJoin(
                'users as user',
                'user.id',
                '=',
                'rate.changed_by',
            )
            ->where(
                'rate.organization_id',
                $organizationId,
            )
            ->latest(
                'rate.recorded_at',
            )
            ->limit(500)
            ->get([
                'rate.id',
                'rate.financial_document_id',
                'rate.base_currency',
                'rate.currency',
                'rate.exchange_rate',
                'rate.source',
                'rate.recorded_at',
                'document.number as document_number',
                'document.kind as document_kind',
                'user.name as changed_by',
            ])
            ->map(fn ($row): array => [
                ...((array) $row),
                'url' => $row->financial_document_id
                        ? (
                            $row->document_kind
                                === 'purchase_invoice'
                                    ? '/app/invoices/purchases/'
                                    : '/app/invoices/sales/'
                        )
                        .$row->financial_document_id
                        : null,
            ])
            ->all();
    }

    public function dataQuality(
        int $organizationId,
    ): array {
        $issues = collect();

        $parties = DB::table('parties')
            ->where(
                'organization_id',
                $organizationId,
            )
            ->whereNull('deleted_at')
            ->get([
                'id',
                'name',
                'company_name',
                'email',
                'phone',
                'tax_number',
            ]);

        foreach ($parties as $party) {
            $label =
                $party->company_name
                ?: $party->name
                ?: '#'.$party->id;

            if (
                ! $party->email
                && ! $party->phone
            ) {
                $issues->push([
                    'id' => 'party-contact-'.$party->id,
                    'entity_type' => 'party',
                    'entity_id' => $party->id,
                    'entity' => $label,
                    'issue' => 'Missing phone and email',
                    'severity' => 'high',
                    'url' => '/app/parties?focus='
                        .$party->id,
                ]);
            }
        }

        $partyGroups = $parties
            ->groupBy(
                fn ($party): string => mb_strtolower(
                    trim(
                        (string) (
                            $party->company_name
                            ?: $party->name
                            ?: ''
                        ),
                    ),
                ),
            )
            ->filter(
                fn ($group, $key): bool => $key !== ''
                    && $group->count() > 1,
            );

        foreach ($partyGroups as $group) {
            foreach ($group as $party) {
                $issues->push([
                    'id' => 'party-duplicate-'.$party->id,
                    'entity_type' => 'party',
                    'entity_id' => $party->id,
                    'entity' => $party->company_name
                        ?: $party->name
                        ?: '#'.$party->id,
                    'issue' => 'Possible duplicate party name',
                    'severity' => 'warning',
                    'url' => '/app/parties?focus='
                        .$party->id,
                ]);
            }
        }

        $products = DB::table('products')
            ->where(
                'organization_id',
                $organizationId,
            )
            ->whereNull('deleted_at')
            ->get([
                'id',
                'name',
                'sku',
                'type',
                'cost_price',
            ]);

        foreach ($products as $product) {
            if (
                in_array(
                    $product->type,
                    [
                        'product',
                        'raw_material',
                    ],
                    true,
                )
                && (float) $product->cost_price <= 0
            ) {
                $issues->push([
                    'id' => 'product-cost-'.$product->id,
                    'entity_type' => 'product',
                    'entity_id' => $product->id,
                    'entity' => $product->name,
                    'issue' => 'Physical product has no cost',
                    'severity' => 'high',
                    'url' => '/app/products?focus='
                        .$product->id,
                ]);
            }
        }

        $productGroups = $products
            ->groupBy(
                fn ($product): string => mb_strtolower(
                    trim(
                        (string) $product->name,
                    ),
                ),
            )
            ->filter(
                fn ($group, $key): bool => $key !== ''
                    && $group->count() > 1,
            );

        foreach ($productGroups as $group) {
            foreach ($group as $product) {
                $issues->push([
                    'id' => 'product-duplicate-'.$product->id,
                    'entity_type' => 'product',
                    'entity_id' => $product->id,
                    'entity' => $product->name,
                    'issue' => 'Possible duplicate product name',
                    'severity' => 'warning',
                    'url' => '/app/products?focus='
                        .$product->id,
                ]);
            }
        }

        return $issues
            ->take(500)
            ->values()
            ->all();
    }

    public function departmentSpend(
        int $organizationId,
        int $departmentId,
        string $currency,
        CarbonImmutable $month,
    ): float {
        return (float) DB::table(
            'cash_movements',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'department_id',
                $departmentId,
            )
            ->where(
                'currency',
                $currency,
            )
            ->where(
                'direction',
                'outgoing',
            )
            ->where(
                'status',
                'posted',
            )
            ->whereYear(
                'movement_date',
                $month->year,
            )
            ->whereMonth(
                'movement_date',
                $month->month,
            )
            ->where(function ($query): void {
                $query
                    ->where('method', '!=', 'check')
                    ->orWhereNull('check_status')
                    ->orWhereNotIn(
                        'check_status',
                        [
                            'bounced',
                            'cancelled',
                        ],
                    );
            })
            ->sum('amount');
    }
}
