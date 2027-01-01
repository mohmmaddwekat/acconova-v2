import assert from 'node:assert/strict';
import { test } from 'node:test';
import { incomeMonthRange, summarizeProfit } from '../../resources/js/lib/income-summary.ts';

test('monthly drilldown respects partial months and leap years', () => {
    const period = { from: '2024-01-12', to: '2024-03-17' };
    assert.deepEqual(incomeMonthRange('2024-01', period), { from: '2024-01-12', to: '2024-01-31' });
    assert.deepEqual(incomeMonthRange('2024-02', period), { from: '2024-02-01', to: '2024-02-29' });
    assert.deepEqual(incomeMonthRange('2024-03', period), { from: '2024-03-01', to: '2024-03-17' });
});

const report = {
    totals: { net_profit: null },
    months: { jan: { net_profit: 50 }, feb: { net_profit: null }, mar: { net_profit: -20 } },
    estimate: { items: [{ quantity: 3 }, { quantity: 2 }], before_missing_costs: 100 },
};

test('missing costs show only complete months and identify excluded months', () => {
    for (const price of ['', '0', '-1', 'Infinity', 'abc']) {
        const summary = summarizeProfit(report, ['2', price]);
        assert.deepEqual(summary.incomplete, ['feb']);
        assert.equal(summary.missing, 1);
        assert.equal(summary.estimated, null);
        assert.equal(summary.result, 30);
    }
});

test('no complete months leaves the result unknown, not zero', () => {
    assert.equal(summarizeProfit({ ...report, months: { feb: report.months.feb } }, []).result, null);
});

test('a complete estimate includes quantities and can show a loss without changing the partial result', () => {
    const summary = summarizeProfit(report, ['30', '10']);
    assert.equal(summary.estimated, -10);
    assert.equal(summary.result, -10);
    assert.equal(summary.partial, 30);
});

test('recorded break-even takes priority over an estimate', () => {
    const summary = summarizeProfit({ ...report, totals: { net_profit: 0 } }, ['30', '10']);
    assert.equal(summary.result, 0);
    assert.equal(summary.estimated, null);
});
