import assert from 'node:assert/strict';
import { test } from 'node:test';
import { buildPayrollStatement, payrollRequestId } from '../../resources/js/lib/payroll-statement.ts';

const month = (period, earned, paid, status = 'due') => ({
    period, net_entitlement: String(earned), payments: String(paid), status,
});

test('statement carries unpaid earnings and overpayments across months without changing the input order', () => {
    const rows = [month('2026-03', 3000, 0), month('2026-02', 3000, 4000), month('2026-01', 3000, 1500)];
    const result = buildPayrollStatement(rows);
    assert.deepEqual(result.rows.map((row) => [row.period, row.opening_balance, row.closing_balance]), [
        ['2026-01', 0, 1500], ['2026-02', 1500, 500], ['2026-03', 500, 3500],
    ]);
    assert.equal(result.closing, 3500);
    assert.equal(result.net, 9000);
    assert.equal(result.paid, 5500);
    assert.equal(rows[0].period, '2026-03');
});

test('a year filter retains earlier balances and excludes later earnings', () => {
    const result = buildPayrollStatement([
        month('2025-12', 3000, 1000), month('2026-01', 3000, 4000), month('2027-01', 9000, 0),
    ], '2026');
    assert.equal(result.opening, 2000);
    assert.equal(result.closing, 1000);
    assert.equal(result.net, 3000);
    assert.equal(result.paid, 4000);
    assert.equal(result.rows.length, 1);
    assert.equal(result.rows[0].opening_balance, 2000);
});

test('hidden empty months and page slices preserve full-history balances', () => {
    const rows = [month('2026-01', 3000, 2000), month('2026-02', 0, 0, 'empty'), month('2026-03', 3000, 0)];
    const hidden = buildPayrollStatement(rows);
    const shown = buildPayrollStatement(rows, 'all', true);
    assert.equal(hidden.rows.length, 2);
    assert.equal(shown.rows.length, 3);
    assert.equal(hidden.closing, shown.closing);
    assert.equal(hidden.rows.slice(1)[0].opening_balance, 1000);
    assert.equal([...hidden.rows].reverse()[0].closing_balance, 4000);
});

test('advances already deducted from net earnings are not deducted again', () => {
    const result = buildPayrollStatement([month('2026-01', -500, 100), month('2026-02', 2500, 1000)]);
    assert.equal(result.rows[0].closing_balance, -600);
    assert.equal(result.rows[1].opening_balance, -600);
    assert.equal(result.closing, 900);
});

test('four-decimal precision is retained across monthly balances', () => {
    const result = buildPayrollStatement([month('2026-01', '100.0049', '100'), month('2026-02', '0.0049', '0')]);
    assert.equal(result.rows[1].opening_balance, 0.0049);
    assert.equal(result.closing, 0.0098);
});

test('empty history and a year without movements still have consistent closing balances', () => {
    assert.deepEqual(buildPayrollStatement([]), { rows: [], opening: 0, net: 0, paid: 0, closing: 0 });
    const result = buildPayrollStatement([month('2025-12', 3000, 500)], '2026');
    assert.equal(result.opening, 2500);
    assert.equal(result.closing, 2500);
    assert.equal(result.rows.length, 0);
});

test('payment request identifiers satisfy UUID validation on secure and local HTTP hosts', () => {
    const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;
    assert.match(payrollRequestId(), uuid);
    const descriptor = Object.getOwnPropertyDescriptor(globalThis, 'crypto');
    try {
        Object.defineProperty(globalThis, 'crypto', { configurable: true, value: undefined });
        const first = payrollRequestId();
        assert.match(first, uuid);
        assert.notEqual(first, payrollRequestId());
    } finally {
        if (descriptor) Object.defineProperty(globalThis, 'crypto', descriptor);
        else delete globalThis.crypto;
    }
});
