import { apiRequest } from '@/lib/http';
import { downloadCsv } from '@/pages/Finance/shared';
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { formatAmount } from './periods';

type Ledger = {
    opening: number; closing: number; equity_change: number; by_assets: number; net: number;
    inventory_opening: number | null; inventory_closing: number | null;
    difference: number; balanced: boolean; cash_change: number; revenue: number;
    cost: number; expenses: number; other_income: number; unknown: string[];
    effects: { code: string; name: string; amount: number }[];
};

type Shares = { profit: number; paid: number; draws: number };
type Count = { coverage_known: boolean; id: number; missing: number; materials: number | null; goods: number | null };
type Saved = { id:number; saved:string; net:number; sales:number; expenses:number; inputs:number[] };
type Inputs = { review:Saved|null; can_save:boolean; opening: Count | null; closing: Count | null; materials: number | null; goods: number | null; other: number };
export type ProfitReviewData = {
    factory: Inputs;
    reconciliation?: Ledger | null;
    partners?: { period: Shares & { capital: number }; balances: (Shares & { name: string; remaining: number })[] };
    from: string; to: string; currency: string;
    totals: { revenue: number; sales_discounts: number; expenses_total: number; wages: number; net_profit: number | null };
};

type Pair = [string, number | null];
const box = 'rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4';
function Values({ rows }: { rows: Pair[] }) {
    return <dl className="mt-3 space-y-2">
        {rows.map(([label, value]) => <div key={label} className="flex justify-between gap-3 last:border-t last:border-[var(--ac-line)] last:pt-2 last:font-bold">
            <dt>{label}</dt><dd dir="ltr" className="tabular-nums">{value === null ? '—' : formatAmount(value)}</dd>
        </div>)}
    </dl>;
}

