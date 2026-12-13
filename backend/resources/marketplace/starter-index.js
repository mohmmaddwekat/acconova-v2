// A starter tool for AccoNova. It reads open invoices through the gateway and shows them in the site's look.
// Everything here runs inside a sandbox: no network, no cookies, no access to the host page except the gateway.

const PARAMS = new URLSearchParams(location.search);
const AR = (PARAMS.get('lang') || navigator.language || '').toLowerCase().startsWith('ar');
const COMPACT = PARAMS.get('slot') !== null; // shown inside a site page: render a small summary
const T = AR
    ? { title: 'الفواتير المفتوحة', empty: 'لا توجد فواتير مفتوحة', error: 'تعذر تحميل البيانات', retry: 'إعادة المحاولة', locked: 'هذه الميزة غير متاحة في خطتك', loading: 'جارٍ التحميل…' }
    : { title: 'Open invoices', empty: 'No open invoices', error: 'Could not load data', retry: 'Retry', locked: 'This feature is not included in your plan', loading: 'Loading…' };

document.documentElement.dir = AR ? 'rtl' : 'ltr';

// 1) Talk to AccoNova data only through the gateway.
let counter = 0;
const waiting = new Map();

window.addEventListener('message', event => {
    if (event.source !== window.parent || event.data?.type !== 'acconova:response') return;

    const resolve = waiting.get(event.data.id);
    waiting.delete(event.data.id);
    resolve?.(event.data);
});

function call(capability, params = {}) {
    return new Promise((resolve, reject) => {
        const id = `r${++counter}`;
        const timer = setTimeout(() => { waiting.delete(id); reject(new Error('timeout')); }, 15000);

        waiting.set(id, reply => { clearTimeout(timer); resolve(reply); });
        window.parent.postMessage({ type: 'acconova:request', id, capability, params }, '*');
    });
}

// 2) Site colours (light and dark) so the tool looks like part of the site.
const style = document.createElement('style');
style.textContent = `
:root{--bg:#fff;--card:#f8fbff;--line:#CDE8FE;--text:#011C32;--muted:#045495;--accent:#068CF0}
@media (prefers-color-scheme:dark){:root{--bg:#011C32;--card:#012640;--line:#033863;--text:#E6F3FE;--muted:#9CD1FC;--accent:#38A3FA}}
body{margin:0;padding:${COMPACT ? '0' : '24px'};font:14px/1.5 system-ui,"IBM Plex Sans Arabic",sans-serif;color:var(--text);background:var(--bg)}
.card{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:16px}
h1{font-size:16px;margin:0 0 12px}
table{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums}
td,th{padding:8px 4px;border-bottom:1px solid var(--line);text-align:start}
th{color:var(--muted);font-size:12px}
button{background:var(--accent);color:#fff;border:0;border-radius:8px;padding:6px 12px;cursor:pointer}
.note{color:var(--muted)}
`;
document.head.appendChild(style);

// 3) Always design the four states: loading, empty, error, locked.
const root = document.getElementById('root');

function show(...nodes) { root.replaceChildren(...nodes); }
function box(...children) {
    const element = document.createElement('div');
    element.className = 'card';
    element.append(...children);
    return element;
}
function text(value, tag = 'p', className = 'note') {
    const element = document.createElement(tag);
    element.className = className;
    element.textContent = value;
    return element;
}

async function main() {
    show(box(text(T.loading)));

    const reply = await call('invoices.list', { open: true, limit: COMPACT ? 5 : 25 });

    if (! reply.ok) {
        if (String(reply.error).includes('403') || /plan|feature/i.test(String(reply.error))) return show(box(text(T.locked)));
        throw new Error(reply.error);
    }

    const rows = reply.data?.data ?? reply.data ?? [];

    if (rows.length === 0) return show(box(text(T.empty)));

    const table = document.createElement('table');
    rows.forEach(row => {
        const line = table.insertRow();
        line.insertCell().textContent = row.number ?? row.id;
        line.insertCell().textContent = row.party_name ?? '';
        line.insertCell().textContent = row.outstanding ?? row.total ?? '';
    });

    show(box(text(T.title, 'h1', ''), table));
}

main().catch(() => {
    const retry = document.createElement('button');
    retry.textContent = T.retry;
    retry.addEventListener('click', () => location.reload());
    show(box(text(T.error), retry));
});
