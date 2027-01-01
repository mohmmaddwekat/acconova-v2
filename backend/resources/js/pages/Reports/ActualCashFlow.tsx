import { AppShell } from '@/layouts/AppShell';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Total = { currency: string; incoming: number; outgoing: number; net: number };
type Group = Total & { class: string; channel: string; count: number };
type Excluded = { currency: string; reason: string; direction: string; amount: number; count: number };
type BankIssue = { currency: string; status: string; count: number; incoming: number; outgoing: number };
type Row = { id: number; number: string; date: string; voucher_date: string; currency: string; amount: number; direction: string; branch: string | null; category: string; class: string; method: string; channel: string | null; evidence: string | null; excluded_reason: string | null; bank_date: string | null; settled_on: string | null };
type Data = { categories: {currency:string; category:string; incoming:number; outgoing:number; count:number}[]; as_of: string; totals: Total[]; groups: Group[]; excluded: Excluded[]; bank_issues: BankIssue[]; rows: Row[]; row_count: number; truncated: boolean; currencies: string[]; branches: string[] };
const labels: Record<string, [string, string]> = {
    operating: ['تشغيلية', 'Operating'], investing: ['استثمارية', 'Investing'], financing: ['تمويلية', 'Financing'], unclassified: ['غير مصنفة', 'Unclassified'],
    cash: ['نقد', 'Cash'], bank: ['بنك', 'Bank'], incoming: ['قبض', 'Inflow'], outgoing: ['دفع', 'Outflow'],
    recorded_cash: ['سند نقدي مرحّل', 'Posted cash voucher'], matched_bank: ['مطابق لكشف البنك', 'Matched bank statement'], matched_and_confirmed: ['مطابق ومؤكد (مرة واحدة)', 'Matched & confirmed (once)'], confirmed_settlement: ['تسوية مؤكدة داخلياً', 'Internally confirmed settlement'],
    noncash_link: ['مجيّر / ربط غير نقدي أو ربط يحتاج مراجعة', 'Endorsed / noncash or unresolved pair'], uncleared_check: ['شيك غير مصروف أو مرتجع', 'Uncleared or returned cheque'], conflicting_evidence: ['أدلة متعارضة', 'Conflicting evidence'], noncash_settlement: ['تسوية غير نقدية', 'Noncash settlement'], unverified: ['بلا إثبات تسوية', 'Settlement not evidenced'],
    unmatched: ['غير مطابق', 'Unmatched'], ignored: ['مُتجاهل', 'Ignored'], matched: ['مطابق بسند غير صالح', 'Matched to invalid voucher'],
    customer_receipt: ['تحصيل عميل', 'Customer receipt'], supplier_payment: ['دفع مورد', 'Supplier payment'], raw_material: ['مواد خام', 'Raw materials'], goods_for_resale: ['بضاعة للبيع', 'Goods for resale'], packaging: ['تعبئة', 'Packaging'], operating_expense: ['مصروف تشغيلي', 'Operating expense'], rent: ['إيجار', 'Rent'], utilities: ['مرافق', 'Utilities'], shipping_customs: ['شحن وجمارك', 'Shipping & customs'], maintenance: ['صيانة', 'Maintenance'], marketing: ['تسويق', 'Marketing'], tax_payment: ['ضرائب', 'Tax'], government_fee: ['رسوم حكومية', 'Government fee'], loan: ['قرض', 'Loan'], capital: ['رأس مال', 'Capital'], asset_purchase: ['شراء أصل', 'Asset purchase'], asset_sale: ['بيع أصل', 'Asset sale'], refund: ['استرداد', 'Refund'], other_income: ['إيراد آخر', 'Other income'], other_expense: ['مصروف آخر', 'Other expense'], other: ['أخرى', 'Other'],
    bank_transfer: ['تحويل بنكي', 'Bank transfer'], check: ['شيك', 'Cheque'], card: ['بطاقة', 'Card'], electronic_wallet: ['محفظة إلكترونية', 'Electronic wallet'], direct_debit: ['خصم مباشر', 'Direct debit'],
};
function today() {
    const d = new Date();
    return [d.getFullYear(), String(d.getMonth()+1).padStart(2,'0'), String(d.getDate()).padStart(2,'0')].join('-');
}
export default function ActualCashFlow() {
    const ar = useLocale() === 'ar';
    const t = (a: string, e: string) => ar ? a : e;
    const label = (key: string | null) => key ? labels[key]?.[ar ? 0 : 1] ?? key : '—';
    const title = t('التدفقات النقدية المثبتة', 'Evidenced cash flows');
    const [filters, setFilters] = useState(() => {
        const query = new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search);
        const from = query.get('from') ?? '';
        const to = query.get('to') ?? '';
        const valid = [from, to].every(value => /^\d{4}-\d{2}-\d{2}$/.test(value)) && from <= to && to <= today();
        return { from: valid ? from : today().slice(0,7)+'-01', to: valid ? to : today(), currency: '', branch: '', category: '' };
    });
    const [page, setPage] = useState(1);
    const query = new URLSearchParams({...filters, page:String(page)}).toString();
    const valid = filters.from !== '' && filters.to !== '' && filters.from <= filters.to && filters.to <= today();
    const [data, setData] = useState<Data | null>(null);
    const [options, setOptions] = useState<{ currencies: string[]; branches: string[] }>({ currencies: [], branches: [] });
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState(false);
    useEffect(() => {
        setData(null); setFailed(false);
        if (!valid) { setLoading(false); return; }
        const ctl = new AbortController();
        setLoading(true);
        apiRequest<{data:Data}>('/api/reports/actual-cash-flow?'+query, {signal:ctl.signal})
            .then(r => { if(!ctl.signal.aborted) { setData(r.data); setOptions({currencies:r.data.currencies, branches:r.data.branches}); } })
            .catch(() => { if(!ctl.signal.aborted) setFailed(true); })
            .finally(() => { if(!ctl.signal.aborted) setLoading(false); });
        return () => ctl.abort();
    }, [query, valid]);
    const amount = (n: number | string) => Number(n).toLocaleString(ar ? 'ar' : 'en', {maximumFractionDigits:4, minimumFractionDigits:2});
    const field = 'rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 py-2 text-sm';
    const panel = 'rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4';
    const cell = 'p-3 text-start align-top whitespace-nowrap';
    const header = (values: string[]) => <thead className="bg-[var(--ac-surface-soft)]"><tr>{values.map((v,i)=><th key={i} className={cell}>{v}</th>)}</tr></thead>;
    const moneyColumns = [t('العملة','Currency'),t('قبض','Inflow'),t('دفع','Outflow'),t('الصافي','Net')];
    return <AppShell><Head title={title}/><div className="mx-auto max-w-[1500px] space-y-4 p-4 md:p-6" dir={ar?'rtl':'ltr'}>
        <div className="flex flex-wrap items-start justify-between gap-3"><div><Link href="/app/reports" className="text-sm text-[var(--ac-accent)] print:hidden">{t('مركز التقارير','Reports center')}</Link><h1 className="mt-1 text-2xl font-semibold">{title}</h1><p className="mt-1 text-sm">{t('النقد المسجل والتسويات المثبتة حسب تاريخ الحركة الفعلية المتاح، وليس الفوترة أو توقع السيولة.','Recorded cash and evidenced settlements on available movement dates, not invoices or cash forecasts.')}</p></div>
        <div className="flex gap-2 print:hidden">{data && <a className={field} href={'/api/reports/actual-cash-flow/export?'+query}>{t('CSV جميع السندات','CSV all vouchers')}</a>}<button className={field} disabled={!data} onClick={()=>window.print()}>{t('طباعة','Print')}</button></div></div>
        <div className={panel}><div className="flex flex-wrap gap-3 print:hidden">
            <label className="grid gap-1 text-sm">{t('من','From')}<input className={field} type="date" value={filters.from} max={today()} onChange={e=>{setPage(1);setFilters({...filters,from:e.target.value})}}/></label>
            <label className="grid gap-1 text-sm">{t('إلى','To')}<input className={field} type="date" value={filters.to} max={today()} onChange={e=>{setPage(1);setFilters({...filters,to:e.target.value})}}/></label>
            <label className="grid gap-1 text-sm">{t('العملة','Currency')}<select className={field} value={filters.currency} onChange={e=>{setPage(1);setFilters({...filters,currency:e.target.value})}}><option value="">{t('الكل منفصلة','All separately')}</option>{options.currencies.map(c=><option key={c}>{c}</option>)}</select></label>
            <label className="grid gap-1 text-sm">{t('فرع السند','Voucher branch')}<select className={field} value={filters.branch} onChange={e=>{setPage(1);setFilters({...filters,branch:e.target.value})}}><option value="">{t('كل الفروع','All branches')}</option>{options.branches.map(b=><option key={b}>{b}</option>)}</select></label>
        </div><p className="mt-3 text-sm">{filters.from} — {filters.to} | {filters.currency || t('كل العملات منفصلة','All currencies separately')} | {filters.branch || t('كل الفروع','All branches')}</p>
        <p className="mt-2 text-sm">{t('المصدر: سندات أصلية مرحّلة، تأكيد تسوية نشط أو حركة بنك مطابقة للمبلغ والإشارة والعملة. الشيك غير المصروف والمجيّر والتعارضات مستبعدة. التصنيف من فئة السند؛ دفع المورد والاسترداد والفئات الغامضة غير مصنفة. التحويلات الداخلية غير المرتبطة قد تظهر ضمن غير المصنف. حالة الأدلة الحالية قد تتغير؛ لا رصيد افتتاحي أو ختامي ولا قائمة تدفقات نقدية نظامية كاملة. لا تشمل وحدات الرواتب والشركاء والجمعيات المستقلة أو الحركات البنكية غير المرتبطة؛ قد تتكرر مع السندات.','Source: original posted vouchers, active settlement confirmation or bank match with corresponding amount, sign and currency. Uncleared/endorsed cheques and conflicts are excluded. Classification comes from voucher category; supplier payments, refunds and ambiguous categories are unclassified. Unlinked internal transfers may remain unclassified. Current evidence can change; no opening/closing balances or complete statutory statement. Separate payroll, partner and savings modules and unlinked bank lines are outside recognized totals; they could duplicate vouchers.')}</p></div>
        {!valid && <p role="alert">{t('اختر فترة صحيحة تنتهي اليوم أو قبله.','Choose a valid period ending today or earlier.')}</p>}
        {loading && <p>{t('جاري تحميل التقرير…','Loading report…')}</p>}{failed && <p role="alert">{t('تعذر تحميل التقرير.','Could not load report.')}</p>}
        {filters.category && <button className={field} onClick={() => { setPage(1); setFilters({...filters, category:''}); }}>{t('كل الفئات','All categories')} × {label(filters.category)}</button>}
        {data && <>
        <section className={panel}><h2 className="font-bold">{t('مصادر الأموال وأوجه الصرف المثبتة','Evidenced sources and uses')}</h2>
            <p className="my-2 text-xs">{t('اختر فئة لعرض سنداتها بما فيها الاستبعادات. مراجعة البنك تشمل كل الفئات.', 'Select a category to see its vouchers including exclusions. Bank issues cover all categories.')}</p>
            <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">{data.categories.map(c =>
                <button key={c.currency+c.category} className={field+' flex flex-wrap justify-between gap-2 hover:border-[var(--ac-accent)]'}
                    onClick={() => { setPage(1); setFilters({...filters, category:c.category, currency:c.currency}); }}>
                    <b>{label(c.category)} · {c.currency}</b>
                    <span>{t('قبض','In')} <bdi>{amount(c.incoming)}</bdi> · {t('دفع','Out')} <bdi>{amount(c.outgoing)}</bdi></span>
                </button>)}</div>
        </section>
        <div className={panel}><h2 className="mb-2 font-semibold">{t('صافي التدفقات المثبتة حسب العملة','Net evidenced flows by currency')}</h2><div className="overflow-auto"><table className="w-full text-sm">{header(moneyColumns)}<tbody>{data.totals.map(g=><tr key={g.currency} className="border-t border-[var(--ac-line)]"><td className={cell}>{g.currency}</td>{[g.incoming,g.outgoing,g.net].map((v,i)=><td key={i} className={cell} dir="ltr">{amount(v)}</td>)}</tr>)}</tbody></table>{!data.totals.length&&<p className="p-3 text-sm">{t('لا حركات مثبتة في الفترة.','No evidenced movements in the period.')}</p>}</div></div>
        <div className={panel}><h2 className="mb-2 font-semibold">{t('التصنيف والقناة','Classification and channel')}</h2><div className="overflow-auto"><table className="w-full text-sm">{header([t('العملة','Currency'),t('التصنيف','Classification'),t('القناة','Channel'),...moneyColumns.slice(1),t('السندات','Vouchers')])}<tbody>{data.groups.map(g=><tr key={g.currency+g.class+g.channel} className="border-t border-[var(--ac-line)]">{[g.currency,label(g.class),label(g.channel),amount(g.incoming),amount(g.outgoing),amount(g.net),g.count].map((v,i)=><td key={i} className={cell}>{v}</td>)}</tr>)}</tbody></table></div></div>
        <div className={panel}><h2 className="mb-2 font-semibold">{t('سندات مستبعدة – لا تُضاف للصافي','Excluded vouchers – not included in net')}</h2><div className="overflow-auto"><table className="w-full text-sm">{header([t('العملة','Currency'),t('السبب','Reason'),t('الاتجاه','Direction'),t('القيمة الاسمية','Face value'),t('العدد','Count')])}<tbody>{data.excluded.map(g=><tr key={g.currency+g.reason+g.direction} className="border-t border-[var(--ac-line)]">{[g.currency,label(g.reason),label(g.direction),amount(g.amount),g.count].map((v,i)=><td key={i} className={cell}>{v}</td>)}</tr>)}</tbody></table>{!data.excluded.length&&<p className="p-3 text-sm">{t('لا استبعادات ضمن الفترة.','No exclusions in the period.')}</p>}</div></div>
        <div className={panel}><h2 className="mb-2 font-semibold">{t('حركات كشف البنك التي تحتاج مراجعة','Bank statement entries needing review')}</h2><p className="text-sm">{t('كافة الفروع: كشف البنك لا يحمل فرع السند. هذه القيم خارج الصافي ولا تُجمع مع الاستبعادات أعلاه.','All branches: bank lines do not carry voucher branch. These figures are outside net and must not be added to exclusions above.')}</p><Link href="/app/finance/bank-reconciliation" className="text-[var(--ac-accent)] text-sm print:hidden">{t('فتح التسوية البنكية','Open bank reconciliation')}</Link><div className="overflow-auto"><table className="w-full text-sm">{header([t('العملة','Currency'),t('الحالة','Status'),t('قبض','Inflow'),t('دفع','Outflow'),t('العدد','Count')])}<tbody>{data.bank_issues.map(g=><tr key={g.currency+g.status} className="border-t border-[var(--ac-line)]">{[g.currency,label(g.status),amount(g.incoming),amount(g.outgoing),g.count].map((v,i)=><td key={i} className={cell}>{v}</td>)}</tr>)}</tbody></table></div></div>
        <div className={panel}><h2 className="mb-2 font-semibold">{t('تفاصيل السندات','Voucher details')} ({data.row_count})</h2>{(data.truncated || page > 1) && <div className="flex items-center gap-3">
            <button className={field} disabled={page===1} onClick={()=>setPage(page-1)}>{t('السابق','Previous')}</button>
            <bdi>{page} / {Math.ceil(data.row_count/500)}</bdi>
            <button className={field} disabled={page*500>=data.row_count} onClick={()=>setPage(page+1)}>{t('التالي','Next')}</button>
        </div>}<p className="text-sm">{t('حالة الأدلة في','Evidence as of')} {data.as_of}</p><div className="overflow-auto"><table className="w-full text-sm">{header([t('السند','Voucher'),t('التاريخ','Date'),t('العملة','Currency'),t('المبلغ','Amount'),t('الاتجاه','Direction'),t('الفرع','Branch'),t('الفئة','Category'),t('التصنيف','Class'),t('الدليل أو الاستبعاد','Evidence or exclusion'),t('تاريخ البنك','Bank date'),t('تاريخ التسوية','Settled on')])}<tbody>{data.rows.map(r=><tr key={r.id} className="border-t border-[var(--ac-line)]"><td className={cell}><Link href={(r.direction==='incoming'?'/app/receipts/':'/app/payments/')+r.id} className="text-[var(--ac-accent)] underline">{r.number}</Link></td>{[r.date,r.currency,amount(r.amount),label(r.direction),r.branch||'—',label(r.category),label(r.class),label(r.evidence||r.excluded_reason),r.bank_date||'—',r.settled_on||'—'].map((v,i)=><td key={i} className={cell}>{v}</td>)}</tr>)}</tbody></table></div></div></>}
    </div></AppShell>;
}