export function ProfitReview({ data, ar }: { data: ProfitReviewData; ar: boolean }) {
    const { reconciliation: ledger, partners, totals, currency } = data;
    const t = (a: string, b: string) => ar ? a : b;
    const query = '?from=' + data.from + '&to=' + data.to;
    const sales = totals.revenue - totals.sales_discounts;
    const valid = ledger?.balanced && ledger.difference === 0;
    const links = [
        ['production', t('تكاليف الإنتاج', 'Production')], ['stocktake', t('الجرد', 'Stocktake')],
        ['profitability', t('ربحية المنتجات والعملاء', 'Products and customers')],
        ['cash-box', t('الصندوق', 'Cash box')], ['actual-cash-flow', t('التدفقات النقدية', 'Cash flow')],
        ...(ledger ? [['ledger-income-statement', t('تفاصيل الأستاذ', 'Ledger income')], ['balance-sheet', t('الميزانية', 'Balance sheet')], ['trial-balance', t('ميزان المراجعة', 'Trial balance')]] : []),
    ];
    return <section className="mt-4 space-y-3 text-sm">
        <nav className="flex flex-wrap gap-2">{links.map(([path, title]) =>
            <Link key={path} href={'/app/reports/' + path + query} className="rounded-xl bg-[var(--ac-accent-soft)] px-3 py-2 font-semibold text-[var(--ac-accent)] hover:underline">{title}</Link>)}</nav>
        <details className={box}>
            <summary className="cursor-pointer font-bold">{t('احسب الربح من الجرد والمشتريات', 'Calculate profit from inventory and purchases')} · {currency}</summary>
            <FactoryClose from={data.from} to={data.to} currency={currency} key={JSON.stringify(data.factory)} inputs={data.factory} sales={sales} expenses={totals.expenses_total + totals.wages} ar={ar} />
        </details>
        {ledger === null && <p className={box}>{t('لا توجد أرصدة في الأستاذ حتى نهاية الفترة. تعذّرت المطابقة.', 'No ledger balances through period end. Reconciliation unavailable.')}</p>}
        {ledger && <details className={box}>
            <summary className="cursor-pointer font-bold">{t('تدقيق دفتر الأستاذ وتغيّر النقدية', 'Ledger and cash review')} · {currency} · {valid ? t('القيود متوازنة', 'Balanced entries') : t('تحتاج مراجعة', 'Review required')}</summary>
            <p className="mt-2 text-[var(--ac-text-muted)]">{t('المقارنة بين طريقتين داخل الأستاذ فقط. توازن القيود لا يثبت اكتمال الفواتير أو الرواتب أو الجرد. لا تجمع هذه النتيجة مع نتيجة التشغيل.', 'Both methods use the same ledger. Balance does not prove completeness. Keep this result separate from the operating report.')}</p>
            <div className="mt-4 grid gap-5 lg:grid-cols-2">
                <div><h3 className="font-bold">{t('من صافي الأصول', 'Net assets method')}</h3>
                    <Values rows={[
                        [t('صافي الأصول أول الفترة', 'Opening net assets'), ledger.opening],
                        [t('صافي الأصول آخر الفترة', 'Closing net assets'), ledger.closing],
                        [t('تغيّر حقوق الملكية خارج الربح', 'Direct equity change'), ledger.equity_change],
                        [t('الربح بعد استبعاد التغيّر المباشر', 'Profit excluding direct equity changes'), ledger.by_assets],
                        [t('ربح قائمة دخل الأستاذ', 'Ledger income statement'), ledger.net],
                        [t('فرق المطابقة', 'Difference'), ledger.difference],
                    ]} />
                </div>
                <div><h3 className="font-bold">{t('كيف تحوّل الربح إلى نقدية؟', 'From profit to cash')}</h3>
                    <Values rows={[
                        [t('ربح الأستاذ', 'Ledger profit'), ledger.net],
                        ...ledger.effects.map((e): Pair => [e.code + ' · ' + e.name, e.amount]),
                        [t('التغيّر في حساب النقدية 1000', 'Change in cash account 1000'), ledger.cash_change],
                    ]} />
                </div>
            </div>
            <p className="mt-3">{t('مخزون الأستاذ أول وآخر الفترة', 'Opening and closing book inventory')} · <bdi>{ledger.inventory_opening === null ? '—' : formatAmount(ledger.inventory_opening)}</bdi> / <bdi>{ledger.inventory_closing === null ? '—' : formatAmount(ledger.inventory_closing)}</bdi></p>
            {ledger.unknown.length > 0 && <p>{t('حسابات غير مصنفة', 'Unclassified accounts')} {ledger.unknown.join(', ')}</p>}
            {ledger.revenue > 0 && ledger.cost === 0 && <p>{t('توجد إيرادات دون تكلفة مبيعات في الأستاذ. راجع ترحيل التكاليف.', 'Ledger revenue has no corresponding cost. Check cost postings.')}</p>}
        </details>}
        {partners && partners.balances.length > 0 && <details className={box}>
            <summary className="cursor-pointer font-bold">{t('أرباح الشركاء وسحوباتهم', 'Partner allocations and drawings')} · {currency}</summary>
            <Values rows={[
                [t('صافي رأس المال المضاف بالفترة', 'Net capital contributed'), partners.period.capital],
                [t('أرباح موزعة بالفترة', 'Allocated in period'), partners.period.profit],
                [t('مدفوع من الأرباح', 'Profit paid'), partners.period.paid],
                [t('صافي السحوبات', 'Net drawings'), partners.period.draws],
                [t('مدفوعات وسحوبات لا تخصم من الربح', 'Paid and drawn outside profit'), partners.period.paid + partners.period.draws],
            ]} />
            <h3 className="mt-4 font-bold">{t('الأرصدة التراكمية حتى', 'Cumulative balances through')} {data.to}</h3>
            <div className="overflow-x-auto"><table className="my-2 w-full whitespace-nowrap text-start"><thead><tr>
                {[t('الشريك','Partner'), t('الموزع','Allocated'), t('المدفوع','Paid'), t('السحوبات','Drawn'), t('المتبقي','Remaining')].map(title => <th key={title} className="p-2 text-start">{title}</th>)}
            </tr></thead><tbody>{partners.balances.map((p,i) => <tr key={i}><td className="p-2">{p.name}</td>{[p.profit,p.paid,p.draws,p.remaining].map((v,j) => <td key={j} className="p-2"><bdi>{formatAmount(v)}</bdi></td>)}</tr>)}</tbody></table></div>
            <Link className="text-[var(--ac-accent)]" href="/app/finance/partners">{t('كشف الشركاء', 'Partner statement')}</Link>
        </details>}
    </section>;
}

