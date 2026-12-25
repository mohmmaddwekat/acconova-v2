import assert from 'node:assert/strict';
import { test } from 'node:test';
import { applyFormulas, buildPivot } from '../../resources/js/lib/report-studio-calculations.ts';

const formula = (name, expression) => ({ id: name, name, expression });

test('formulas respect operator precedence, parentheses, negative numbers and decimals', () => {
    const rows = applyFormulas([{ price: '4.5', qty: 3 }], [
        formula('subtotal', '[price] * [qty]'),
        formula('total', '[subtotal] + 2 * 3'),
        formula('adjusted', '-([subtotal] - 2.5)'),
    ]);
    assert.deepEqual(rows, [{ price: '4.5', qty: 3, subtotal: 13.5, total: 19.5, adjusted: -11 }]);
});

test('missing fields, invalid expressions and division by zero remain unknown', () => {
    const [row] = applyFormulas([{ amount: null }], [
        formula('missing', '[amount] + 3'),
        formula('undefined', '[missing]'),
        formula('zero', '5 / 0'),
        formula('invalid', '1 + x'),
        formula('unbalanced', '(5 + 2'),
    ]);
    assert.deepEqual(row, { amount: null, missing: null, undefined: null, zero: null, invalid: null, unbalanced: null });
});

test('calculated columns can reference earlier columns without changing source rows', () => {
    const input = [{ amount: 10 }];
    const result = applyFormulas(input, [formula('double', '[amount] * 2'), formula('next', '[double] + 1')]);
    assert.deepEqual(result, [{ amount: 10, double: 20, next: 21 }]);
    assert.deepEqual(input, [{ amount: 10 }]);
});

const config = { row: 'customer', column: 'month', value: 'amount', aggregation: 'sum' };
const data = [
    { customer: 'A', month: 'Jan', amount: 10 },
    { customer: 'A', month: 'Jan', amount: '5' },
    { customer: 'A', month: 'Feb', amount: null },
    { customer: 'B', month: 'Feb', amount: 8 },
];

test('pivot sums by row and column and keeps unknown values distinct from empty buckets', () => {
    assert.deepEqual(buildPivot(data, config), {
        columns: ['Jan', 'Feb'],
        rows: [{ label: 'A', values: { Jan: 15, Feb: null } }, { label: 'B', values: { Jan: 0, Feb: 8 } }],
    });
});

test('pivot averages and counts retain the established null-value rules', () => {
    const average = buildPivot(data, { ...config, aggregation: 'avg' });
    assert.deepEqual(average.rows[0].values, { Jan: 7.5, Feb: null });
    const count = buildPivot(data, { ...config, aggregation: 'count' });
    assert.deepEqual(count.rows[0].values, { Jan: 2, Feb: 1 });
});

test('pivot supports a single total column and requires row and value fields', () => {
    assert.equal(buildPivot(data, { ...config, row: '' }), null);
    assert.equal(buildPivot(data, { ...config, value: '' }), null);
    assert.deepEqual(buildPivot(data, { ...config, column: '' }), {
        columns: ['Total'],
        rows: [{ label: 'A', values: { Total: null } }, { label: 'B', values: { Total: 8 } }],
    });
});
