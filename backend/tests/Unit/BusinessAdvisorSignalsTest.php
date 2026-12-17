<?php

namespace Tests\Unit;

use App\Services\AI\BusinessAdvisorSignals;
use PHPUnit\Framework\TestCase;

final class BusinessAdvisorSignalsTest extends TestCase
{
    public function test_signals_and_scenarios_do_not_combine_currencies_or_invent_baselines(): void
    {
        $data = BusinessAdvisorSignals::fromBlocks([
            [
                'key' => 'sales',
                'source' => '/app/invoices',
                'timing' => 'period',
                'metrics' => [
                    ['key' => 'invoiced_total', 'current' => 150, 'previous' => 100, 'unit' => 'ILS'],
                    ['key' => 'invoiced_total', 'current' => 20, 'previous' => 0, 'unit' => 'USD'],
                ],
            ],
            [
                'key' => 'sales_overdue',
                'source' => '/app/reports/ar-aging',
                'timing' => 'current',
                'metrics' => [
                    ['key' => 'overdue_balance', 'current' => 40, 'previous' => null, 'unit' => 'USD'],
                ],
            ],
            [
                'key' => 'inventory',
                'source' => '/app/inventory/intelligence',
                'timing' => 'current',
                'metrics' => [
                    ['key' => 'out_of_stock_products', 'current' => 2, 'previous' => null, 'unit' => 'products'],
                    ['key' => 'low_stock_products', 'current' => 0, 'previous' => null, 'unit' => 'products'],
                ],
            ],
        ]);

        self::assertSame(['stockouts', 'collect_overdue', 'sales_growth', 'sales_growth'], array_column($data['signals'], 'type'));
        self::assertSame(50.0, $data['signals'][2]['change_percent']);
        self::assertNull($data['signals'][3]['change_percent']);
        self::assertSame('USD', $data['signals'][1]['unit']);
        self::assertSame(['invoice_growth', 'invoice_growth', 'collection'], array_column($data['scenarios'], 'type'));
        self::assertSame([150, 20, 40], array_column($data['scenarios'], 'base'));
        self::assertSame(['ILS', 'USD', 'USD'], array_column($data['scenarios'], 'unit'));
    }

    public function test_empty_snapshot_has_no_signals_or_scenarios(): void
    {
        self::assertSame(['signals' => [], 'scenarios' => []], BusinessAdvisorSignals::fromBlocks([]));
    }
}
