import { AdminShell } from '@/layouts/AdminShell';
import { card, primary, secondary } from '@/features/marketplace/adminShared';
import { useLocale } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Check, Copy, Download, Info, Lightbulb } from 'lucide-react';
import { useState, type PropsWithChildren, type ReactNode } from 'react';

type Props = { adminEmail: string; placements: Record<string, [string, string, number, string | null, string, string]>; positions: string[] };
type Pair = [string, string];

const MANIFEST = `{
  "slug": "ar-aging",
  "name": { "en": "Receivables Aging", "ar": "تقادم الذمم" },
  "description": { "en": "See who owes you and for how long.", "ar": "اعرف مين عليه ذمم وكم صار له متأخر." },
  "version": "1.2.0",
  "entrypoint": "dist/index.js",
  "app_min_version": "3.8.0",
  "systems": ["ais", "crm"],
  "permissions": ["read_invoices"],
  "features": [
    { "key": "aging", "name": { "en": "Aging buckets", "ar": "فترات التقادم" } },
    { "key": "export", "name": { "en": "CSV export", "ar": "تصدير CSV" } }
  ],
  "feature_gates": { "invoices.aging": "aging", "invoices.export": "export" },
  "plans": [
    { "key": "free", "name": { "en": "Free", "ar": "مجاني" }, "billing_type": "free", "features": ["aging"] },
    { "key": "pro", "name": { "en": "Pro", "ar": "احترافي" }, "billing_type": "subscription", "monthly": 9, "yearly": 90, "features": ["aging", "export"] }
  ],
  "help": {
    "en": {
      "steps": ["Open the tool from Marketplace > My tools.", "Read the aging bar to see how old the debts are."],
      "terms": [{ "term": "Overdue", "text": "An invoice past its due date." }],
      "faq": [{ "q": "Why is the export locked?", "a": "It is part of the Pro plan." }]
    },
    "ar": {
      "steps": ["افتح الأداة من المتجر ثم أدواتي.", "اقرأ شريط التقادم لتعرف أعمار الديون."],
      "terms": [{ "term": "متأخر", "text": "فاتورة تجاوزت تاريخ استحقاقها." }],
      "faq": [{ "q": "لماذا التصدير مقفل؟", "a": "هو جزء من الخطة الاحترافية." }]
    }
  },
  "changelog": { "en": "Added CSV export and aging buckets.", "ar": "إضافة تصدير CSV وفترات التقادم." },
  "placements": [{ "slot": "reports.section", "position": "bottom" }, "dashboard.widget"],
  "tests": ["loads-without-invoices"]
}`;

const GATEWAY = `let counter = 0;
const waiting = new Map();

window.addEventListener('message', event => {
  if (event.source !== window.parent) return;               // ignore anything but the host page
  if (event.data?.type !== 'acconova:response') return;     // { type, id, ok, data | error }

  waiting.get(event.data.id)?.(event.data);
  waiting.delete(event.data.id);
});

export function call(capability, params = {}) {
  return new Promise((resolve, reject) => {
    const id = 'r' + (++counter);
    const timer = setTimeout(() => { waiting.delete(id); reject(new Error('timeout')); }, 15000);

    waiting.set(id, reply => { clearTimeout(timer); resolve(reply); });
    window.parent.postMessage({ type: 'acconova:request', id, capability, params }, '*');
  });
}

const reply = await call('invoices.aging');
if (!reply.ok) { /* show the "locked" or "error" state */ }`;

const COMPACT = `const params = new URLSearchParams(location.search);
const slot = params.get('slot');                       // set only when shown inside a site page
const compact = slot !== null;                         // render a small summary, no big title, no export
const arabic = (params.get('lang') || navigator.language).startsWith('ar');`;

const BUILD = `// vite.config.ts : one JavaScript file in dist/, everything bundled inside
import { defineConfig } from 'vite';

export default defineConfig({
  build: {
    outDir: 'dist',
    lib: { entry: 'src/main.tsx', formats: ['es'], fileName: () => 'index.js' },
    rollupOptions: { output: { inlineDynamicImports: true } },
    cssCodeSplit: false,
  },
});`;

const AI_PROMPT = `You are writing a tool for the AccoNova tools marketplace. Follow these rules exactly.

OUTPUT: a ZIP with manifest.json at the root and the built bundle at dist/index.js (plus optional static files in dist/).
LANGUAGE: browser JavaScript (ES modules). TypeScript/React are fine if you build to one dist/index.js. No PHP, no server code.
RUNTIME: sandboxed iframe, CSP script-src 'self', connect-src 'none'. No fetch/XHR/WebSocket to any URL, no eval/new Function, no document.cookie, no parent/top access except postMessage to window.parent. Bundle everything; no CDN.
DATA: only through the gateway. Send window.parent.postMessage({type:'acconova:request', id, capability, params}, '*') and wait for {type:'acconova:response', id, ok, data|error}. Ignore messages whose event.source is not window.parent. Add a timeout.
CAPABILITIES (read only): workspace.context, features.list, invoices.list|aging|debtors|export (read_invoices), sales.summary (read_sales), parties.list (read_parties), products.list (read_inventory), products.margins (read_costs: unit_price, cost_price, margin_percent), currencies.rates (read_currency_rates: base, rates [{code, rate, updated_at}]), settings.bank_accounts (read_settings: bank_name, account_name, iban, account_number, is_primary). Declare the minimum permissions in manifest.permissions.
MANIFEST: slug (lowercase, digits, dashes), name {en, ar}, description {en, ar}, version (semver, must increase), entrypoint, app_min_version "3.8.0", systems (from ais erp crm hrm hris scm wms pos cms bi plm mes bpm rpa), permissions, features (at least one), feature_gates {capability: featureKey}, optional help {en|ar: {steps: [text], terms: [{term, text}], faq: [{q, a}]}} (write it for someone who knows nothing: what the tool does, how to read each number, common questions), optional changelog {en, ar} (what is new in this version; pre-fills the publish notes), optional plans (suggested plans: key, name {en,ar}, billing_type free|once|subscription, features [keys], monthly/yearly/once prices, trial_days), optional placements (suggested places: a slot string or {slot, position top|bottom|button}). Plans and placements are only suggestions: they become editable defaults when the tool is first uploaded and the admin has the final say.
LANGUAGE UI: Arabic and English. Read ?lang=ar|en, fall back to navigator.language. The platform sets document dir/lang for you.
EMBEDDING: when location.search has ?slot=..., you are inside a site page: render a compact summary (no big title, no export buttons). The platform resizes the frame to your content and makes the background transparent, so do not set fixed heights or page backgrounds.
DESIGN: use the site colours with light and dark (prefers-color-scheme): bg #fff/#011C32, card #f8fbff/#012640, line #CDE8FE/#033863, text #011C32/#E6F3FE, muted #045495/#9CD1FC, accent #068CF0/#38A3FA. 12px radius, 1px borders, tabular numbers. Always design 4 states: loading, empty, error with retry, locked (403: feature not in the customer's plan).
FINALLY: list which permissions and features you used, and what the empty/locked states say.`;

