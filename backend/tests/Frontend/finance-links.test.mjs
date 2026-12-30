import assert from 'node:assert/strict';
import { test } from 'node:test';
import { linkedParty, paymentTab } from '../../resources/js/lib/finance-links.ts';

test('party links keep positive numeric identifiers only', () => {
    assert.equal(linkedParty('?party_id=302&tab=all'), '302');
    for (const q of ['', '?party_id=ddd', '?party_id=0', '?party_id=-1', '?party_id=1.1']) assert.equal(linkedParty(q), '');
});

test('the recurring shortcut is limited to permitted outgoing payments', () => {
    assert.equal(paymentTab('?view=recurring', false, true), 'recurring');
    assert.equal(paymentTab('?view=recurring', false, false), 'transactions');
    assert.equal(paymentTab('?view=recurring', true, true), 'transactions');
    assert.equal(paymentTab('', false, true), 'transactions');
});