function FactoryClose({ sales, expenses, ar, inputs, from, to, currency }: { from:string; to:string; currency:string; sales: number; expenses: number; ar: boolean; inputs: Inputs }) {
    const t = (a: string, b: string) => ar ? a : b;
    const fields = [
        t('مواد خام أول الفترة', 'Opening materials'), t('صافي مشتريات المواد', 'Net materials purchased'),
        t('مواد خام آخر الفترة', 'Closing materials'), t('تحت التصنيع أول الفترة', 'Opening work in progress'),
        t('تحت التصنيع آخر الفترة', 'Closing work in progress'), t('بضاعة جاهزة أول الفترة', 'Opening finished goods'),
        t('بضاعة جاهزة آخر الفترة', 'Closing finished goods'), t('صافي مشتريات البضاعة الجاهزة', 'Net goods purchased for resale'),
        t('حصة المصنع من الأجور والمصاريف المسجلة', 'Production share of recorded wages and expenses'),
        t('تكاليف تصنيع إضافية غير مسجلة', 'Additional unrecorded factory costs'),
        t('إيرادات أخرى غير داخلة في المبيعات', 'Other income outside sales'),
        t('مصاريف إضافية وفوائد وخسائر غير محسوبة', 'Additional uncounted expenses, interest and losses'),
        t('ضريبة الدخل المستحقة', 'Income tax expense'),
        t('مرتجعات مبيعات لم تُخصم سابقًا فقط', 'Only sales returns not already deducted'),
    ];
    const defaults = [inputs.opening?.materials, inputs.materials, inputs.closing?.materials, null, null,
        inputs.opening?.goods, inputs.closing?.goods, inputs.goods];
    const initial = fields.map((_, i) => String(defaults[i] ?? ''));
    const [saved, setSaved] = useState(inputs.review);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(false);
    const [values, setValues] = useState<string[]>(inputs.review?.inputs.map(String) ?? initial);
    async function save() {
        setBusy(true);
        setError(false);
        try {
            const result = await apiRequest<{data:Saved}>('/api/reports/factory-reviews', {
                method:'POST', body:JSON.stringify({from,to,currency,inputs:values,sales,expenses}),
            });
            setSaved(result.data);
        } catch {
            setError(true);
        } finally {
            setBusy(false);
        }
    }
    const [raw, purchases, rawEnd, wip, wipEnd, goods, goodsEnd, resale, factory, extra, income, losses, tax, returns] = values.map(Number);
    const netSales = sales - returns;
    const materials = raw + purchases - rawEnd;
    const manufactured = materials + factory + extra + wip - wipEnd;
    const sold = goods + manufactured + resale - goodsEnd;
    const beforeTax = netSales - sold - (expenses - factory) + income - losses;
    const missing = values.filter(v => v === '').length;
    const invalid = values.some(v => !Number.isFinite(+v) || +v < 0) || factory > expenses || (!missing && Math.min(materials, manufactured, sold) < -0.00001);
    return <div className="mt-3 space-y-3">
        {saved && <div className="rounded-xl bg-[var(--ac-surface-soft)] p-3">
            {t('آخر مراجعة محفوظة', 'Latest saved review')} #{saved.id} · <bdi>{saved.saved}</bdi> · <bdi>{formatAmount(saved.net)} {currency}</bdi>
            {(Math.abs(saved.sales-sales)>0.005 || Math.abs(saved.expenses-expenses)>0.005) && <p>{t('تغيّرت المبيعات أو المصاريف. راجع الحساب مجددًا.', 'Sales or expenses changed. Review the new result.')}</p>}
            <button className="mx-3 underline" disabled={busy} onClick={() => setValues(saved.inputs.map(String))}>{t('استرجاع المدخلات','Restore inputs')}</button>
        </div>}
        {error && <p role="alert">{t('تعذر الحفظ. تحقق من التاريخ والمدخلات وحدّث التقرير.', 'Save failed. Check dates and values, then reload the report.')}</p>}
        <p>{t('الجرد المعتمد لكل المخازن عند بداية ونهاية الفترة', 'Approved all-warehouse counts at period boundaries')} ·
            {[inputs.opening, inputs.closing].map((count,i) => <span key={i}> {i ? ' / ' : ''}{count ? '#' + count.id + (count.missing ? t(' غير مكتمل', ' incomplete') : !count.coverage_known ? t(' شمول الجرد غير مؤكد', ' coverage unverified') : '') : t('غير متاح', 'Unavailable')}</span>)}</p>
        <p>{t('راجع شمول الجرد لكل الأصناف. اقترحنا مبالغ فواتير الشراء بعد خصم البنود، راجع المرتجعات والخصومات الإضافية قبل الاعتماد. مشتريات أخرى لم تُدرج', 'Check count coverage. Purchase suggestions use invoice lines after line discounts. Review returns and further discounts. Other purchases excluded')} <bdi>{formatAmount(inputs.other)}</bdi></p>
        <p>{t('حسبة مستقلة تستبدل تكلفة الفواتير بالجرد. أدخل المخزون بالتكلفة والمشتريات بعد المرتجعات والخصومات دون الضريبة القابلة للاسترداد. أدخل صفرًا عند عدم وجود بند.', 'Separate calculation using periodic inventory instead of invoice costs. Use stock at cost and purchases net of returns, discounts and recoverable tax. Enter zero for absent items.')}</p>
        <p>{t('الأجور والمصاريف المسجلة', 'Recorded payroll and expenses')} <bdi>{formatAmount(expenses)}</bdi> · {t('حدّد حصة الإنتاج منها مرة واحدة. أضف الاستهلاك والمستحقات غير المسجلة في مكانها فقط. لا تكرر خسارة انعكست في الجرد.', 'Allocate production once. Add omitted depreciation and accruals only where applicable. Do not repeat losses already reflected in inventory.')}</p>
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{fields.map((label,i) =>
            <label key={i} className="flex flex-col justify-between gap-1"><span>{label} {initial[i] !== '' && initial[i] === values[i] && <small className="text-[var(--ac-accent)]">{t('مقترح', 'Suggested')}</small>}</span>
                <input disabled={busy} type="number" min="0" step="0.01" dir="ltr" value={values[i]} onChange={e => {
                    const next = [...values]; next[i] = e.target.value; setValues(next);
                }} className="w-full rounded-lg border border-[var(--ac-line)] bg-transparent p-2" />
            </label>)}</div>
        <div aria-live="polite" className="rounded-xl bg-[var(--ac-accent-soft)] p-3">
            {invalid ? t('راجع الجرد والمشتريات وحصة الإنتاج. لا تقبل التكلفة السالبة أو حصة أكبر من المصاريف المسجلة.', 'Check inventory and production share. Negative costs or allocations above recorded expenses are invalid.')
            : missing ? t('عدد الخانات المتبقية', 'Remaining fields') + ' · ' + missing
            : <Values rows={[
                [t('صافي المبيعات', 'Net sales'), netSales], [t('المواد المستهلكة', 'Materials used'), materials],
                [t('تكلفة الإنتاج التام', 'Cost manufactured'), manufactured], [t('تكلفة المباع', 'Cost sold'), sold],
                [t('مجمل الربح', 'Gross profit'), netSales - sold], [t('باقي المصاريف والأجور', 'Other recorded costs'), expenses - factory],
                [t('الربح قبل الضريبة', 'Profit before tax'), beforeTax],
                [t('صافي الربح حسب المدخلات بعد الضريبة', 'Net profit after tax per inputs'), beforeTax - tax],
            ]} />}
        </div>
        <div className="flex flex-wrap gap-4 print:hidden">
            {inputs.can_save && <button type="button" disabled={busy || invalid || !!missing} onClick={save} className="rounded-xl bg-[var(--ac-accent)] px-4 py-2 text-white disabled:opacity-40">{t('حفظ مراجعة دون ترحيل قيود', 'Save review without posting')}</button>}
            <button disabled={invalid || !!missing} onClick={() => downloadCsv('factory-'+from+'-'+to+'.csv', [
                [t('الفترة','Period'),from,to,currency],[t('المبيعات','Sales'),sales],[t('المصاريف والأجور','Costs and wages'),expenses],
                ...fields.map((field,i)=>[field,values[i]]),[t('تكلفة الإنتاج','Manufactured'),manufactured],[t('تكلفة المباع','Cost sold'),sold],[t('صافي الربح','Net profit'),beforeTax-tax],
            ])} className="underline disabled:opacity-40">CSV</button>
        </div>
        <button disabled={busy} type="button" onClick={() => setValues(initial)} className="text-[var(--ac-accent)]">{t('استعادة القيم المقترحة', 'Restore suggestions')}</button>
    </div>;
}
