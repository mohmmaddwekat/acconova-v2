import assert from 'node:assert/strict';
import { test } from 'node:test';
import { stocktakeBalances } from '../../resources/js/lib/stocktake-position.ts';

test('trade gap excludes inventory, payroll and unrelated liability accounts', () => {
    const balances = stocktakeBalances({
        customers: { total: 92498.97 }, suppliers: { total: 96068.62 },
        assets: [{ code: '1200', amount: -16987.44 }, { code: '1100', amount: 92500 }],
        liabilities: [{ code: '2000', amount: 96000 }, { code: '2900', amount: -28565.3 }],
        staff: { due_total: 49985.14 },
    });
    assert.equal(balances.netTrade, -3569.65);
    assert.equal(balances.ledgerStock, -16987.44);
    assert.equal(balances.customerDifference, 1.03);
    assert.equal(balances.supplierDifference, -68.62);
});

test('missing zero ledger accounts still expose outstanding party records', () => {
    const balances = stocktakeBalances({
        customers: { total: 101.01 }, suppliers: { total: 100 }, assets: [], liabilities: [],
    });
    assert.equal(balances.netTrade, 1.01);
    assert.equal(balances.customerDifference, -101.01);
    assert.equal(balances.supplierDifference, -100);
});
