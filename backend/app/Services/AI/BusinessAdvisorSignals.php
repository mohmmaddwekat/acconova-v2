<?php

namespace App\Services\AI;

/**
 * Deterministic signals from the already permission-filtered snapshot.
 * They are observations, not predictions, risk scores or business benchmarks.
 */
final class BusinessAdvisorSignals
{
    public static function fromBlocks(array $blocks): array
    {
        $signals = [];
        $scenarios = [];

        foreach ($blocks as $block) {
            foreach ($block['metrics'] as $metric) {
                $key = $metric['key'];
                $value = $metric['current'];
                $previous = $metric['previous'];
                $source = $block['source'];
                $unit = $metric['unit'];
                $type = match (true) {
                    $block['key'] === 'sales' && $key === 'invoiced_total' && $previous !== null && $value > $previous => 'sales_growth',
                    $block['key'] === 'sales' && $key === 'invoiced_total' && $previous !== null && $value < $previous => 'sales_decline',
                    $block['key'] === 'sales_overdue' && $key === 'overdue_balance' && $value > 0 => 'collect_overdue',
                    $block['key'] === 'purchases_overdue' && $key === 'overdue_balance' && $value > 0 => 'review_payables',
                    $key === 'actual_cash_net' && $value < 0 => 'actual_cash_outflow',
                    $key === 'actual_cash_excluded_count' && $value > 0 => 'actual_cash_excluded',
                    $key === 'actual_cash_bank_issue_count' && $value > 0 => 'actual_cash_bank_issues',
                    $key === 'cash_net' && $value < 0 => 'cash_outflow',
                    $key === 'cash_closing' && $value < 0 => 'negative_cash_box',
                    $key === 'out_of_stock_products' && $value > 0 => 'stockouts',
                    $key === 'low_stock_products' && $value > 0 => 'low_stock',
                    $key === 'order_overdue' && $value > 0 => 'overdue_orders',
                    $key === 'order_uninvoiced' && $value > 0 => 'uninvoiced_orders',
                    $key === 'order_without_expected_date' && $value > 0 => 'orders_missing_date',
                    $key === 'order_missing_lines' && $value > 0 => 'orders_missing_lines',
                    $block['key'] === 'contracts_current' && $key === 'contract_expired_active' && $value > 0 => 'expired_contracts',
                    $block['key'] === 'contracts_current' && $key === 'contract_overdue_obligations' && $value > 0 => 'overdue_contract_obligations',
                    $block['key'] === 'contracts_current' && $key === 'contract_renewal_due' && $value > 0 => 'contract_renewal',
                    $key === 'inbound_overdue_response' && $value > 0 => 'overdue_customer_requests',
                    $key === 'pipeline_overdue_followup' && $value > 0 => 'overdue_sales_followup',
                    $key === 'margin_missing_cost_or_line' && $value > 0 => 'margin_evidence_missing',
                    $key === 'pipeline_unknown_currency' && $value > 0 => 'pipeline_currency_missing',
                    $key === 'expired_open_tenders' && $value > 0 => 'expired_tenders',
                    default => null,
                };

                if ($type !== null) {
                    $signals[] = [
                        'type' => $type,
                        'block' => $block['key'],
                        'metric' => $key,
                        'severity' => match ($type) {
                            'sales_growth' => 'positive',
                            'negative_cash_box', 'cash_outflow', 'actual_cash_outflow', 'stockouts', 'overdue_orders', 'expired_contracts', 'overdue_contract_obligations', 'overdue_customer_requests' => 'attention',
                            default => 'review',
                        },
                        'current' => $value,
                        'previous' => $previous,
                        'unit' => $unit,
                        'source' => $source,
                        'timing' => $block['timing'],
                        'change_percent' => $previous !== null && $previous > 0
                            ? round(($value - $previous) / $previous * 100, 2) : null,
                    ];
                }

                $scenario = match (true) {
                    $block['key'] === 'sales_overdue' && $key === 'overdue_balance' && $value > 0 => 'collection',
                    $block['key'] === 'purchases' && $key === 'invoiced_total' && $value > 0 => 'purchase_reduction',
                    $block['key'] === 'sales' && $key === 'invoiced_total' && $value > 0 => 'invoice_growth',
                    default => null,
                };
                if ($scenario !== null) {
                    $scenarios[] = [
                        'type' => $scenario,
                        'base' => $value,
                        'unit' => $unit,
                        'source' => $source,
                        'timing' => $block['timing'],
                        'block' => $block['key'],
                    ];
                }
            }
        }

        // Keep priorities understandable, rather than manufacturing a numeric health score.
        $priority = ['attention' => 0, 'review' => 1, 'positive' => 2];
        usort($signals, fn (array $a, array $b): int => $priority[$a['severity']] <=> $priority[$b['severity']]);

        return compact('signals', 'scenarios');
    }
}
