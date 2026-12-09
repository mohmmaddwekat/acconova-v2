import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { formatAmount, periodRange } from '@/pages/Reports/periods';
import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Partner = { id: number; name: string; ownership_percent: string; profit_percent: string; capital: number; profit: number; paid: number; draws: number; remaining: number };
type Entry = { id: number; partner_id: number; kind: string; occurred_on: string; amount: string; method: string | null; notes: string | null; distribution_id: number | null };
type Distribution = { id: number; period_from: string; period_to: string; occurred_on: string; amount: string; notes: string | null };
type Page<T> = { data: T[]; current_page: number; last_page: number; total: number };
type Data = { from: string; to: string; prior_count: number; period_totals: { capital: number; profit: number; paid: number; draws: number }; currency: string; partners: Partner[]; entries: Page<Entry>; distributions: Page<Distribution>; can_manage: boolean; can_view_profit: boolean };
const input = 'min-w-0 w-full rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] p-2 text-sm';
const button = 'rounded-lg border border-[var(--ac-line)] px-3 py-2 text-sm font-semibold disabled:opacity-40';
const primary = button + ' text-[var(--ac-accent)]';
const panel = 'mt-4 rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4';
const today = () => periodRange('this_month').to;

export default function Partners() {
    const ar = useLocale() === 'ar';
    const t = (a: string, e: string) => ar ? a : e;
    const [data, setData] = useState<Data | null>(null);
    const [range, setRange] = useState(() => periodRange('this_year'));
    const [period, setPeriod] = useState<'this_year' | 'last_year' | 'last_3_months' | 'last_month' | 'this_month' | 'custom'>('this_year');
    const [partnerId, setPartnerId] = useState('');
    const [page, setPage] = useState(1);
    const [distributionPage, setDistributionPage] = useState(1);
    const [version, setVersion] = useState(0);
    const [busy, setBusy] = useState(false);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [actionError, setActionError] = useState('');
    const [partner, setPartner] = useState<{id?: number; name: string; ownership_percent: string; profit_percent: string} | null>(null);
    const [entry, setEntry] = useState<{id?: number; partner_id: string; kind: string; amount: string; occurred_on: string; method: string; notes: string} | null>(null);
    const [distribution, setDistribution] = useState<{period_from: string; period_to: string; occurred_on: string; amount: string; notes: string} | null>(null);
    const [estimate, setEstimate] = useState<{net_profit: number; missing_costs: number} | null>(null);
    const [estimateLoading, setEstimateLoading] = useState(false);
    const [confirmed, setConfirmed] = useState(false);
    const [cancel, setCancel] = useState<{path: string; label: string} | null>(null);
    const money = (amount: number | string) => formatAmount(Number(amount)) + ' ' + (data?.currency ?? '');
    const kinds: Record<string, string> = {
        capital_deposit: t('إيداع رأس مال','Capital deposit'), capital_return: t('استرداد رأس مال','Capital return'),
        draw: t('سحب على حساب الأرباح','Drawing against profits'), draw_return: t('إعادة مسحوبات','Returned drawings'),
        profit_payment: t('دفع أرباح','Profit payment'), profit_allocation: t('توزيع أرباح مستحقة','Approved profit allocation'),
    };

    useEffect(() => {
        const controller = new AbortController();
        const params = new URLSearchParams({from: range.from, to: range.to, page: String(page), distribution_page: String(distributionPage)});
        if (partnerId) params.set('partner_id', partnerId);
        setLoading(true); setError('');
        apiRequest<{data: Data}>('/api/finance/partners?' + params.toString(), {signal: controller.signal})
            .then(r => { if (!controller.signal.aborted) setData(r.data); })
            .catch(e => { if (!controller.signal.aborted) setError(e instanceof Error ? e.message : 'Could not load partners'); })
            .finally(() => { if (!controller.signal.aborted) setLoading(false); });
        return () => controller.abort();
    }, [range.from, range.to, partnerId, page, distributionPage, version]);

    useEffect(() => {
        setEstimate(null);
        if (!distribution || !data?.can_view_profit || !distribution.period_from || !distribution.period_to || distribution.period_from > distribution.period_to || distribution.period_to > today()) {
            setEstimateLoading(false);
            return;
        }
        const controller = new AbortController();
        setEstimateLoading(true);
        const query = new URLSearchParams({from: distribution.period_from, to: distribution.period_to});
        apiRequest<{data: {net_profit: number; missing_costs: number}}>('/api/finance/partners/profit?' + query.toString(), {signal: controller.signal})
            .then(r => { if (!controller.signal.aborted) setEstimate(r.data); })
            .catch(() => { if (!controller.signal.aborted) setEstimate(null); })
            .finally(() => { if (!controller.signal.aborted) setEstimateLoading(false); });
        return () => controller.abort();
    }, [distribution?.period_from, distribution?.period_to, data?.can_view_profit]);

    const save = async (path: string, method: string, payload?: object) => {
        if (busy) return;
        setBusy(true); setActionError('');
        try {
            await apiRequest('/api/finance/partners' + path, {method, ...(payload ? {body: JSON.stringify(payload)} : {})});
            setPartner(null); setEntry(null); setDistribution(null); setCancel(null); setConfirmed(false); setVersion(v => v + 1);
        } catch (e) { setActionError(e instanceof Error ? e.message : t('تعذر الحفظ','Save failed')); }
        finally { setBusy(false); }
    };
    const open = () => { setActionError(''); setConfirmed(false); };
    const newEntry = (id?: number) => {
        open();
        setEntry({partner_id: String(id ?? data?.partners[0]?.id ?? ''), kind: 'draw', amount: '', occurred_on: today(), method: 'cash', notes: ''});
    };
    const pageNav = (p: Page<unknown>, change: (n: number) => void) => <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs"><span>{p.total} · {p.current_page}/{Math.max(1,p.last_page)}</span><div className="flex gap-2"><button type="button" className={button} disabled={loading || p.current_page <= 1} onClick={() => change(p.current_page - 1)}>{t('السابق','Previous')}</button><button type="button" className={button} disabled={loading || p.current_page >= p.last_page} onClick={() => change(p.current_page + 1)}>{t('التالي','Next')}</button></div></div>;
    const field = (label: string, value: string, onChange: (v: string) => void, type = 'text', options: {min?: string; max?: string; step?: string} = {}) => <label className="block text-xs">{label}<input required className={input + ' mt-1'} type={type} value={value} onChange={e => onChange(e.target.value)} {...options}/></label>;
    const close = () => {setPartner(null);setEntry(null);setDistribution(null);setCancel(null);};
    const totalShares = data?.partners.reduce((sum,p) => sum + Number(p.profit_percent),0) ?? 0;
    const shownPartners = data?.partners.filter(p => !partnerId || String(p.id) === partnerId) ?? [];
    return <ReportShell ar={ar} title={t('الشركاء والأرباح','Partners & profits')} question={t('رأس المال، الأرباح المعتمدة، المدفوعات والمسحوبات لكل شريك.','Capital, approved profits, actual payments and drawings per partner.')} period={period} range={range} maxDate={today()} onChange={(p,r) => {setPeriod(p);setRange(r);setPage(1);}} loading={loading} error={error} hasData={!!data}>
        <div className="mt-3 flex flex-wrap gap-2"><Link className={button} href="/app/finance">{t('المالية','Finance')}</Link><Link className={button} href="/app/reports/cash-box">{t('صندوق النقدية','Cash box')}</Link></div>
        {loading && <p role="status" className="mt-3 text-sm text-[var(--ac-text-muted)]">{t('جارٍ تحديث الفترة…','Updating selected period…')}</p>}
        {data && data.from === range.from && data.to === range.to && !loading && <>
            <section className={panel}>
                <p className="text-xs text-[var(--ac-text-muted)]">{t('الأرصدة التالية تراكمية حتى نهاية الفترة المختارة. جدول الحركات أدناه يخص الفترة فقط. النسب الحالية تطبق على التوزيعات الجديدة فقط.','Balances are cumulative through the selected end date. The movement table below covers the selected dates. Current percentages only apply to new distributions.')}</p>
                <div className="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">{([
                    [t('رأس المال المسجل','Recorded capital'), shownPartners.reduce((s,p)=>s+p.capital,0)],
                    [t('أرباح موزعة معتمدة','Approved profit shares'), shownPartners.reduce((s,p)=>s+p.profit,0)],
                    [t('الأرباح المدفوعة والمسحوبات الصافية','Paid profits and net drawings'), shownPartners.reduce((s,p)=>s+p.paid+p.draws,0)],
                    [t('المتبقي / المسحوبات الزائدة','Remaining / excess drawings'), shownPartners.reduce((s,p)=>s+p.remaining,0)],
                ] as const).map(([label,value])=><div className="rounded-xl bg-[var(--ac-surface-soft)] p-3" key={label}><p className="text-xs">{label}</p><b dir="ltr" className="mt-1 block text-lg">{money(value)}</b></div>)}</div>
                <div className="mt-4 flex flex-wrap gap-2">{data.can_manage && <><button className={primary} onClick={()=>{open();setPartner({name:'',ownership_percent:'0',profit_percent:'0'});}}>{t('إضافة شريك','Add partner')}</button><button className={primary} disabled={!data.partners.length} onClick={()=>newEntry()}>{t('إضافة حركة نقدية','Add cash movement')}</button><button className={primary} disabled={Math.abs(totalShares-100)>0.00005} onClick={()=>{open();setEstimate(null);setDistribution({period_from:range.from,period_to:range.to,occurred_on:today(),amount:'',notes:''});}}>{t('اعتماد توزيع أرباح','Approve profit distribution')}</button></>}</div>
                <p className="mt-2 text-xs">{t('مجموع نسب الأرباح: ','Total profit shares: ')}{Number(totalShares.toFixed(4))}% · {t('يلزم 100% لاعتماد توزيع.','100% required for distribution.')}</p>
                <label className="mt-3 block text-xs">{t('كشف حساب الشريك','Partner statement')}<select className={input+' mt-1'} value={partnerId} onChange={e=>{setPartnerId(e.target.value);setPage(1);}}><option value="">{t('كل الشركاء','All partners')}</option>{data.partners.map(p=><option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
            </section>
            <section className={panel}><h2 className="font-bold">{t('أرصدة الشركاء','Partner balances')}</h2><div className="mt-3 overflow-x-auto"><table className="w-full min-w-[760px] text-xs"><thead className="bg-[var(--ac-surface-soft)]"><tr>{[t('الشريك','Partner'),t('الملكية','Ownership'),t('حصة الربح','Profit share'),t('رأس المال','Capital'),t('مستحق أرباح','Allocated'),t('مدفوع','Paid'),t('مسحوبات صافية','Net drawings'),t('متبقي','Remaining'),t('الإجراء','Action')].map(h=><th key={h} className="p-2 text-start">{h}</th>)}</tr></thead><tbody>{shownPartners.map(p=><tr key={p.id} className="border-t border-[var(--ac-line)]"><td className="p-2 font-semibold">{p.name}</td><td className="p-2">{Number(p.ownership_percent)}%</td><td className="p-2">{Number(p.profit_percent)}%</td>{[p.capital,p.profit,p.paid,p.draws,p.remaining].map((v,i)=><td dir="ltr" className="p-2" key={i}>{money(v)}</td>)}<td className="p-2"><button className={button} onClick={()=>{setPartnerId(String(p.id));setPage(1);}}>{t('كشف','Statement')}</button>{data.can_manage && <><button className={button} onClick={()=>{open();setPartner({id:p.id,name:p.name,ownership_percent:String(p.ownership_percent),profit_percent:String(p.profit_percent)});}}>{t('تعديل','Edit')}</button><button className={button} onClick={()=>newEntry(p.id)}>{t('حركة','Movement')}</button></>}</td></tr>)}</tbody></table>{!shownPartners.length && <p className="p-4 text-center text-xs">{t('لا يوجد شركاء','No partners')}</p>}</div></section>
            <section className={panel}><h2 className="font-bold">{t('كشف الحركات خلال الفترة','Movements in selected period')}</h2>
                <p className="mt-1 text-xs text-[var(--ac-text-muted)]" dir="ltr">{data.from} — {data.to}</p>
                <div className="mt-3 grid grid-cols-2 gap-2 lg:grid-cols-4">{([
                    [t('حركة رأس المال للفترة','Capital movement in period'), data.period_totals.capital],
                    [t('أرباح معتمدة للفترة','Profit allocated in period'), data.period_totals.profit],
                    [t('أرباح مدفوعة للفترة','Profit paid in period'), data.period_totals.paid],
                    [t('صافي المسحوبات للفترة','Net drawings in period'), data.period_totals.draws],
                ] as const).map(([label,value]) => <div key={label} className="rounded-xl border border-[var(--ac-line)] p-3"><p className="text-xs">{label}</p><b dir="ltr" className="mt-1 block">{money(value)}</b></div>)}</div>
                {data.prior_count > 0 && <p className="mt-3 text-xs text-[var(--ac-text-muted)]">{t('يوجد '+data.prior_count+' حركة قبل بداية الفترة، تظهر في الرصيد التراكمي أعلاه وليس في حركات هذه الفترة.','There are '+data.prior_count+' earlier movements included in the cumulative balances above, not in this period.')}</p>}<div className="mt-3 overflow-x-auto"><table className="w-full min-w-[720px] text-xs"><thead className="bg-[var(--ac-surface-soft)]"><tr>{[t('التاريخ','Date'),t('الشريك','Partner'),t('الحركة','Movement'),t('المبلغ','Amount'),t('الطريقة','Method'),t('ملاحظات','Notes'),t('الإجراء','Action')].map(h=><th key={h} className="p-2 text-start">{h}</th>)}</tr></thead><tbody>{data.entries.data.map(e=><tr key={e.id} className="border-t border-[var(--ac-line)]"><td className="p-2">{e.occurred_on}</td><td className="p-2">{data.partners.find(p=>p.id===e.partner_id)?.name}</td><td className="p-2">{kinds[e.kind]??e.kind}</td><td dir="ltr" className="p-2">{money(e.amount)}</td><td className="p-2">{e.method==='cash'?t('نقداً','Cash'):e.method==='bank_transfer'?t('حوالة','Bank transfer'):'—'}</td><td className="p-2">{e.notes}</td><td className="p-2">{data.can_manage && !e.distribution_id && <><button className={button} onClick={()=>{open();setEntry({id:e.id,partner_id:String(e.partner_id),kind:e.kind,amount:String(e.amount),occurred_on:e.occurred_on,method:e.method??'cash',notes:e.notes??''});}}>{t('تعديل','Edit')}</button><button className={button} onClick={()=>{open();setCancel({path:'/entries/'+e.id,label:kinds[e.kind]+' · '+money(e.amount)});}}>{t('إلغاء','Void')}</button></>}</td></tr>)}</tbody></table>{!data.entries.data.length && <p className="p-4 text-center text-xs">{t('لا توجد حركات','No movements')}</p>}</div>{pageNav(data.entries,setPage)}</section>
            <section className={panel}><h2 className="font-bold">{t('سجل توزيعات الأرباح المعتمدة','Approved distributions')}</h2><p className="mt-1 text-xs">{t('كل التوزيعات المسجلة؛ لا تؤثر على الصندوق حتى الدفع الفعلي.','All recorded distributions; no cash effect until actual payment.')}</p><div className="mt-3 overflow-x-auto"><table className="w-full min-w-[520px] text-xs"><thead className="bg-[var(--ac-surface-soft)]"><tr>{[t('فترة الربح','Profit period'),t('تاريخ الاعتماد','Approval date'),t('المبلغ','Amount'),t('ملاحظات','Notes'),t('الإجراء','Action')].map(h=><th key={h} className="p-2 text-start">{h}</th>)}</tr></thead><tbody>{data.distributions.data.map(d=><tr key={d.id} className="border-t border-[var(--ac-line)]"><td className="p-2">{d.period_from} — {d.period_to}</td><td className="p-2">{d.occurred_on}</td><td dir="ltr" className="p-2">{money(d.amount)}</td><td className="p-2">{d.notes}</td><td className="p-2">{data.can_manage && <button className={button} onClick={()=>{open();setCancel({path:'/distributions/'+d.id,label:t('توزيع أرباح','Profit distribution')+' · '+money(d.amount)});}}>{t('إلغاء التوزيع','Void distribution')}</button>}</td></tr>)}</tbody></table>{!data.distributions.data.length && <p className="p-4 text-center text-xs">{t('لا توجد توزيعات','No distributions')}</p>}</div>{pageNav(data.distributions,setDistributionPage)}</section>
        </>}
        {(partner || entry || distribution || cancel) && <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 grid place-items-center bg-black/50 p-4 print:hidden"><form className="max-h-[90vh] w-full max-w-lg space-y-3 overflow-y-auto rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5" onSubmit={e=>{e.preventDefault();if(partner) void save(partner.id?'/'+partner.id:'',partner.id?'PATCH':'POST',partner);else if(entry&&confirmed)void save(entry.id?'/entries/'+entry.id:'/entries',entry.id?'PATCH':'POST',{...entry,partner_id:Number(entry.partner_id),confirmed:true});else if(distribution&&confirmed)void save('/distributions','POST',{...distribution,confirmed:true});else if(cancel&&confirmed)void save(cancel.path,'DELETE');}}>
            <h2 className="font-bold">{partner?t('بيانات الشريك','Partner details'):entry?t('حركة نقدية للشريك','Partner cash movement'):distribution?t('اعتماد توزيع الأرباح','Approve distribution'):t('تأكيد الإلغاء','Confirm void')}</h2>
            {partner && <>{field(t('اسم الشريك','Name'),partner.name,v=>setPartner({...partner,name:v}))}{field(t('نسبة الملكية %','Ownership %'),partner.ownership_percent,v=>setPartner({...partner,ownership_percent:v}),'number',{min:'0',max:'100',step:'0.0001'})}{field(t('نسبة الأرباح %','Profit share %'),partner.profit_percent,v=>setPartner({...partner,profit_percent:v}),'number',{min:'0',max:'100',step:'0.0001'})}</>}
            {entry && <><label className="block text-xs">{t('الشريك','Partner')}<select required className={input+' mt-1'} value={entry.partner_id} onChange={e=>setEntry({...entry,partner_id:e.target.value})}>{data?.partners.map(p=><option key={p.id} value={p.id}>{p.name}</option>)}</select></label><label className="block text-xs">{t('نوع الحركة','Movement type')}<select className={input+' mt-1'} value={entry.kind} onChange={e=>setEntry({...entry,kind:e.target.value})}>{Object.entries(kinds).filter(([k])=>k!=='profit_allocation').map(([k,label])=><option key={k} value={k}>{label}</option>)}</select></label>{field(t('المبلغ','Amount'),entry.amount,v=>setEntry({...entry,amount:v}),'number',{min:'0.01',step:'0.01'})}{field(t('التاريخ','Date'),entry.occurred_on,v=>setEntry({...entry,occurred_on:v}),'date',{max:today()})}<label className="block text-xs">{t('طريقة الدفع','Method')}<select className={input+' mt-1'} value={entry.method} onChange={e=>setEntry({...entry,method:e.target.value})}><option value="cash">{t('نقداً','Cash')}</option><option value="bank_transfer">{t('حوالة بنكية','Bank transfer')}</option></select></label><label className="block text-xs">{t('ملاحظات','Notes')}<textarea className={input+' mt-1'} value={entry.notes} onChange={e=>setEntry({...entry,notes:e.target.value})}/></label><p className="text-xs">{t('هذه الحركة تؤثر على الصندوق؛ لا تسجلها في مكان آخر.','This affects the cash box; do not record it elsewhere.')}</p></>}
            {distribution && <>{field(t('من فترة الأرباح','Profit period from'),distribution.period_from,v=>setDistribution({...distribution,period_from:v}),'date',{max:today()})}{field(t('إلى فترة الأرباح','Profit period to'),distribution.period_to,v=>setDistribution({...distribution,period_to:v}),'date',{min:distribution.period_from,max:today()})}{field(t('تاريخ الاعتماد','Approval date'),distribution.occurred_on,v=>setDistribution({...distribution,occurred_on:v}),'date',{min:distribution.period_to,max:today()})}<div className="rounded-lg bg-[var(--ac-surface-soft)] p-3 text-xs">{estimateLoading?t('جارٍ حساب الربح...','Calculating profit...'):estimate?<>{t('صافي الربح حسب التقرير (للمراجعة فقط): ','Reported net profit (reference only): ')}<b>{money(estimate.net_profit)}</b>{estimate.missing_costs>0&&<p className="mt-1 text-amber-500">{t('هناك بنود مبيعات دون تكلفة مسجلة: ','Sales items missing costs: ')}{estimate.missing_costs}</p>}</>:t('تقدير الربح غير متاح. راجع التقرير قبل الاعتماد.','Profit estimate unavailable. Review the report before approval.')}</div>{field(t('المبلغ المعتمد للتوزيع','Approved amount'),distribution.amount,v=>setDistribution({...distribution,amount:v}),'number',{min:'0.01',step:'0.01'})}<div className="space-y-1 text-xs">{data?.partners.filter(p=>Number(p.profit_percent)>0).map(p=><div className="flex justify-between gap-2" key={p.id}><span>{p.name} · {Number(p.profit_percent)}%</span><b>{money((Number(distribution.amount)||0)*Number(p.profit_percent)/100)}</b></div>)}</div><label className="block text-xs">{t('ملاحظات','Notes')}<textarea className={input+' mt-1'} value={distribution.notes} onChange={e=>setDistribution({...distribution,notes:e.target.value})}/></label><p className="text-xs">{t('هذا اعتماد استحقاق وليس دفعة نقدية. راجع الأرباح الفعلية والضرائب والاحتياطيات قبل تحديد المبلغ.','This approves an entitlement, not a cash payment. Review actual profit, taxes and reserves before choosing the amount.')}</p></>}
            {cancel && <p className="text-sm">{cancel.label} — {t('سيتم استبعاد القيد من الأرصدة والصندوق عند الاقتضاء مع حفظ أثر الإلغاء.','The entry will be excluded from balances and cash where applicable, retaining an audit trail.')}</p>}
            {!partner && <label className="flex gap-2 text-xs"><input type="checkbox" checked={confirmed} onChange={e=>setConfirmed(e.target.checked)}/>{entry?t('أؤكد أن الحركة النقدية حقيقية وغير مكررة.','I confirm this is an actual cash movement, not recorded elsewhere.'):distribution?t('أؤكد اعتماد المبلغ والنسب للتوزيع.','I approve this amount and these shares.'):t('أؤكد الإلغاء.','I confirm the void.')}</label>}
            {actionError && <p role="alert" className="text-sm text-red-500">{actionError}</p>}<div className="flex gap-2"><button type="submit" className={primary} disabled={busy||(!partner&&!confirmed)}>{busy?t('جارٍ الحفظ','Saving'):t('حفظ / تأكيد','Save / confirm')}</button><button type="button" className={button} disabled={busy} onClick={close}>{t('رجوع','Back')}</button></div>
        </form></div>}
    </ReportShell>;
}
