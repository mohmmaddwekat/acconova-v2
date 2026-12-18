import { useLocale } from '@/lib/i18n';
import { formatAmount } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Row = {id:number;number:string;title:string;supplier_id:number;supplier:string;status:string;currency:string;value:number;starts_on:string;ends_on:string;renewal_due:boolean;expired_active:boolean;pending:number;overdue_active:number;due_in_period:number;completed_due:number;waived_due:number;tender_linked:boolean};
type Currency = {currency:string;status:string;count:number;value:number};
type Supplier = {id:number;name:string;company_name:string|null};
type Data = {as_of:string;totals:{contracts:number;by_status:Record<string,number>;renewal_due:number;expired_active:number;overdue_active:number;due_in_period:number;completed_due:number;waived_due:number};currencies:Currency[];rows:Row[];truncated:boolean;suppliers:Supplier[];available_currencies:string[]};
const field = 'rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 py-2 text-sm text-[var(--ac-text)]';
const card = 'rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4';

export default function ProcurementContractsReport() {
    const ar=useLocale()==='ar';
    const t=(a:string,e:string)=>ar?a:e;
    const initial = typeof window === 'undefined' ? new URLSearchParams() : new URLSearchParams(window.location.search);
    const [basis,setBasis]=useState(()=>['expiry','start','created','obligation_due','portfolio'].includes(initial.get('basis')??'')?initial.get('basis')!:'expiry');
    const [status,setStatus]=useState(()=>['draft','active','completed','cancelled'].includes(initial.get('status')??'')?initial.get('status')!:'');
    const [currency,setCurrency]=useState('');
    const [supplier,setSupplier]=useState('');
    const [suppliers,setSuppliers]=useState<Supplier[]>([]);
    const [currencies,setCurrencies]=useState<string[]>([]);
    const query=new URLSearchParams({basis});
    if(status)query.set('status',status);
    if(currency)query.set('currency',currency);
    if(supplier)query.set('supplier_id',supplier);
    const api='/api/reports/procurement-contracts';
    const report=useReport<Data>(api+'?'+query.toString(),t('تعذّر تحميل التقرير.','Could not load the contract report.'));
    const data=report.data;
    useEffect(()=>{if(data){setSuppliers(data.suppliers);setCurrencies(data.available_currencies);}},[data]);
    const labels:Record<string,string>={draft:t('مسودة','Draft'),active:t('نشط','Active'),completed:t('مكتمل','Completed'),cancelled:t('ملغى','Cancelled')};
    const exportCsv=()=>{if(!data)return;query.set('from',report.range.from);query.set('to',report.range.to);window.location.assign(api+'/export?'+query.toString());};
    const money=(value:number,code:string)=>formatAmount(value)+' '+code;
    const detail=[t('العقد','Contract'),t('المورد','Supplier'),t('الحالة','Status'),t('بداية / نهاية','Start / expiry'),t('القيمة الاسمية','Face value'),t('معلق','Pending'),t('متأخر نشط','Overdue active'),t('مستحق بالفترة','Due in period'),t('مكتمل / معفى','Completed / waived')];
    return <ReportShell ar={ar} title={t('العقود والالتزامات والتجديد','Contracts, obligations & renewal')} question={t('أي عقود تستحق التجديد وأي التزامات تتأخر؟','Which contracts are due for renewal and which obligations are overdue?')} period={report.period} range={report.range} onChange={report.change} onExport={exportCsv} exportDisabled={!data||report.loading} loading={report.loading} error={report.error} hasData={!!data}>
        <div className="mt-4 flex flex-wrap gap-3 print:hidden">
            <label className="grid gap-1 text-xs">{t('أساس التاريخ','Date basis')}<select className={field} value={basis} onChange={e=>setBasis(e.target.value)}><option value="portfolio">{t('كل العقود (الوضع الحالي)','All contracts (current portfolio)')}</option><option value="expiry">{t('انتهاء العقد','Contract expiry')}</option><option value="start">{t('بداية العقد','Contract start')}</option><option value="created">{t('إنشاء العقد','Contract creation')}</option><option value="obligation_due">{t('استحقاق الالتزام','Obligation due')}</option></select></label>
            <label className="grid gap-1 text-xs">{t('الحالة الحالية','Current status')}<select className={field} value={status} onChange={e=>setStatus(e.target.value)}><option value="">{t('الكل','All')}</option>{Object.entries(labels).map(([key,label])=><option key={key} value={key}>{label}</option>)}</select></label>
            <label className="grid gap-1 text-xs">{t('العملة','Currency')}<select className={field} value={currency} onChange={e=>setCurrency(e.target.value)}><option value="">{t('كل العملات دون جمع','All, separately')}</option>{currencies.map(c=><option key={c}>{c}</option>)}</select></label>
            <label className="grid gap-1 text-xs">{t('المورد','Supplier')}<select className={field} value={supplier} onChange={e=>setSupplier(e.target.value)}><option value="">{t('الكل','All')}</option>{suppliers.map(s=><option key={s.id} value={s.id}>{s.company_name||s.name}</option>)}</select></label>
        </div>
        <p className="mt-3 text-xs text-[var(--ac-text-muted)]">{basis==='portfolio'?t('كل العقود المطابقة للحالة والفلاتر بغض النظر عن تاريخ العقد. الفترة تؤثر فقط في عدد الالتزامات المستحقة خلالها. الوضع الحالي وليس تاريخياً؛ القيمة الاسمية ليست رصيداً مالياً.','All contracts matching status and filters regardless of dates. The period only affects obligations due within it. Current state, not historical; face value is not a financial liability balance.'):t('الفترة تحدد مجموعة العقود؛ الحالة والتأخير محسوبان اليوم، وليسا لقطة تاريخية. قيمة العقد الاسمية ليست دفعة أو رصيد التزام مالي.','The period selects a contract cohort; status and lateness are assessed today, not historical snapshots. Face value is not cash paid or outstanding financial liability.')}</p>
        {data&&<>
            <div className="mt-4 grid grid-cols-2 gap-2 md:grid-cols-4">
                {[[t('العقود','Contracts'),data.totals.contracts],[t('تجديد قريب أو منتهي','Renewal due or expired'),data.totals.renewal_due],[t('نشطة منتهية','Expired active'),data.totals.expired_active],[t('التزامات نشطة متأخرة','Overdue active obligations'),data.totals.overdue_active],[t('مستحقة بالفترة','Due in period'),data.totals.due_in_period],[t('مكتملة من المستحقة','Completed due'),data.totals.completed_due],[t('معفاة من المستحقة','Waived due'),data.totals.waived_due]].map(([label,value])=><div className={card} key={String(label)}><div className="text-xs text-[var(--ac-text-muted)]">{label}</div><strong className="mt-1 block text-xl tabular-nums">{value}</strong></div>)}
            </div>
            <div className={card+' mt-4 space-y-2 overflow-x-auto'}>
                <h2 className="font-semibold">{t('القيمة حسب العملة والحالة','Face values by currency and status')}</h2>
                {data.currencies.length===0?<p className="text-sm">{t('لا عقود مطابقة.','No matching contracts.')}</p>:<table className="w-full text-sm"><thead><tr className="text-start text-xs text-[var(--ac-text-muted)]">{[t('العملة','Currency'),t('الحالة','Status'),t('العدد','Count'),t('القيمة','Value')].map(h=><th key={h} className="p-2 text-start">{h}</th>)}</tr></thead><tbody>{data.currencies.map(r=><tr key={r.currency+r.status} className="border-t border-[var(--ac-line)]"><td className="p-2">{r.currency}</td><td className="p-2">{labels[r.status]??r.status}</td><td className="p-2">{r.count}</td><td className="p-2 tabular-nums">{money(r.value,r.currency)}</td></tr>)}</tbody></table>}
            </div>
            <div className={card+' mt-4 space-y-2 overflow-x-auto'}>
                <h2 className="font-semibold">{t('تفاصيل العقود','Contract details')}</h2>
                {data.truncated&&<p className="text-xs text-[var(--ac-text-muted)]">{t('أول 500 عقد حسب الانتهاء؛ CSV يشمل كل النتائج المفلترة.','First 500 contracts by expiry; CSV includes all filtered results.')}</p>}
                <table className="w-full min-w-[950px] text-sm"><thead><tr className="text-xs text-[var(--ac-text-muted)]">{detail.map(h=><th key={h} className="p-2 text-start">{h}</th>)}</tr></thead><tbody>{data.rows.map(r=><tr key={r.id} className="border-t border-[var(--ac-line)]"><td className="p-2"><Link className="text-[var(--ac-accent)] font-semibold" href={'/app/purchases/contracts?contract='+r.id}>{r.number}</Link><p className="text-xs">{r.title}</p>{r.tender_linked&&<span className="text-xs text-[var(--ac-text-muted)]">{t('من مناقصة','From tender')}</span>}</td><td className="p-2">{r.supplier}</td><td className="p-2">{labels[r.status]??r.status}{r.renewal_due&&<p className="text-xs text-amber-600">{r.expired_active?t('منتهي','Expired'):t('تجديد قريب','Renewal due')}</p>}</td><td className="p-2 whitespace-nowrap">{r.starts_on}<br/> {r.ends_on}</td><td className="p-2">{money(r.value,r.currency)}</td><td className="p-2">{r.pending}</td><td className="p-2">{r.overdue_active}</td><td className="p-2">{r.due_in_period}</td><td className="p-2">{r.completed_due} / {r.waived_due}</td></tr>)}</tbody></table>
                {!data.rows.length&&<p className="p-2 text-sm">{t('لا نتائج ضمن الفلاتر.','No results for these filters.')}</p>}
            </div>
        </>}
    </ReportShell>;
}
