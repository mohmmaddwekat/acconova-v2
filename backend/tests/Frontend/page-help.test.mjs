import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { registerHooks } from 'node:module';
import { test } from 'node:test';

// Resolve the same extensionless local TS imports used in the Vite application.
const hooks = registerHooks({
    resolve(id, context, next) {
        return next(id.startsWith('.') && !id.endsWith('.ts') ? id + '.ts' : id, context);
    },
});
const { findGuideEntries, guideSections, searchGuide } = await import('../../resources/js/features/guide/index.ts');
const { adminGuide } = await import('../../resources/js/features/guide/content/admin.ts');
hooks.deregister();

test('each workspace route opens page instructions in both languages and guide links resolve', t => {
    const routes = JSON.parse(execFileSync('php', ['artisan', 'route:list', '--json', '--path=app'], {
        cwd: new URL('../../', import.meta.url), encoding: 'utf8',
    })).filter(r => r.method.includes('GET') && /^app(\/|$)/.test(r.uri)).map(r => '/' + r.uri);
    assert.ok(routes.length);
    const missing = [];
    for (const path of routes) {
        const example = path.replace('{kind}', 'daily').replace('{side}', 'sales').replace(/\{\w+\}/g, '42');
        const entries = findGuideEntries(example + '/?from=dashboard#details');
        if (!entries.some(e => e.paths.some(rule => rule.replace(/\$$/, '') === path))) missing.push(path);
        for (const entry of entries) {
            assert.ok(entry.steps.length >= 2, entry.id);
            for (const value of [entry.title, entry.benefit, ...entry.steps]) {
                assert.ok(value.ar.trim() && value.en.trim(), entry.id);
            }
        }
    }
    assert.deepEqual(missing, []);
    const entries = guideSections.flatMap(s => s.entries);
    assert.equal(new Set(entries.map(e => e.id)).size, entries.length);
    for (const e of entries) assert.ok(routes.includes(e.href.split('?')[0]), e.href);
    t.diagnostic(routes.length + ' workspace routes, ' + entries.length + ' searchable tutorials');
});

test('dynamic IDs, static siblings and admin help stay distinct', () => {
    const first = path => findGuideEntries(path)[0].id;
    assert.equal(first('/app/payments/create'), 'payment');
    assert.equal(first('/app/payments/recurring'), 'page-payments-recurring');
    assert.equal(first('/app/payments/37'), 'page-payments-movement');
    assert.equal(first('/app/parties/42/statement'), 'page-parties-party-statement');
    assert.equal(first('/app/finance/offsets'), 'page-finance-offsets');
    assert.notEqual(first('/app/task-management/teams/create'), first('/app/task-management/teams/1'));
    assert.ok(searchGuide('المقاصة', 'ar').flatMap(s => s.entries).some(e => e.id === 'page-finance-offsets'));
    assert.equal(adminGuide('manual-payments').title.en, 'Manual payments');
    assert.deepEqual(findGuideEntries('/admin/manual-payments'), []);
});