const COLORS: [Pair, string, string][] = [
    [['الخلفية', 'Background'], '#ffffff', '#011C32'], [['البطاقة', 'Card'], '#f8fbff', '#012640'], [['الحدود', 'Border'], '#CDE8FE', '#033863'],
    [['النص', 'Text'], '#011C32', '#E6F3FE'], [['النص الثانوي', 'Muted text'], '#045495', '#9CD1FC'], [['اللون الأساسي', 'Accent'], '#068CF0', '#38A3FA'],
];

const CAPABILITIES: [string, string, Pair, Pair][] = [
    ['workspace.context', '—', ['—', '—'], ['اسم مساحة العمل والعملة واللغة', 'Workspace name, currency and language']],
    ['features.list', '—', ['—', '—'], ['ميزات الأداة المتاحة لخطة العميل', 'Tool features included in the customer plan']],
    ['invoices.list', 'read_invoices', ['المبيعات', 'Sales'], ['قائمة الفواتير. المعاملات: limit, open, overdue', 'Invoice list. Params: limit, open, overdue']],
    ['invoices.aging', 'read_invoices', ['المبيعات', 'Sales'], ['تقادم الذمم موزعاً على فترات', 'Receivables aging in buckets']],
    ['invoices.debtors', 'read_invoices', ['المبيعات', 'Sales'], ['أكبر المدينين', 'Top debtors']],
    ['invoices.export', 'read_invoices', ['المبيعات', 'Sales'], ['تصدير الفواتير (CSV)', 'Invoice export (CSV)']],
    ['sales.summary', 'read_sales', ['المبيعات', 'Sales'], ['ملخص المبيعات. المعامل days حتى 365', 'Sales summary. Param days up to 365']],
    ['parties.list', 'read_parties', ['الأطراف', 'Parties'], ['العملاء والموردون', 'Customers and suppliers']],
    ['products.list', 'read_inventory', ['المنتجات', 'Products'], ['المنتجات والمخزون', 'Products and stock']],
    ['currencies.rates', 'read_currency_rates', ['الإعدادات', 'Settings'], ['عملة مساحة العمل وأسعار الصرف المحفوظة (كم تساوي الوحدة من العملة الأساسية) وتاريخ تحديثها', 'The workspace currency and the saved exchange rates (how much of the base currency one unit is worth) with their update date']],
    ['settings.bank_accounts', 'read_settings', ['الإعدادات', 'Settings'], ['الحسابات البنكية المسجلة (اسم البنك، اسم الحساب، IBAN، رقم الحساب)', 'The registered bank accounts (bank, account name, IBAN, account number)']],
    ['products.margins', 'read_costs', ['المنتجات', 'Products'], ['سعر البيع مقابل التكلفة وهامش الربح لكل منتج', 'Selling price against cost and margin per product']],
];

const FORBIDDEN: [string, Pair][] = [
    ['eval(...) / new Function(...)', ['تنفيذ كود ديناميكي', 'Dynamic code execution']],
    ['document.cookie', ['سرقة الجلسات', 'Session theft']],
    ["fetch('https://…') / XMLHttpRequest / importScripts (external)", ['الأداة معزولة عن الإنترنت (connect-src none)', 'The tool is isolated from the internet (connect-src none)']],
    ['new WebSocket(...)', ['نفس السبب', 'Same reason']],
    ['top.document / parent.location …', ['محاولة الخروج من الصندوق', 'Trying to escape the sandbox']],
    ['php phtml phar exe dll so sh bat cmd ps1 jar', ['الأدوات واجهات فقط، لا كود تنفيذي', 'Tools are interfaces only, no executable code']],
    [['CDN fonts / images / libraries'][0], ['سياسة الأمان تمنع أي مصدر خارج الحزمة', 'The security policy blocks any source outside the package']],
];

const TROUBLE: [Pair, Pair, Pair][] = [
    [['فحص الحزمة (pkg) فشل', 'Package check (pkg) failed'], ['manifest.json ليس في الجذر، أو entrypoint غير موجود، أو version ليس أكبر من السابق، أو slug غير صالح', 'manifest.json is not at the root, entrypoint is missing, version is not higher than before, or slug is invalid'], ['أصلح manifest وتأكد أن الملف موجود فعلاً داخل ZIP بنفس المسار', 'Fix the manifest and make sure the file really exists in the ZIP at that path']],
    [['فحص المكتبات (dep) فشل', 'Libraries check (dep) failed'], ['استيراد مكتبة غير مسموحة', 'Importing a library that is not allowed'], ['ضمّن المكتبة داخل الحزمة المبنية بدل استيرادها، ولا تعلنها في dependencies', 'Bundle the library into the built file instead of importing it, and do not list it in dependencies']],
    [['فحص العزل (iso) فشل', 'Isolation check (iso) failed'], ['وجود eval أو fetch خارجي أو document.cookie أو WebSocket', 'eval, external fetch, document.cookie or WebSocket in the code'], ['ارجع لقسم الممنوعات واستبدلها بالبوابة', 'See the forbidden list and use the gateway instead']],
    [['فحص التثبيت/التوافق (inst) فشل', 'Install/compatibility check (inst) failed'], ['app_min_version أعلى من نسخة AccoNova الحالية أو systems غير معروفة', 'app_min_version is higher than the current AccoNova version, or unknown systems'], ['استخدم 3.8.0 والأنظمة من القائمة المسموحة', 'Use 3.8.0 and systems from the allowed list']],
    [['الاعتماد الوظيفي مقفل', 'Functional sign-off is locked'], ['لم تُجرَّب الأداة في المعاينة التجريبية', 'The tool was not tried in the test preview'], ['افتح "معاينة" في صفحة الإصدار وجرّب كل خطة ثم اعتمد', 'Open "Preview" on the release, try every plan, then sign off']],
    [['الأداة تعرض "غير متاحة في خطتك"', 'The tool shows "not in your plan"'], ['القدرة مربوطة بميزة ليست في خطة العميل', 'The capability is tied to a feature that is not in the customer plan'], ['عدّل الخطط في صفحة الأداة، وتأكد أن الأداة تعرض حالة "مقفل" مفهومة', 'Edit the plans on the tool page and make sure the tool shows a clear locked state']],
    [['الأداة لا تظهر في صفحة بالموقع', 'The tool does not show on a site page'], ['المكان غير مفعّل من الأدمن، أو العميل لم يثبّتها، أو خطته لا تشملها', 'The place is not enabled by the admin, the customer has not installed it, or their plan does not include it'], ['فعّل المكان في صفحة الأداة، وتأكد من التثبيت والخطة', 'Enable the place on the tool page and check the install and plan']],
    [['الأداة تظهر مقصوصة أو بإطار غريب', 'The tool looks clipped or boxed'], ['ارتفاع ثابت أو خلفية صلبة داخل الأداة', 'A fixed height or a solid page background inside the tool'], ['لا تحدد ارتفاعاً ولا خلفية للصفحة؛ المنصة تضبط الارتفاع وتجعل الخلفية شفافة', 'Set no height and no page background; the platform sizes the frame and makes it transparent']],
];

