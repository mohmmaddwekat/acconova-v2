import { AppShell } from '@/layouts/AppShell';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { apiErrorText } from '@/pages/Finance/shared';
import { Head, Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Search, RotateCcw, ArrowDownLeft, ArrowUpRight } from 'lucide-react';

export type ReturnCheque = {id:number;number:string;direction:'incoming'|'outgoing';party_name:string|null;branch:string|null;amount:string;currency:string;movement_date:string;check_number:string|null;check_bank:string|null;check_due_date:string|null;check_status:string|null;returned_on:string|null;return_reason:string|null;endorsed_movement_id:number|null};
type Summary = {currency:string;direction:'incoming'|'outgoing';check_status:string|null;row_count:number|string;total:number|string};
type Result = {data:{data:ReturnCheque[];total:number;current_page:number;last_page:number};can_manage:boolean;can_report:boolean;summary:Summary[];currencies:string[];branches:string[];as_of:string};
const panel='rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4';
const field='w-full rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 py-2 text-sm';
const btn='rounded-xl border border-[var(--ac-line)] px-3 py-2 text-xs font-semibold disabled:opacity-40';
const primary=btn+' bg-[var(--ac-accent-solid)] text-[var(--ac-accent-solid-text)]';
export const chequeLabel=(c:ReturnCheque,ar:boolean)=>[c.check_number||c.number,c.party_name,c.amount+' '+c.currency,c.direction==='incoming'?(ar?'وارد':'Incoming'):(ar?'صادر':'Outgoing')].filter(Boolean).join(' · ');

export function ReturnedChequePicker({ar,value,label,onSelect,revision=0}:{ar:boolean;value:number|null;label:string;onSelect:(c:ReturnCheque|null)=>void;revision?:number}) {
    const [q,setQ]=useState('');
    const [options,setOptions]=useState<ReturnCheque[]>([]);
    const [error,setError]=useState('');
    const [loading,setLoading]=useState(false);
    useEffect(()=>{
        if(q.trim().length<1){setOptions([]);setError('');setLoading(false);return;}
        const controller=new AbortController();
        setLoading(true);setError('');
        const timer=window.setTimeout(()=>{
            apiRequest<Result>('/api/finance/returned-cheques?'+new URLSearchParams({status:'available',q:q.trim()}),{signal:controller.signal})
                .then(r=>{if(!controller.signal.aborted)setOptions(r.data.data);})
                .catch(e=>{if(!controller.signal.aborted)setError(apiErrorText(e));})
                .finally(()=>{if(!controller.signal.aborted)setLoading(false);});
        },250);
        return()=>{window.clearTimeout(timer);controller.abort();};
    },[q,revision]);
    return <div className="space-y-1">
        {value?<div className="flex flex-wrap items-center gap-1 text-xs"><b>{label||('#'+value)}</b><button type="button" className={btn} onClick={()=>{onSelect(null);setQ('');}}>{ar?'تغيير':'Change'}</button></div>:<>
            <input aria-label={ar?'بحث عن الشيك':'Search cheque'} className={field} value={q} onChange={e=>setQ(e.target.value)} placeholder={ar?'رقم الشيك أو اسم الطرف':'Cheque number or party'}/>
            {loading&&<p className="text-xs">{ar?'جارٍ البحث…':'Searching…'}</p>}{error&&<p className="text-xs text-red-500">{error}</p>}
            {q.trim().length>=1&&!loading&&!error&&<select aria-label={ar?'اختر السند':'Choose movement'} className={field} value="" onChange={e=>{const c=options.find(o=>o.id===Number(e.target.value));if(c)onSelect(c);}}><option value="">{options.length?(ar?'اختر الشيك الأصلي':'Select original cheque'):(ar?'لا توجد نتائج':'No matches')}</option>{options.map(c=><option key={c.id} value={c.id}>{chequeLabel(c,ar)}</option>)}</select>}
        </>}
    </div>;
}

