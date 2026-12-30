import assert from 'node:assert/strict';
import { test } from 'node:test';
import { statementRows } from '../../resources/js/lib/statement-offsets.ts';

test('only the combined customer copy hides matched zero-effect offsets', () => {
    const base = { type: 'offset', offset_group: 'group', debit: '0.0000', credit: '0.0000', balance: '-3000' };
    const purchase = { type: 'invoice', credit: '5000', debit: '0', balance: '-5000' };
    const sale = { type: 'invoice', debit: '2000', credit: '0', balance: '-3000' };
    const leg = { ...base, type: 'adjustment', credit: '2000' };
    const other = { ...base, debit: '0.0001' };
    const rows = [purchase, sale, base, leg, other];
    assert.deepEqual(statementRows(rows, 'all', false), [purchase, sale, leg, other]);
    assert.deepEqual(statementRows(rows, 'all', true), rows);
    for (const scope of ['customer', 'supplier']) assert.deepEqual(statementRows(rows, scope, false), rows);
});