function CodeBlock({ code, label }: { code: string; label?: string }) {
    const [copied, setCopied] = useState(false);

    return (
        <div className="my-3 overflow-hidden rounded-xl border border-slate-700 bg-slate-950" dir="ltr">
            <div className="flex items-center justify-between border-b border-slate-800 px-3 py-1.5 text-xs text-slate-400">
                <span>{label ?? 'code'}</span>
                <button type="button" className="inline-flex items-center gap-1 hover:text-white" onClick={() => { void navigator.clipboard.writeText(code); setCopied(true); setTimeout(() => setCopied(false), 1500); }}>
                    {copied ? <Check size={13} /> : <Copy size={13} />}{copied ? 'Copied' : 'Copy'}
                </button>
            </div>
            <pre className="max-h-[28rem] overflow-auto p-4 text-start text-[13px] leading-6 text-slate-100"><code>{code}</code></pre>
        </div>
    );
}

function Callout({ tone, title, children }: PropsWithChildren<{ tone: 'tip' | 'warn' | 'danger'; title: string }>) {
    const styles = {
        tip: 'border-blue-200 bg-blue-50 text-blue-900 dark:border-blue-500/40 dark:bg-blue-500/10 dark:text-blue-100',
        warn: 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-100',
        danger: 'border-red-200 bg-red-50 text-red-900 dark:border-red-500/40 dark:bg-red-500/10 dark:text-red-100',
    }[tone];
    const Icon = tone === 'tip' ? Lightbulb : tone === 'warn' ? Info : AlertTriangle;

    return <div className={`my-3 flex gap-3 rounded-xl border p-3.5 text-sm leading-6 ${styles}`}><Icon size={18} className="mt-0.5 shrink-0" /><div><b className="block">{title}</b>{children}</div></div>;
}

function Section({ id, title, children }: PropsWithChildren<{ id: string; title: string }>) {
    return <section id={id} className={`${card} scroll-mt-24 p-6`}><h2 className="mb-3 text-xl font-bold">{title}</h2><div className="space-y-3 text-sm leading-7 text-slate-700 dark:text-slate-300">{children}</div></section>;
}

function Table({ head, rows }: { head: string[]; rows: ReactNode[][] }) {
    return (
        <div className="my-2 overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
            <table className="w-full text-start text-sm">
                <thead className="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800 dark:text-slate-400"><tr>{head.map(cell => <th key={cell} className="px-3 py-2 text-start font-semibold">{cell}</th>)}</tr></thead>
                <tbody>{rows.map((row, index) => <tr key={index} className="border-t border-slate-100 dark:border-slate-800">{row.map((cell, position) => <td key={position} className="px-3 py-2 align-top">{cell}</td>)}</tr>)}</tbody>
            </table>
        </div>
    );
}

const code = (value: string) => <bdi><code dir="ltr" className="rounded bg-slate-100 px-1.5 py-0.5 text-[12.5px] text-slate-800 dark:bg-slate-800 dark:text-slate-100">{value}</code></bdi>;