export default function ReturnedCheques(){
    const ar=useLocale()==='ar',t=(a:string,e:string)=>ar?a:e;
    const [report,setReport]=useState(()=>new URLSearchParams(window.location.search).get('report')==='1');
    const [basis,setBasis]=useState('due'),[from,setFrom]=useState(''),[to,setTo]=useState(''),[currency,setCurrency]=useState(''),[branch,setBranch]=useState('');
    const [status,setStatus]=useState(()=>new URLSearchParams(window.location.search).get('report')==='1'?'all':'returned'),[direction,setDirection]=useState(''),[q,setQ]=useState(''),[page,setPage]=useState(1),[version,setVersion]=useState(0);
    const [result,setResult]=useState<Result|null>(null),[loading,setLoading]=useState(true),[error,setError]=useState('');
    const [selected,setSelected]=useState<ReturnCheque|null>(null),[date,setDate]=useState(''),[reason,setReason]=useState(''),[confirmed,setConfirmed]=useState(false),[busy,setBusy]=useState(false),[actionError,setActionError]=useState('');
    const localNow=new Date();
    const today=[localNow.getFullYear(),String(localNow.getMonth()+1).padStart(2,'0'),String(localNow.getDate()).padStart(2,'0')].join('-');
    const query = new URLSearchParams({status,direction,q,...(report?{report:'1',date_basis:basis,from,to,currency,branch}:{})});
    const invalidRange=Boolean(from&&to&&from>to);
    const money=(amount:string|number,code:string)=>new Intl.NumberFormat(ar?'ar':'en',{maximumFractionDigits:4}).format(Number(amount))+' '+code;
    useEffect(()=>{
        const controller=new AbortController();
        if(report&&invalidRange){setResult(null);setLoading(false);setError(t('الفترة غير صحيحة','Invalid date range'));return()=>controller.abort();}
        setLoading(true);setError('');
        const timer=window.setTimeout(()=>{
            apiRequest<Result>('/api/finance/returned-cheques?'+query.toString()+'&page='+page,{signal:controller.signal})
                .then(r=>{if(!controller.signal.aborted)setResult(r);}).catch(e=>{if(!controller.signal.aborted)setError(apiErrorText(e));}).finally(()=>{if(!controller.signal.aborted)setLoading(false);});
        },200);
        return()=>{window.clearTimeout(timer);controller.abort();};
    },[status,direction,q,page,version,report,basis,from,to,currency,branch]);
    const open=(c:ReturnCheque)=>{setSelected(c);setDate(today);setReason('');setConfirmed(false);setActionError('');};
    const save=async()=>{
        if(!selected||!confirmed||!reason.trim()||busy)return;
        setBusy(true);setActionError('');
        try{await apiRequest('/api/finance/returned-cheques',{method:'POST',body:JSON.stringify({movement_id:selected.id,date,reason,confirmed:true})});setSelected(null);setStatus('returned');setPage(1);setVersion(v=>v+1);}
        catch(e){setActionError(apiErrorText(e));}finally{setBusy(false);}
    };
    const label=(s:string|null)=>s==='bounced'?t('راجع','Returned'):s==='cleared'?t('مصروف','Cleared'):s==='cancelled'?t('ملغى','Cancelled'):s==='pending'?t('معلق','Pending'):t('غير محدد','Unknown');
    return <AppShell><Head title={report?t('كشف الشيكات والاستحقاقات','Cheque register and maturities'):t('الشيكات الراجعة','Returned cheques')}/><main dir={ar?'rtl':'ltr'} className="mx-auto max-w-[1500px] space-y-4 p-3 text-[var(--ac-text)] sm:p-6">
        <header className={panel}><div className="flex flex-wrap justify-between gap-3"><div><h1 className="text-xl font-bold">{report?t('كشف الشيكات والاستحقاقات','Cheque register and maturities'):t('الشيكات الراجعة','Returned cheques')}</h1><p className="mt-2 text-sm text-[var(--ac-text-muted)]">{report?t('الحالة الحالية لكل سند شيك، مفصولة حسب العملة والاتجاه؛ ليست نقداً فعلياً.','Current status of each cheque movement, separated by currency and direction; not actual cash.'):t('سجل رجوع الشيك من السند الأصلي، دون تكرار المقبوضات أو المدفوعات.','Return the original cheque without duplicating receipts or payments.')}</p></div><div className="flex flex-wrap gap-2"><Link className={btn} href="/app/finance">{t('المالية','Finance')}</Link><Link className={btn} href="/app/quick-entry">{t('الإدخال السريع','Quick entry')}</Link><Link className={btn} href="/app/reports/cash-box">{t('الصندوق','Cash box')}</Link>{(result?.can_report||report)&&<button className={btn} type="button" onClick={()=>{setReport(v=>!v);setStatus(report?'returned':'all');setPage(1);}}>{report?t('العودة إلى تسجيل الرجوع','Back to cheque returns'):t('كشف الشيكات','Cheque register')}</button>}</div></div></header>
        <section className={panel}>
            <div className="flex flex-wrap gap-2">{(report?[['all',t('الكل','All')],['pending',t('معلقة','Pending')],['overdue',t('متأخرة اليوم','Overdue today')],['cleared',t('مصروفة','Cleared')],['returned',t('راجعة','Returned')],['cancelled',t('ملغاة','Cancelled')],['unknown',t('غير محددة','Unknown')]]:[['returned',t('الراجعة','Returned')],['available',t('تسجيل رجوع شيك','Record return')],['all',t('كل الشيكات','All cheques')]]).map(([v,l])=><button key={v} type="button" aria-pressed={status===v} className={status===v?primary:btn} onClick={()=>{setStatus(v);setPage(1);}}>{l}</button>)}</div>
            <div className="mt-4 grid gap-2 sm:grid-cols-2"><label className="relative"><Search className="absolute end-3 top-3 text-[var(--ac-text-muted)]" size={16}/><input className={field+' pe-10'} value={q} onChange={e=>{setQ(e.target.value);setPage(1);}} placeholder={t('بحث برقم الشيك أو الطرف أو البنك','Search cheque, party or bank')}/></label><select className={field} value={direction} onChange={e=>{setDirection(e.target.value);setPage(1);}}><option value="">{t('وارد وصادر','Incoming and outgoing')}</option><option value="incoming">{t('وارد من العملاء','Incoming from customers')}</option><option value="outgoing">{t('صادر للموردين','Outgoing to suppliers')}</option></select></div>
            {report&&<div className="mt-3 space-y-3">
                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
                    <label className="text-xs">{t('تصفية حسب تاريخ','Date basis')}<select className={field} value={basis} onChange={e=>{setBasis(e.target.value);setPage(1);}}><option value="due">{t('الاستحقاق','Maturity')}</option><option value="movement">{t('السند','Movement')}</option><option value="returned">{t('الرجوع','Return')}</option></select></label>
                    <label className="text-xs">{t('من','From')}<input type="date" className={field} value={from} onChange={e=>{setFrom(e.target.value);setPage(1);}}/></label>
                    <label className="text-xs">{t('إلى','To')}<input type="date" className={field} min={from||undefined} value={to} onChange={e=>{setTo(e.target.value);setPage(1);}}/></label>
                    <label className="text-xs">{t('العملة','Currency')}<select className={field} value={currency} onChange={e=>{setCurrency(e.target.value);setPage(1);}}><option value="">{t('كل العملات (منفصلة)','All currencies (separate)')}</option>{result?.currencies.map(c=><option key={c} value={c}>{c}</option>)}</select></label>
                    <label className="text-xs">{t('الفرع المسجل','Recorded branch')}<select className={field} value={branch} onChange={e=>{setBranch(e.target.value);setPage(1);}}><option value="">{t('كل الفروع','All branches')}</option>{result?.branches.map(b=><option key={b} value={b}>{b}</option>)}</select></label>
                </div>
                <p className="text-xs text-[var(--ac-text-muted)]">{t('التواريخ شاملة؛ عند تحديد فترة تُستبعد السندات بلا تاريخ من النوع المحدد. حالة الشيك هي حالته الحالية وليست حالة تاريخية.','Dates are inclusive; records without the selected date are excluded when a range is set. Status is current, not historical.')}</p>
                {result?.can_report&&!loading&&!error&&<div className="flex flex-wrap gap-2 print:hidden"><a className={primary} href={'/api/finance/returned-cheques?'+query.toString()+'&format=csv&lang='+(ar?'ar':'en')}>{t('تصدير جميع النتائج CSV','Export all filtered rows CSV')}</a><button className={btn} type="button" onClick={()=>window.print()}>{t('طباعة الصفحة الحالية والملخص','Print current page and summary')}</button></div>}
                {!loading&&!error&&result&&<div className="overflow-x-auto"><h2 className="mb-2 font-semibold">{t('ملخص كل النتائج المطابقة','Summary of all filtered rows')}</h2><table className="w-full text-sm"><thead><tr>{[t('العملة','Currency'),t('الاتجاه','Direction'),t('الحالة الحالية','Current status'),t('عدد السندات','Movement count'),t('مجموع القيمة الاسمية','Face value total')].map(h=><th key={h} className="p-2 text-start">{h}</th>)}</tr></thead><tbody>{result.summary.map(s=><tr className="border-t border-[var(--ac-line)]" key={[s.currency,s.direction,s.check_status].join('|')}><td className="p-2">{s.currency}</td><td className="p-2">{s.direction==='incoming'?t('وارد','Incoming'):t('صادر','Outgoing')}</td><td className="p-2">{label(s.check_status)}</td><td className="p-2">{s.row_count}</td><td className="p-2 font-semibold"><bdi>{money(s.total,s.currency)}</bdi></td></tr>)}</tbody></table><p className="mt-2 text-xs text-[var(--ac-text-muted)]">{t('الشيك المجيّر قد يظهر في سندين (قبض ودفع)، لا تجمع الاتجاهين كرصيد نقدي.','Endorsed cheques may appear in both a receipt and a payment; do not combine directions as a cash balance.')} {t('الحالة في','Status as of')} {result.as_of}</p></div>}
            </div>}
            {loading?<p className="p-4 text-sm">{t('جارٍ التحميل…','Loading…')}</p>:error?<p role="alert" className="p-4 text-sm text-red-500">{error}</p>:<><div className="mt-4 overflow-x-auto"><table className="w-full min-w-[760px] text-xs sm:text-sm"><thead className="bg-[var(--ac-surface-soft)]"><tr>{[t('الشيك / السند','Cheque / movement'),t('الطرف','Party'),t('المبلغ','Amount'),t('تاريخ السند / الاستحقاق','Movement / maturity date'),t('الحالة / تاريخ الرجوع','Status / return date'),t('الإجراء','Action')].map(h=><th key={h} className="p-3 text-start">{h}</th>)}</tr></thead><tbody>{result?.data.data.map(c=><tr key={c.id} className="border-b border-[var(--ac-line)]"><td className="p-3"><Link className="font-semibold text-[var(--ac-accent)]" href={'/app/'+(c.direction==='incoming'?'receipts/':'payments/')+c.id}>{c.check_number||c.number}</Link><p>{c.number} · {c.check_bank}</p></td><td className="p-3">{c.party_name||'—'}{report&&c.branch&&<p className="text-xs">{c.branch}</p>}<span className="mt-1 flex items-center gap-1 text-xs text-[var(--ac-text-muted)]">{c.direction==='incoming'?<ArrowDownLeft size={14}/>:<ArrowUpRight size={14}/>} {c.direction==='incoming'?t('وارد','Incoming'):t('صادر','Outgoing')}</span></td><td className="p-3 font-semibold"><bdi>{money(c.amount,c.currency)}</bdi></td><td className="p-3">{c.movement_date}<p className="text-xs text-[var(--ac-text-muted)]">{t('الاستحقاق','Due')}: {c.check_due_date??'—'}</p>{c.endorsed_movement_id&&<p className="text-xs">{t('مجيّر من سند','Endorsed from')} #{c.endorsed_movement_id}</p>}</td><td className="p-3"><span className={c.check_status==='bounced'?'text-red-500 font-semibold':''}>{label(c.check_status)}</span><p>{c.returned_on??'—'}</p><p className="max-w-xs break-words">{c.return_reason}</p></td><td className="p-3">{result?.can_manage&&!['bounced','cancelled'].includes(c.check_status??'')&&<button type="button" className={btn+' inline-flex items-center gap-1 text-red-500'} onClick={()=>open(c)}><RotateCcw size={14}/>{t('تسجيل رجوع','Record return')}</button>}</td></tr>)}</tbody></table>{!result?.data.data.length&&<p className="p-6 text-center text-sm text-[var(--ac-text-muted)]">{t('لا توجد شيكات مطابقة','No matching cheques')}</p>}</div><div className="mt-3 flex justify-between gap-2 text-xs"><span>{t('إجمالي النتائج','Total rows')}: {result?.data.total??0} · {t('صفحة','Page')} {page}/{result?.data.last_page??1}</span><div className="flex gap-2"><button className={btn} disabled={page<=1} onClick={()=>setPage(p=>p-1)}>{t('السابق','Previous')}</button><button className={btn} disabled={page>=(result?.data.last_page??1)} onClick={()=>setPage(p=>p+1)}>{t('التالي','Next')}</button></div></div></>}
        </section>
        <p className="text-xs text-[var(--ac-text-muted)]">{t('التاريخ للتوثيق؛ التقارير الحالية تستبعد الشيك الراجع من تاريخ السند الأصلي. الشيكات المجيّرة المرتبطة صراحةً تعالج معاً. الشيكات القديمة المسجلة كأخرى تحتاج مراجعة سنداتها أولاً.','Return date is recorded for audit; current reports exclude returned cheques from the original date. Explicitly endorsed cheques are processed together. Legacy Other records require source review.')}</p>
        {selected&&<div className="fixed inset-0 z-[100] grid place-items-center bg-black/50 p-3"><form role="dialog" aria-modal="true" className={panel+' w-full max-w-lg max-h-[85dvh] overflow-y-auto space-y-3'} onSubmit={e=>{e.preventDefault();void save();}}><h2 className="font-bold">{t('تأكيد رجوع الشيك','Confirm cheque return')}</h2><p className="text-sm">{chequeLabel(selected,ar)}</p><p className="text-sm">{selected.direction==='incoming'?t('يُلغى أثر القبض ويعود المبلغ المستحق على العميل.','Receipt effect is removed and customer debt restored.'):t('يُلغى أثر الدفع ويعود المبلغ المستحق للمورد.','Payment effect is removed and supplier debt restored.')}</p><p className="text-xs">{t('إذا كان الشيك مجيّراً برابط صريح، يعالج السندان معاً. لا يوجد سند نقدي جديد.','If explicitly endorsed, both linked movements are returned. No new cash voucher is created.')}</p><label className="block text-xs">{t('تاريخ الرجوع','Return date')}<input className={field} type="date" value={date} min={selected.movement_date} max={today} required onChange={e=>{setDate(e.target.value);setConfirmed(false);}}/></label><label className="block text-xs">{t('سبب الرجوع','Return reason')}<textarea className={field} value={reason} maxLength={1000} required onChange={e=>{setReason(e.target.value);setConfirmed(false);}}/></label><label className="flex gap-2 text-xs"><input type="checkbox" checked={confirmed} onChange={e=>setConfirmed(e.target.checked)}/>{t('أؤكد أن الشيك راجع فعلاً وأن الطرفين المرتبطين لم يسددا بهذه الورقة.','I confirm the cheque returned and any linked sides were not settled by it.')}</label>{actionError&&<p role="alert" className="text-sm text-red-500">{actionError}</p>}<div className="flex gap-2"><button type="submit" className={primary} disabled={busy||!confirmed||!reason.trim()}>{t('حفظ الرجوع','Save return')}</button><button type="button" className={btn} disabled={busy} onClick={()=>setSelected(null)}>{t('إلغاء','Cancel')}</button></div></form></div>}
    </main></AppShell>;
}
