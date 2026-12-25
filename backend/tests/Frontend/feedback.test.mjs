import assert from 'node:assert/strict';
import { readFile, readdir } from 'node:fs/promises';
import { resolve } from 'node:path';
import { test } from 'node:test';
import { build, parseSync } from 'vite';

// Use the installed bundler to exercise the actual TypeScript without adding a test framework.
const result = await build({
    configFile: false, logLevel: 'silent',
    resolve: { alias: { '@': resolve('resources/js') } },
    define: { 'process.env.NODE_ENV': '"production"' },
    plugins: [{
        name: 'feedback-test-entry',
        resolveId(id) { if (id.endsWith('feedback-tests')) return '\0feedback-tests'; },
        load(id) {
            if (id !== '\0feedback-tests') return;
            return `export * from '${resolve('resources/js/lib/i18n.ts').replaceAll('\\', '/')}';
                export * from '${resolve('resources/js/lib/locale.ts').replaceAll('\\', '/')}';
                export * from '${resolve('resources/js/lib/error-feedback.ts').replaceAll('\\', '/')}';
                export * from '${resolve('resources/js/lib/http.ts').replaceAll('\\', '/')}';
                export * from '${resolve('resources/js/lib/confirmation.ts').replaceAll('\\', '/')}';`;
        },
    }],
    build: { write: false, minify: false, lib: { entry: 'feedback-tests', formats: ['es'] } },
});
const output = Array.isArray(result) ? result[0].output : result.output;
const code = output.find((item) => item.type === 'chunk').code;
const api = await import(`data:text/javascript;base64,${Buffer.from(code).toString('base64')}`);

test('Arabic covers every English key and preserves interpolation parameters', () => {
    assert.deepEqual(Object.keys(api.dictionaries.en).sort(), Object.keys(api.dictionaries.ar).sort());
    for (const key of Object.keys(api.dictionaries.en)) {
        const parameters = (text) => [...text.matchAll(/\{(\w+)\}/g)].map((match) => match[1]).sort();
        assert.deepEqual(parameters(api.dictionaries.en[key]), parameters(api.dictionaries.ar[key]), key);
        assert.ok(!/\?{3}|\uFFFD/.test(api.dictionaries.ar[key]), key);
    }
});

test('locale changes persist, update direction and retain literal user data', () => {
    const storage = new Map();
    globalThis.localStorage = { getItem: (key) => storage.get(key), setItem: (key, value) => storage.set(key, value) };
    globalThis.document = { documentElement: {}, cookie: '' };
    api.setLocale('ar');
    assert.equal(document.documentElement.dir, 'rtl');
    assert.equal(document.documentElement.lang, 'ar');
    assert.equal(storage.get('acconova.locale'), 'ar');
    assert.equal(api.t('workspace.inside', { name: '<Acme>' }), 'داخل <Acme>');
    api.setLocale('en');
    assert.equal(document.documentElement.dir, 'ltr');
    storage.set('acconova.locale', 'ar');
    api.initializeLocale();
    assert.equal(api.getLocale(), 'ar');
    api.setLocale('en');
});

test('technical messages and malformed validation payloads never reach the user', () => {
    for (const status of [401, 403, 404, 409, 419, 422, 429, 500, 503]) {
        const error = new api.ApiError(status, { message: 'SQLSTATE stack trace', errors: { sku: ['PDOException'] } });
        assert.ok(!/SQLSTATE|PDOException/.test(JSON.stringify({ message: error.message, errors: error.errors })));
    }
    assert.equal(new api.ApiError(422, {
        errors: { sku: ['SQLSTATE'] }, error_codes: { sku: ['unique'] },
    }).errors.sku[0], api.t('errors.sku'));
    assert.deepEqual(api.normalizeApiError({ status: 500, errors: { secret: ['SQL'] } }).fieldErrors, {});
    assert.doesNotThrow(() => api.normalizeApiError({ status: 422, errors: null, error_codes: 'broken' }));
});

test('validation failures name the field and the broken rule', () => {
    api.setLocale('ar');
    const { fieldErrors } = api.normalizeApiError({
        status: 422,
        errors: {
            'lines.1.quantity': ['x'], due_date: ['x'], exchange_rate: ['x'], unknown_field: ['x'],
        },
        error_codes: {
            'lines.1.quantity': ['numeric', 'gt'], due_date: ['dateformat', 'afterorequal'],
            exchange_rate: ['numeric', 'max'], unknown_field: ['weird'],
        },
        error_params: {
            'lines.1.quantity': { gt: ['0'] }, due_date: { afterorequal: ['issue_date'] },
            exchange_rate: { max: ['999999999'] },
        },
    });
    assert.equal(fieldErrors['lines.1.quantity'][0], 'بند 2 — الكمية: أدخل رقمًا صحيحًا.');
    assert.equal(fieldErrors.due_date[0], 'تاريخ الاستحقاق: أدخل تاريخًا صحيحًا.');
    assert.equal(fieldErrors.exchange_rate[0], 'سعر الصرف: أدخل رقمًا صحيحًا.');
    assert.equal(fieldErrors.unknown_field[0], api.t('errors.invalidField'));
    const afterOnly = api.normalizeApiError({
        status: 422, errors: { due_date: ['x'] }, error_codes: { due_date: ['afterorequal'] },
        error_params: { due_date: { afterorequal: ['issue_date'] } },
    }).fieldErrors.due_date[0];
    assert.ok(afterOnly.includes('تاريخ الإصدار'));
    api.setLocale('en');
});