/** The developer handbook for writing marketplace tools, in Arabic and English with its own language switch. */
export default function MarketplaceGuide({ adminEmail, placements, positions }: Props) {
    const lang = useLocale() === 'ar' ? 'ar' : 'en';
    const ar = lang === 'ar';
    const x = (arabic: string, english: string): string => ar ? arabic : english;
    const pick = (pair: Pair): string => ar ? pair[0] : pair[1];

    const sections: Pair[] = [
        ['نظرة عامة', 'Overview'], ['البدء السريع', 'Quick start'], ['هيكل الحزمة', 'Package structure'], ['اللغات والبناء', 'Languages and build'],
        ['ملف manifest.json', 'The manifest.json file'], ['قراءة البيانات: البوابة', 'Reading data: the gateway'], ['الصلاحيات والقدرات', 'Permissions and capabilities'],
        ['الميزات والخطط', 'Features and plans'], ['أماكن الظهور في الموقع', 'Where tools appear in the site'], ['التصميم', 'Design'], ['الأمان والممنوعات', 'Security and forbidden code'],
        ['دورة الإصدار', 'Release cycle'], ['قائمة التحقق', 'Checklist'], ['حل المشاكل الشائعة', 'Troubleshooting'], ['نص جاهز للذكاء الاصطناعي', 'Prompt for an AI assistant'],
    ];
    const ids = ['overview', 'quickstart', 'structure', 'build', 'manifest', 'gateway', 'capabilities', 'plans', 'placements', 'design', 'security', 'release', 'checklist', 'troubleshooting', 'ai'];
    const title = (index: number): string => `${index + 1}. ${pick(sections[index])}`;

    const checklist: Pair[] = [
        ['شرح الاستخدام مكتوب في help بالعربي والإنجليزي: خطوات، مصطلحات، أسئلة', 'Usage help is written in help in Arabic and English: steps, terms, questions'],
        ['manifest.json في الجذر، وversion أكبر من السابق، وentrypoint صحيح', 'manifest.json at the root, version higher than before, correct entrypoint'],
        ['الصلاحيات المطلوبة أقل ما يمكن', 'Requested permissions are the minimum needed'],
        ['كل قدرة مدفوعة مربوطة بميزة في feature_gates', 'Every paid capability is tied to a feature in feature_gates'],
        ['لا طلبات خارجية ولا eval ولا cookies', 'No external requests, no eval, no cookies'],
        ['عربي وإنجليزي، ويعمل RTL', 'Arabic and English, and RTL works'],
        ['ألوان الموقع ووضع داكن', 'Site colours and dark mode'],
        ['الحالات الأربع: تحميل / فارغ / خطأ / مقفل', 'The four states: loading / empty / error / locked'],
        ['نسخة مصغّرة عند وجود ?slot= بدون ارتفاع ثابت', 'Compact view when ?slot= is present, with no fixed height'],
        ['جُرّبت في المعاينة التجريبية بكل خطة', 'Tried in the test preview with every plan'],
    ];

    return (
        <>
            <Head title={`${x('دليل كتابة الأدوات', 'Tool authoring guide')} | AccoNova Admin`} />
            <AdminShell active="tools" adminEmail={adminEmail}>
                <div key={lang} dir={ar ? 'rtl' : 'ltr'} lang={lang} translate="no">
                    <Link href="/admin/marketplace" className="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-blue-600 hover:underline"><ArrowLeft size={15} className="rtl:rotate-180" />{x('مكتبة الأدوات', 'Tools library')}</Link>
                    <header className="mb-6 flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h1 className="text-3xl font-bold tracking-tight">{x('دليل كتابة أدوات المتجر', 'Tool authoring guide')}</h1>
                            <p className="mt-1.5 max-w-3xl text-sm leading-6 text-slate-500 dark:text-slate-400">{x('المرجع الكامل لأي شخص، أو أي مساعد ذكاء اصطناعي، يكتب أداة لـ AccoNova: ماذا تستطيع الأداة أن تفعل، كيف تُكتب، بأي لغة، وما الكود والملفات اللازمة لتمر الفحوصات من أول مرة.', 'The complete reference for anyone, or any AI assistant, writing a tool for AccoNova: what a tool can do, how to write it, in which language, and the code and files needed to pass the checks the first time.')}</p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <a href="/admin/marketplace/starter.zip" className={primary}><Download size={16} />{x('تنزيل أداة جاهزة للانطلاق', 'Download a starter tool')}</a>
                        </div>
                    </header>

                    <div className="grid items-start gap-6 lg:grid-cols-[15rem_minmax(0,1fr)]">
                        <nav aria-label={x('فهرس الدليل', 'Guide contents')} className={`${card} sticky top-20 hidden p-3 lg:block`}>
                            {sections.map((section, index) => <a key={ids[index]} href={`#${ids[index]}`} className="flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50 hover:text-blue-700 dark:text-slate-300 dark:hover:bg-slate-800"><span className="w-5 text-xs text-slate-400">{index + 1}</span>{pick(section)}</a>)}
                        </nav>

                        <div className="space-y-5">
                            <Section id="overview" title={title(0)}>
                                <p>{x('الأداة حزمة ZIP فيها واجهة جافاسكربت تعمل داخل ', 'A tool is a ZIP package with a JavaScript interface that runs inside a ')}<b>{x('صندوق رمل (sandbox)', 'sandbox')}</b>{x(' في iframe. تظهر في صفحتها بالمتجر، ويمكن للأدمن وضعها داخل صفحات الموقع.', ' in an iframe. It shows on its own store page, and an admin can also place it inside site pages.')}</p>
                                <Table head={[x('تستطيع', 'Can'), x('لا تستطيع', 'Cannot')]} rows={[[
                                    <ul key="a" className="list-disc space-y-1 ps-5"><li>{x('عرض واجهة بالعربي والإنجليزي وبشكل الموقع', 'Show an Arabic and English interface that looks like the site')}</li><li>{x('قراءة بيانات AccoNova عبر البوابة بحسب الصلاحيات المعتمدة', 'Read AccoNova data through the gateway, within the approved permissions')}</li><li>{x('أن تُباع بخطط (مجاني / اشتراك / مرة واحدة) وميزات', 'Be sold with plans (free / subscription / one-time) and features')}</li><li>{x('الظهور في صفحات الموقع حيث يضعها الأدمن', 'Appear in site pages where the admin puts it')}</li></ul>,
                                    <ul key="b" className="list-disc space-y-1 ps-5"><li>{x('تنفيذ PHP أو أي كود على الخادم', 'Run PHP or any server code')}</li><li>{x('الاتصال بالإنترنت أو بأي عنوان خارجي', 'Reach the internet or any external address')}</li><li>{x('قراءة كوكيز أو تخزين الموقع أو صفحته المضيفة', 'Read cookies, site storage or the host page')}</li><li>{x('الكتابة في البيانات (القدرات الحالية للقراءة فقط)', 'Write data (current capabilities are read-only)')}</li></ul>,
                                ]]} />
                                <Callout tone="tip" title={x('كل شيء يمر عبر الأدمن', 'Everything goes through the admin')}>{x('لا تظهر أداة لأي عميل قبل أن تمر بفحوصات آلية ثم اعتماد يدوي للصلاحيات والوظائف ثم نشر. والأدمن يحدد من يقدر يحمّلها ومن يراها مقفلة.', 'No tool reaches a customer before automated checks, manual sign-off of permissions and functions, and publishing. The admin decides who can install it and who sees it locked.')}</Callout>
                            </Section>

                            <Section id="quickstart" title={title(1)}>
                                <ol className="list-decimal space-y-1.5 ps-5">
                                    <li>{x('نزّل ', 'Download the ')}<a href="/admin/marketplace/starter.zip" className="font-semibold text-blue-600 hover:underline">{x('الأداة الجاهزة', 'starter tool')}</a>{x(' وافتحها. فيها manifest وواجهة تقرأ الفواتير المفتوحة وتعرض الحالات الأربع.', ' and open it. It has a manifest and an interface that reads open invoices and shows the four states.')}</li>
                                    <li>{x('غيّر ', 'Change ')}{code('slug')}{x(' و', ', ')}{code('name')}{x(' و', ' and ')}{code('description')}{x(' في manifest.json.', ' in manifest.json.')}</li>
                                    <li>{x('عدّل ', 'Edit ')}{code('dist/index.js')}{x(' (أو ابنِ مشروعك إلى نفس المسار).', ' (or build your project to the same path).')}</li>
                                    <li>{x('اضغط الملفات: ', 'Zip the files: ')}{code('manifest.json')}{x(' و', ' and ')}{code('dist/')}{x(' في جذر ZIP.', ' at the root of the ZIP.')}</li>
                                    <li>{x('ارفعها من ', 'Upload it from the ')}<Link href="/admin/marketplace" className="font-semibold text-blue-600 hover:underline">{x('مكتبة الأدوات', 'tools library')}</Link>{x(' ← أداة جديدة، ثم اتبع دورة الإصدار.', ' → New tool, then follow the release cycle.')}</li>
                                </ol>
                            </Section>

                            <Section id="structure" title={title(2)}>
                                <CodeBlock label="ZIP" code={`manifest.json        <- required, at the ZIP root\ndist/index.js        <- entry point (entrypoint in the manifest)\ndist/...             <- other static files: css, json, svg, images`} />
                                <ul className="list-disc space-y-1 ps-5">
                                    <li>{code('dist/index.js')}{x(' يُحمَّل داخل صفحة فيها ', ' is loaded in a page that has ')}{code('<div id="root"></div>')}{x(' وسكربت المنصة.', ' and the platform script.')}</li>
                                    <li>{x('الحدود: 50 MB للـ ZIP، 200 MB بعد الفك، 2000 ملف.', 'Limits: 50 MB for the ZIP, 200 MB unpacked, 2000 files.')}</li>
                                    <li>{x('مسارات الملفات بدون ', 'File paths without ')}{code('..')}{x(' ولا ', ', ')}{code('\\')}{x(' ولا مسار مطلق.', ' or absolute paths.')}</li>
                                </ul>
                            </Section>

                            <Section id="build" title={title(3)}>
                                <ul className="list-disc space-y-1 ps-5">
                                    <li>{x('الناتج النهائي ', 'The final output is ')}<b>{x('JavaScript جاهز', 'ready JavaScript')}</b>{x('. يمكنك الكتابة بـ JavaScript العادي، أو TypeScript / React ثم البناء بـ Vite أو esbuild إلى ملف واحد.', '. Write plain JavaScript, or TypeScript / React and build to one file with Vite or esbuild.')}</li>
                                    <li>{x('المكتبات المسموحة: ', 'Allowed libraries: ')}{code('react')}, {code('react-dom')}, {code('@acconova/sdk')}{x('. أي مكتبة أخرى تُضمَّن داخل الحزمة المبنية ولا تُعلن في ', '. Any other library is bundled into the built file and not listed in ')}{code('dependencies')}.</li>
                                    <li>{x('واجهة ', 'Interface in ')}<b>{x('عربية وإنجليزية دائماً', 'Arabic and English, always')}</b>{x('. اقرأ ', '. Read ')}{code('?lang=ar|en')}{x(' من العنوان، وعند غيابه استخدم ', ' from the URL, and fall back to ')}{code('navigator.language')}{x('. المنصة تضبط ', '. The platform sets ')}{code('dir')}{x(' و', ' and ')}{code('lang')}{x(' للصفحة تلقائياً، لكن راجع تصميمك بالاتجاهين.', ' on the page automatically, but check your design in both directions.')}</li>
                                </ul>
                                <CodeBlock label="vite.config.ts" code={BUILD} />
                            </Section>

                            <Section id="manifest" title={title(4)}>
                                <CodeBlock label="manifest.json" code={MANIFEST} />
                                <Table head={[x('الحقل', 'Field'), x('القاعدة', 'Rule')]} rows={[
                                    [code('slug'), x('3–63 حرفاً: حروف صغيرة وأرقام وشرطات. ثابت بين الإصدارات', '3–63 characters: lowercase letters, digits and dashes. Stable across versions')],
                                    [code('version'), x('صيغة 1.2.3 ولازم يكبر عن آخر إصدار مرفوع للأداة نفسها', 'Format 1.2.3 and must be higher than the last uploaded version of the same tool')],
                                    [code('name / description'), x('en إلزامي، ar موصى به', 'en is required, ar is recommended')],
                                    [code('entrypoint'), x('مسار ملف موجود فعلاً داخل الحزمة', 'Path of a file that really exists in the package')],
                                    [code('app_min_version'), x('أقل نسخة AccoNova تشغّل الأداة (حالياً 3.8.0)', 'Lowest AccoNova version that runs the tool (currently 3.8.0)')],
                                    [code('systems'), x('من: ais erp crm hrm hris scm wms pos cms bi plm mes bpm rpa', 'From: ais erp crm hrm hris scm wms pos cms bi plm mes bpm rpa')],
                                    [code('permissions'), x('من جدول القدرات فقط. اطلب الأقل الذي تحتاجه', 'From the capabilities table only. Ask for the minimum you need')],
                                    [code('features'), x('ميزة واحدة على الأقل. هي ما يُباع داخل الخطط', 'At least one feature. Features are what is sold inside plans')],
                                    [code('feature_gates'), x('يربط قدرة بميزة. الخادم يرفض القدرة إذا لم تكن الميزة في خطة العميل', 'Ties a capability to a feature. The server refuses the capability if the feature is not in the customer plan')],
                                    [code('help'), x('موصى به بشدة: شرح الاستخدام بالعربي والإنجليزي (خطوات steps، مصطلحات terms، أسئلة faq). يظهر للعميل في تبويب "طريقة الاستخدام" بصفحة الأداة وفي زر "كيف تعمل هذه الأداة؟" فوق الأداة. اكتب كأن القارئ لا يعرف شيئاً', 'Strongly recommended: usage help in Arabic and English (steps, terms, faq). Customers see it in the "How to use" tab of the tool page and behind the "How does this tool work?" button above the tool. Write as if the reader knows nothing')],
                                    [code('changelog'), x('اختياري لكنه موصى به: ما الجديد بهذا الإصدار (عربي وإنجليزي). يتعبأ تلقائياً في مربع ملاحظات النشر ويظهر للعملاء في "سجل التغييرات"', 'Optional but recommended: what is new in this version (Arabic and English). It pre-fills the publish notes box and shows to customers in the "Changelog" tab')],
                                    [code('plans'), x('اختياري: الخطط التي تقترحها (مجاني، اشتراك، مرة واحدة) وأي ميزات فيها وأسعارها. تُنشأ كقيم أولية قابلة للتعديل (القسم 8)', 'Optional: the plans you suggest (free, subscription, one-time), their features and prices. Created as editable defaults (section 8)')],
                                    [code('placements'), x('اختياري: أماكن وموضع مقترح (نص slot أو {slot, position}). تُطبَّق كقيمة أولية فقط والأدمن يغيّرها (القسم 9)', 'Optional: suggested places and position (a slot string or {slot, position}). Applied as an initial value only; the admin changes them (section 9)')],
                                ]} />
                            </Section>

                            <Section id="gateway" title={title(5)}>
                                <p>{x('الأداة لا تستدعي الخادم مباشرة. ترسل رسالة للصفحة المضيفة وتنتظر الرد. الصفحة المضيفة تتحقق من الصلاحيات والخطة وتجيب.', 'The tool never calls the server directly. It sends a message to the host page and waits for the reply. The host page checks permissions and plan, then answers.')}</p>
                                <CodeBlock label="gateway.js" code={GATEWAY} />
                                <Table head={[x('حالة الرد', 'Reply'), x('المعنى', 'Meaning'), x('ماذا تعرض', 'What to show')]} rows={[
                                    [code('ok: true'), x('نجح الطلب وفي data النتيجة', 'The request worked and data has the result'), x('البيانات، أو حالة "فارغ" إذا لا توجد صفوف', 'The data, or an "empty" state when there are no rows')],
                                    [code('ok: false (403)'), x('القدرة غير متاحة في خطة العميل أو لا صلاحية للمستخدم', 'The capability is not in the customer plan or the user lacks permission'), x('حالة "غير متاحة في خطتك" واضحة، بلا انهيار', 'A clear "not in your plan" state, no crash')],
                                    [code('ok: false'), x('خطأ آخر أو انتهت المهلة', 'Another error or a timeout'), x('حالة خطأ مع زر إعادة المحاولة', 'An error state with a retry button')],
                                ]} />
                            </Section>

                            <Section id="capabilities" title={title(6)}>
                                <Table head={[x('القدرة', 'Capability'), x('الصلاحية في manifest', 'Permission in manifest'), x('صلاحية المستخدم', 'User permission'), x('الوصف', 'Description')]} rows={CAPABILITIES.map(row => [code(row[0]), row[1] === '—' ? '—' : code(row[1]), pick(row[2]), pick(row[3])])} />
                                <ol className="list-decimal space-y-1 ps-5">
                                    <li>{x('القدرة تعمل فقط إذا الأداة ', 'A capability works only if the tool ')}<b>{x('أعلنت', 'declared')}</b>{x(' صلاحيتها في manifest و', ' its permission in the manifest and ')}<b>{x('الأدمن اعتمدها', 'the admin approved it')}</b>.</li>
                                    <li>{x('المستخدم الذي يفتح الأداة لازم يملك صلاحية الموقع المقابلة.', 'The user opening the tool must hold the matching site permission.')}</li>
                                    <li>{x('القدرة المربوطة بميزة ترجع 403 إذا لم تكن الميزة في خطة العميل.', 'A capability tied to a feature returns 403 when the feature is not in the customer plan.')}</li>
                                    <li>{x('عدد الصفوف في أي قائمة محدود من الخادم.', 'The number of rows in any list is capped by the server.')}</li>
                                    <li>{code('manage_reminders')}{x(' و', ' and ')}{code('write_invoices')}{x(' معرّفتان كصلاحيات لكن لا توجد لهما قدرات بعد.', ' exist as permissions but have no capabilities yet.')}</li>
                                </ol>
                                <Callout tone="warn" title={x('اطلب الأقل', 'Ask for the minimum')}>{x('كل صلاحية إضافية يراها العميل في تبويب "الصلاحيات" عند صفحة الأداة، وتُطلب موافقة الأدمن عليها. صلاحيات أقل تعني ثقة أعلى وموافقة أسرع.', 'Every extra permission is shown to the customer in the "Permissions" tab of the tool page and needs admin approval. Fewer permissions mean more trust and faster approval.')}</Callout>
                            </Section>

                            <Section id="plans" title={title(7)}>
                                <p>{x('الميزات (', 'Features (')}{code('features')}{x(') هي ما يُباع. الأدمن يبني خطط (مجاني، اشتراك شهري/سنوي، مرة واحدة) ويقرر أي ميزة في أي خطة. أنت تربط القدرات بالميزات في ', ') are what is sold. The admin builds plans (free, monthly/yearly subscription, one-time) and decides which feature is in which plan. You tie capabilities to features in ')}{code('feature_gates')}.</p>
                                <CodeBlock label="example" code={`"features": [\n  { "key": "aging",  "name": { "en": "Aging buckets", "ar": "فترات التقادم" } },\n  { "key": "export", "name": { "en": "CSV export",    "ar": "تصدير CSV" } }\n],\n"feature_gates": { "invoices.aging": "aging", "invoices.export": "export" }`} />
                                <p>{x('الخطة المجانية فيها ', 'The free plan has only ')}{code('aging')}{x(' فقط: يظهر التقادم، وزر التصدير يعرض "غير متاح في خطتك" وبه دعوة للترقية.', ': aging shows, and the export button shows "not in your plan" with an upgrade invitation.')}</p>
                                <CodeBlock label="plans" code={`"plans": [\n  { "key": "free", "name": { "en": "Free", "ar": "مجاني" }, "billing_type": "free", "features": ["aging"] },\n  { "key": "pro",  "name": { "en": "Pro",  "ar": "احترافي" }, "billing_type": "subscription", "monthly": 9, "yearly": 90, "features": ["aging", "export"] }\n]`} />
                                <Callout tone="tip" title={x('الخطط: اقتراحك وقرار الأدمن', 'Plans: your suggestion, the admin decides')}>{x('أنت تقترح الخطط داخل manifest فتُنشأ تلقائياً عند أول رفع (وإضافةً لأي خطة جديدة بإصدار لاحق، دون لمس ما عدّله الأدمن). إن لم تعرّف خططاً تُنشأ خطة مجانية فيها كل الميزات. بعدها الأدمن يعدّل الأسماء والأسعار والميزات من تبويب الخطط. الأسعار تُدخَل بوحدة العملة (مثلاً 9 = تسعة).', 'You suggest plans inside the manifest and they are created automatically on first upload (and any new plan key in a later release is added, without touching what the admin edited). If you declare none, a free plan with every feature is created. The admin then edits names, prices and features in the Plans tab. Prices are in currency units (for example 9 = nine).')}</Callout>
                                <p>{x('إضافة لذلك الأدمن يحدد ', 'The admin also decides ')}<b>{x('من يقدر يحمّل الأداة', 'who can install the tool')}</b>{x(': الجميع، أو مساحات عمل محددة، أو حسب خطة اشتراك AccoNova. غير المشمولين يرونها مقفلة مع رسالة ترقية واضحة، وإذا قُيّدت بعد التثبيت تتوقف فوراً.', ': everyone, selected workspaces, or by AccoNova subscription plan. Others see it locked with a clear upgrade message, and if access is restricted after installing, it stops at once.')}</p>
                            </Section>

                            <Section id="placements" title={title(8)}>
                                <p>{x('الأداة تظهر دائماً في صفحتها بالمتجر. ', 'A tool always shows on its own store page. ')}{x('إن اقترحت أماكن في manifest تُطبَّق كقيمة أولية فقط (إذا لم يحدد الأدمن أي مكان بعد). ', 'Places you suggest in the manifest are applied only as an initial value (while the admin has chosen none). ')}<b>{x('الأدمن هو من يقرر', 'The admin decides')}</b>{x(' أي صفحة تظهر فيها وبأي موضع، من صفحة الأداة، بدون أن تغيّر أنت شيئاً في كودها. أي صفحة تحت ', ' which page shows it and where on the page, from the tool page, without you changing anything in its code. Any page under ')}<bdi><code dir="ltr">/app</code></bdi>{x(' تدعم الأدوات تلقائياً.', ' supports tools automatically.')}</p>
                                <Table head={[x('الموضع', 'Position'), x('الشكل', 'Look')]} rows={positions.map(position => [code(position), position === 'top' ? x('مربع في أعلى الصفحة قبل المحتوى', 'A box at the top of the page, before the content') : position === 'inline' ? x('داخل نموذج، بجانب الحقل الذي تعبّئه (أماكن form.*)', 'Inside a form, next to the field it fills (form.* places)') : position === 'bottom' ? x('مربع في أسفل الصفحة بعد المحتوى', 'A box at the bottom of the page, after the content') : x('زر في أعلى الصفحة؛ الضغط عليه يفتح الأداة في نافذة', 'A button at the top of the page; clicking it opens the tool in a window')])} />
                                <Table head={[x('المكان (slot)', 'Place (slot)'), x('الصفحة', 'Page'), x('يظهر', 'Shows')]} rows={Object.entries(placements).map(([slot, info]) => [code(slot), x(info[1], info[0]), x(info[5], info[4])])} />
                                <Callout tone="tip" title={x('أدوات داخل النماذج: تعبئة حقل', 'Tools inside forms: filling a field')}>{x('الأماكن التي تبدأ بـ form. تضع الأداة داخل النموذج نفسه. مثال: form.document.notes تحت خانة الملاحظات في الفواتير والعروض. لتعبئة الحقل أرسل رسالة نص فقط، والنموذج هو من يطبّقها (لا يمكن للأداة تعديل النموذج بأي طريقة أخرى):', 'Places starting with form. put the tool inside the form itself. Example: form.document.notes sits under the notes field of invoices and quotes. To fill the field, send a text-only message; the form applies it (a tool cannot change the form in any other way):')}{' '}{x('ولقراءة ما يكتبه المستخدم (إجمالي المستند والعملة) اطلب form.context بنفس طريقة request، وتصلك أيضاً رسالة acconova:context عند كل تغيير.', 'To read what the user is typing (the document total and currency) request form.context the same way as any request; an acconova:context message also arrives on every change.')}<CodeBlock label="insert.js" code={`parent.postMessage({ type: 'acconova:insert', text: 'Bank: ...\nIBAN: ...', mode: 'append' }, '*'); // or mode: 'replace'`} /></Callout>
                                <p>{x('عندما تظهر الأداة داخل صفحة، يُحمَّل نفس الكود مع بارامترات في العنوان. اقرأها لتعرض نسخة مصغّرة:', 'When the tool shows inside a page, the same code loads with parameters in the URL. Read them to render a compact view:')}</p>
                                <CodeBlock label="embed.js" code={COMPACT} />
                                <ul className="list-disc space-y-1 ps-5">
                                    <li><b>{x('النسخة المصغّرة:', 'Compact view:')}</b> {x('ملخص أو 3 صفوف، بدون عنوان كبير ولا أزرار تصدير. النسخة الكاملة تبقى في صفحة الأداة.', 'a summary or 3 rows, no big title, no export buttons. The full view stays on the tool page.')}</li>
                                    <li><b>{x('تلقائي من المنصة:', 'Automatic from the platform:')}</b> {x('اللغة والاتجاه، وارتفاع الإطار (يكبر مع محتواك، فلا تضع ارتفاعاً ثابتاً ولا شريط تمرير)، وخلفية شفافة لتندمج بالصفحة.', 'language and direction, the frame height (it grows with your content, so set no fixed height and no scrollbar), and a transparent background so it blends into the page.')}</li>
                                    <li><b>{x('الإزالة:', 'Removal:')}</b> {x('إلغاء تفعيل المكان، أو تعطيل الأداة أو إلغاء تثبيتها أو انتهاء اشتراكها، يزيلها من الموقع عند التحميل التالي ولا تبقى لها واجهة.', 'unticking the place, disabling the tool, uninstalling it, or its subscription ending removes it from the site on the next load and leaves no interface behind.')}</li>
                                    <li><b>{x('من يراها:', 'Who sees it:')}</b> {x('العميل الذي ثبّتها وخطته تشملها فقط.', 'only customers who installed it and whose plan includes it.')}</li>
                                </ul>
                                <Callout tone="tip" title={x('أدوات بلا واجهة داخل الموقع', 'Tools with no interface in the site')}>{x('إذا لم يفعّل الأدمن أي مكان، تبقى الأداة في صفحتها الخاصة فقط. التشغيل في الخلفية بدون واجهة (مهام مجدولة أو أحداث) يتطلب بيئة تشغيل على الخادم، وهي غير متاحة حالياً لأن الأدوات واجهات فقط.', 'If the admin enables no place, the tool stays on its own page only. Running in the background with no interface (scheduled jobs or events) needs a server-side runtime, which is not available because tools are interfaces only.')}</Callout>
                            </Section>

                            <Section id="design" title={title(9)}>
                                <Table head={[x('العنصر', 'Element'), x('فاتح', 'Light'), x('داكن', 'Dark')]} rows={COLORS.map(([name, light, dark]) => [pick(name), <span key="l" className="inline-flex items-center gap-2"><i className="inline-block size-4 rounded border border-slate-300" style={{ background: light }} />{code(light)}</span>, <span key="d" className="inline-flex items-center gap-2"><i className="inline-block size-4 rounded border border-slate-300" style={{ background: dark }} />{code(dark)}</span>])} />
                                <ul className="list-disc space-y-1 ps-5">
                                    <li>{x('استخدم ألوان الموقع فقط، وادعم الوضعين بـ ', 'Use the site colours only, and support both modes with ')}{code('@media (prefers-color-scheme: dark)')}.</li>
                                    <li>{x('حواف 12px، حدود 1px، خط النظام أو IBM Plex Sans Arabic / Inter، وأرقام ', '12px radius, 1px borders, system font or IBM Plex Sans Arabic / Inter, and numbers with ')}{code('font-variant-numeric: tabular-nums')}.</li>
                                    <li><b>{x('صمّم دائماً الحالات الأربع:', 'Always design the four states:')}</b> {x('تحميل، فارغ، خطأ (مع إعادة المحاولة)، مقفل (خطة العميل لا تشملها).', 'loading, empty, error (with retry), locked (not in the customer plan).')}</li>
                                    <li>{x('شكل احترافي: بطاقات مؤشرات، جداول مرتبة، ألوان حالة (أخضر/أصفر/أحمر) باعتدال.', 'Professional look: KPI cards, tidy tables, status colours (green/yellow/red) used sparingly.')}</li>
                                    <li>{x('يعمل على عرض 360px دون تمرير أفقي.', 'Works at 360px width with no horizontal scroll.')}</li>
                                </ul>
                            </Section>

                            <Section id="security" title={title(10)}>
                                <p>{x('الفحص الآلي يرفض الحزمة إذا احتوت أياً من التالي:', 'The automated check rejects the package if it contains any of the following:')}</p>
                                <Table head={[x('الممنوع', 'Forbidden'), x('السبب', 'Why')]} rows={FORBIDDEN.map(([what, why]) => [code(what), pick(why)])} />
                                <p>{x('تُخدَّم الصفحة بـ ', 'The page is served with ')}{code('sandbox allow-scripts')}, {code("script-src 'self'")}{x(' و', ' and ')}{code("connect-src 'none'")}{x('. ضمّن كل شيء داخل الحزمة.', '. Bundle everything inside the package.')}</p>
                            </Section>

                            <Section id="release" title={title(11)}>
                                <ol className="list-decimal space-y-1.5 ps-5">
                                    <li><b>{x('الرفع:', 'Upload:')}</b> {x('ZIP جديد، أو تعديل الملفات من المحرر فيُنشأ إصدار جديد.', 'a new ZIP, or edit files in the editor, which creates a new version.')}</li>
                                    <li><b>{x('فحوصات آلية:', 'Automated checks:')}</b> {x('الحزمة (pkg)، المكتبات (dep)، العزل (iso)، الفيروسات (av)، التثبيت والتوافق (inst).', 'package (pkg), libraries (dep), isolation (iso), antivirus (av), install and compatibility (inst).')}</li>
                                    <li><b>{x('معاينة تجريبية:', 'Test preview:')}</b> {x('ببيانات وهمية وبكل خطة، وهي إلزامية قبل الاعتماد الوظيفي.', 'with demo data and every plan, required before functional sign-off.')}</li>
                                    <li><b>{x('اعتماد يدوي:', 'Manual sign-off:')}</b> {x('الصلاحيات (perm) ثم الوظائف (func).', 'permissions (perm), then functions (func).')}</li>
                                    <li><b>{x('النشر:', 'Publish:')}</b> {x('مع ملاحظات إصدار (10 أحرف على الأقل). يمكن الرجوع للإصدار السابق.', 'with release notes (at least 10 characters). You can roll back to the previous version.')}</li>
                                </ol>
                                <p>{x('العملاء المثبّتون يرون "تحديث متاح" ويحدّثون بأنفسهم. كل إصدار منشور يظهر في تبويب "سجل التغييرات" عند العميل بملاحظاته.', 'Installed customers see "Update available" and update themselves. Every published version shows in the customer "Changelog" tab with its notes.')}</p>
                            </Section>

                            <Section id="checklist" title={title(12)}>
                                <ul className="space-y-1.5">{checklist.map(item => <li key={item[1]} className="flex items-start gap-2"><Check size={16} className="mt-1 shrink-0 text-emerald-600" />{pick(item)}</li>)}</ul>
                            </Section>

                            <Section id="troubleshooting" title={title(13)}>
                                <Table head={[x('المشكلة', 'Problem'), x('السبب المحتمل', 'Likely cause'), x('الحل', 'Fix')]} rows={TROUBLE.map(row => row.map(pick))} />
                            </Section>

                            <Section id="ai" title={title(14)}>
                                <p>{x('انسخ هذا النص كما هو لأي مساعد ذكاء اصطناعي واطلب منه كتابة أداتك. فيه كل القواعد أعلاه بشكل مختصر.', 'Copy this text as it is to any AI assistant and ask it to write your tool. It holds all the rules above in short form.')}</p>
                                <CodeBlock label="prompt" code={AI_PROMPT} />
                                <div className="flex flex-wrap gap-2 pt-1"><a href="/admin/marketplace/starter.zip" className={secondary}><Download size={16} />{x('تنزيل الأداة الجاهزة', 'Download the starter tool')}</a><Link href="/admin/marketplace" className={secondary}>{x('العودة للمكتبة', 'Back to the library')}</Link></div>
                            </Section>
                        </div>
                    </div>
                </div>
            </AdminShell>
        </>
    );
}