test('server-translated business errors such as insufficient stock are shown as sent', () => {
    const message = 'لا توجد كمية متاحة كافية لتنفيذ هذه العملية.';
    const { fieldErrors } = api.normalizeApiError({
        status: 422, errors: { inventory: [message] },
        error_codes: { inventory: ['inventory_insufficient_stock'] }, safe_errors: { inventory: true },
    });
    assert.equal(fieldErrors.inventory[0], message);
    assert.equal(api.normalizeApiError({
        status: 422, errors: { inventory: [message] }, error_codes: { inventory: ['inventory_insufficient_stock'] },
    }).fieldErrors.inventory[0], api.t('errors.invalidField'));
});

// Use the syntax tree, not source regexes: local bilingual helpers are not
// dictionary calls, and comments or strings are not actual browser dialogs.
function walk(node, visit, ancestors = []) {
    if (!node || typeof node !== 'object') return;
    if (node.type) visit(node, ancestors);
    for (const value of Object.values(node)) {
        if (Array.isArray(value)) value.forEach(child => walk(child, visit, [...ancestors, node]));
        else if (value && typeof value === 'object') walk(value, visit, [...ancestors, node]);
    }
}

test('all literal translation calls reference existing dictionary entries', async () => {
    const files = await readdir('resources/js', { recursive: true });
    for (const file of files.filter(file => /\.tsx?$/.test(file) && !file.includes('locales'))) {
        const source = await readFile(resolve('resources/js', file), 'utf8');
        const { program, errors } = parseSync(file, source);
        assert.equal(errors.length, 0, file);
        const translations = new Set(program.body
            .filter(node => node.type === 'ImportDeclaration' && /(?:^|\/)i18n(?:\.ts)?$/.test(node.source.value))
            .flatMap(node => node.specifiers.filter(specifier => specifier.type === 'ImportSpecifier' && specifier.imported.name === 't').map(specifier => specifier.local.name)));
        walk(program, node => {
            if (node.type !== 'CallExpression' || node.callee.type !== 'Identifier' || !translations.has(node.callee.name)) return;
            const key = node.arguments[0];
            if (key?.type === 'Literal' && typeof key.value === 'string') {
                assert.ok(key.value in api.dictionaries.en, `${file}: ${key.value}`);
            }
        });
    }
});

test('browser dialogs are confined to the necessary synchronous safety boundaries', async () => {
    const files = await readdir('resources/js', { recursive: true });
    for (const file of files.filter(file => /\.tsx?$/.test(file))) {
        const source = await readFile(resolve('resources/js', file), 'utf8');
        const { program } = parseSync(file, source);
        walk(program, (node, ancestors) => {
            if (node.type !== 'CallExpression') return;
            const callee = node.callee;
            const method = callee.type === 'Identifier' ? callee.name :
                callee.type === 'MemberExpression' && ['window', 'globalThis', 'self'].includes(callee.object.name)
                    ? (callee.computed ? callee.property.value : callee.property.name) : null;
            if (method !== 'alert' && method !== 'confirm') return;
            const owner = ancestors.findLast(ancestor => ancestor.type === 'FunctionDeclaration');
            const allowed = file.replaceAll('\\', '/') === 'lib/confirmation.ts' && owner?.id?.name ===
                (method === 'confirm' ? 'confirmBeforeNavigationOrDraftRestore' : 'acknowledgePartialSave');
            assert.ok(allowed, `${file}: browser ${method}`);
        });
    }
});

test('a confirmation is resolved once, cannot overlap and can be interrupted', async () => {
    const first = api.requestConfirmation('First');
    const firstId = api.getPendingConfirmation().id;
    assert.equal(await api.requestConfirmation('Overlapping'), null);
    api.resolveConfirmation(firstId, true);
    assert.equal(await first, true);
    const second = api.requestConfirmation('Second');
    const secondId = api.getPendingConfirmation().id;
    api.resolveConfirmation(firstId, true);
    assert.equal(api.getPendingConfirmation().id, secondId);
    api.resolveConfirmation(secondId, false);
    assert.equal(await second, false);
    const third = api.requestConfirmation('Third');
    api.cancelConfirmation();
    assert.equal(await third, null);
    assert.equal(api.getPendingConfirmation(), null);
});

test('synchronous boundaries preserve browser cancellation and partial-save acknowledgement', () => {
    const previous = globalThis.window;
    const messages = [];
    globalThis.window = {
        confirm: message => { messages.push(message); return false; },
        alert: message => { messages.push(message); },
    };
    try {
        assert.equal(api.confirmBeforeNavigationOrDraftRestore('Unsaved draft'), false);
        api.acknowledgePartialSave('Payment saved without discount');
        assert.deepEqual(messages, ['Unsaved draft', 'Payment saved without discount']);
    } finally {
        if (previous === undefined) delete globalThis.window;
        else globalThis.window = previous;
    }
});
