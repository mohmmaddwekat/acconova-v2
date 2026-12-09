import { AppShell } from '@/layouts/AppShell';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { formatAmount, periodRange } from '@/pages/Reports/periods';
import { Head, Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type GroupForm = {name: string; starts_on: string; ends_on: string; payout_on: string; installment: string; installments: string; expected_payout: string; notes: string};
type Group = Omit<GroupForm, 'payout_on' | 'notes' | 'installments'> & {id: number; payout_on: string | null; notes: string | null; installments: number; currency: string; paid: number; received: number; remaining: number; payout_remaining: number; position: number};
type EntryForm = {group_id: string; kind: string; amount: string; occurred_on: string; method: string; reference: string; notes: string};
type Entry = Omit<EntryForm, 'group_id' | 'reference' | 'notes'> & {id: number; group_id: number; currency: string; reference: string | null; notes: string | null};
type Data = {groups: Group[]; entries: {data: Entry[]; current_page: number; last_page: number; total: number}; currency: string; can_manage: boolean};
const panel = 'rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4';
const input = 'mt-1 w-full min-w-0 rounded-lg border border-[var(--ac-line)] bg-[var(--ac-bg)] p-2 text-sm';
const button = 'rounded-lg border border-[var(--ac-line)] px-3 py-2 text-xs font-semibold disabled:opacity-40';
const primary = button + ' bg-[var(--ac-accent-solid)] text-[var(--ac-accent-solid-text)]';
const today = () => periodRange('this_month').to;
const emptyGroup = (): GroupForm => ({name:'',starts_on:today(),ends_on:'',payout_on:'',installment:'',installments:'',expected_payout:'',notes:''});

export default function SavingsGroups() {
    const ar = useLocale() === 'ar';
    const t = (a: string, e: string) => ar ? a : e;
    const [data,setData] = useState<Data|null>(null);
    const [selected,setSelected] = useState('');
    const [page,setPage] = useState(1);
    const [version,setVersion] = useState(0);
    const [loading,setLoading] = useState(true);
    const [busy,setBusy] = useState(false);
    const [error,setError] = useState('');
    const [actionError,setActionError] = useState('');
    const [group,setGroup] = useState<(GroupForm & {id?: number})|null>(null);
    const [entry,setEntry] = useState<(EntryForm & {id?: number})|null>(null);
    const [confirmed,setConfirmed] = useState(false);
    const [cancel,setCancel] = useState<Entry|null>(null);
    const money = (value: number|string, currency = data?.currency ?? '') => formatAmount(Number(value)) + ' ' + currency;
    useEffect(() => {
        const controller = new AbortController();
        setLoading(true);setError('');
        const params = new URLSearchParams({page:String(page)});
        if(selected)params.set('group_id',selected);
        apiRequest<{data:Data}>('/api/finance/savings-groups?'+params,{signal:controller.signal})
            .then(r=>{if(!controller.signal.aborted)setData(r.data);})
            .catch(e=>{if(!controller.signal.aborted)setError(e instanceof Error?e.message:t('تعذر التحميل','Load failed'));})
            .finally(()=>{if(!controller.signal.aborted)setLoading(false);});
        return ()=>controller.abort();
    },[selected,page,version]);
    const close = () => {setGroup(null);setEntry(null);setCancel(null);setConfirmed(false);setActionError('');};
    const save = async (path:string,method:string,payload?:object) => {
        if(busy)return;
        setBusy(true);setActionError('');
        try {
            await apiRequest('/api/finance/savings-groups'+path,{method,...(payload?{body:JSON.stringify(payload)}:{})});
            close();setVersion(v=>v+1);setPage(1);
        }catch(e){setActionError(e instanceof Error?e.message:t('تعذر الحفظ','Save failed'));}
        finally{setBusy(false);}
    };
    const newEntry = (g:Group,kind:string) => {close();setEntry({group_id:String(g.id),kind,amount:kind==='contribution'?String(g.installment):String(g.payout_remaining||''),occurred_on:today(),method:'cash',reference:'',notes:''});};
    const field = (label:string,value:string,change:(v:string)=>void,type='text',required=true,extra: {min?:string;max?:string;step?:string}={})=><label className="block text-xs font-medium">{label}<input type={type} className={input} required={required} value={value} onChange={e=>change(e.target.value)} {...extra}/></label>;
    const groups = data?.groups??[];
    const chosen = groups.find(g=>String(g.id)===entry?.group_id);
    return <AppShell><Head title={t('الجمعيات المالية','Savings groups')}/><main dir={ar?'rtl':'ltr'} className="mx-auto min-h-screen max-w-[1500px] space-y-4 p-3 text-[var(--ac-text)] sm:p-6">
        <header className={panel}><div className="flex flex-wrap items-start justify-between gap-3"><div><h1 className="text-xl font-bold">{t('الجمعيات المالية','Savings groups')}</h1><p className="mt-2 text-sm text-[var(--ac-text-muted)]">{t('تابع الأقساط والاستلام الفعلي. الجمعية حركة تمويل وليست مصروفاً أو ربحاً تشغيلياً.','Track actual contributions and payouts. A savings group is financing, not operating expense or profit.')}</p></div>{data?.can_manage&&<button className={primary} onClick={()=>{close();setGroup(emptyGroup());}}>{t('+ جمعية جديدة','+ New savings group')}</button>}</div><div className="mt-3 flex flex-wrap gap-2"><Link className={button} href="/app/finance">{t('المالية','Finance')}</Link><Link className={button} href="/app/reports/cash-box">{t('صندوق النقدية','Cash box')}</Link></div></header>
        {error&&<p role="alert" className="text-sm text-red-500">{error}</p>}{loading&&<p role="status" className="text-sm">{t('جارٍ التحميل…','Loading…')}</p>}
        {data&&!loading&&<>
            {!groups.length&&<section className={panel}>{t('لا توجد جمعيات. أنشئ الجمعية أولاً ثم سجّل كل دفعة فعلية بتاريخها.','No groups yet. Create a group and record each actual payment by its date.')}</section>}
            <div className="grid gap-3 xl:grid-cols-2">{groups.map(g=><section key={g.id} className={panel}><div className="flex flex-wrap justify-between gap-2"><div><h2 className="font-bold">{g.name}</h2><p className="mt-1 text-xs text-[var(--ac-text-muted)]"><bdi>{g.starts_on} — {g.ends_on}</bdi> · {t('موعد الاستلام','Payout date')}: {g.payout_on??'—'}</p></div>{data.can_manage&&<button className={button} onClick={()=>{close();setGroup({id:g.id,name:g.name,starts_on:g.starts_on,ends_on:g.ends_on,payout_on:g.payout_on??'',installment:String(g.installment),installments:String(g.installments),expected_payout:String(g.expected_payout),notes:g.notes??''});}}>{t('تعديل','Edit')}</button>}</div>
                <p className="mt-3 text-sm">{t('القسط','Installment')}: <bdi>{money(g.installment,g.currency)}</bdi> × {g.installments}</p><div className="mt-3 grid grid-cols-2 gap-2">{([[t('المدفوع فعلياً','Actual paid'),g.paid],[t('الأقساط المتبقية','Remaining contributions'),g.remaining],[t('المستلم فعلياً','Actual received'),g.received],[t('باقي مبلغ الاستلام','Remaining payout'),g.payout_remaining]] as const).map(([label,v])=><div key={label} className="rounded-lg bg-[var(--ac-surface-soft)] p-3"><p className="text-xs">{label}</p><b dir="ltr" className="block tabular-nums">{money(v,g.currency)}</b></div>)}</div>
                <p className="mt-3 text-xs">{g.position>=0?t('صافي حق المصنع في الجمعية','Net receivable'):t('صافي التزام المصنع للجمعية','Net payable')}: <bdi className="font-bold">{money(Math.abs(g.position),g.currency)}</bdi></p>
                <div className="mt-3 flex flex-wrap gap-2">{data.can_manage&&g.currency===data.currency&&<><button className={primary} onClick={()=>newEntry(g,'contribution')}>{t('تسجيل قسط مدفوع','Record paid contribution')}</button><button className={button} onClick={()=>newEntry(g,'payout')}>{t('تسجيل استلام','Record payout')}</button></>}<button className={button} onClick={()=>{setSelected(String(g.id));setPage(1);}}>{t('كشف الجمعية','Statement')}</button></div></section>)}</div>
            <section className={panel}><div className="flex flex-wrap items-center justify-between gap-2"><h2 className="font-bold">{t('الحركات الفعلية','Actual movements')}</h2><select className={input+' max-w-xs'} value={selected} onChange={e=>{setSelected(e.target.value);setPage(1);}}><option value="">{t('كل الجمعيات','All groups')}</option>{groups.map(g=><option key={g.id} value={g.id}>{g.name}</option>)}</select></div>
                <div className="mt-3 overflow-x-auto"><table className="w-full min-w-[600px] text-xs"><thead className="bg-[var(--ac-surface-soft)]"><tr>{[t('التاريخ','Date'),t('الجمعية','Group'),t('الحركة','Movement'),t('المبلغ','Amount'),t('الطريقة / المرجع','Method / reference'),t('الإجراءات','Actions')].map(h=><th className="p-2 text-start" key={h}>{h}</th>)}</tr></thead><tbody>{data.entries.data.map(e=><tr key={e.id} className="border-b border-[var(--ac-line)]"><td className="p-2">{e.occurred_on}</td><td className="p-2">{groups.find(g=>g.id===e.group_id)?.name??e.group_id}</td><td className="p-2">{e.kind==='contribution'?t('قسط مدفوع','Paid contribution'):t('استلام','Payout')}</td><td dir="ltr" className="p-2 font-semibold">{e.kind==='contribution'?'−':'+'}{money(e.amount,e.currency)}</td><td className="p-2">{e.method==='cash'?t('نقداً','Cash'):t('حوالة','Transfer')} {e.reference}<p>{e.notes}</p></td><td className="p-2">{data.can_manage&&<div className="flex gap-1"><button className={button} onClick={()=>{close();setEntry({...e,group_id:String(e.group_id),amount:String(e.amount),reference:e.reference??'',notes:e.notes??''});}}>{t('تعديل','Edit')}</button><button className={button+' text-red-500'} onClick={()=>{close();setCancel(e);}}>{t('إلغاء','Void')}</button></div>}</td></tr>)}</tbody></table>{!data.entries.data.length&&<p className="p-4 text-sm">{t('لا توجد حركات مسجلة','No recorded movements')}</p>}</div>
                <div className="mt-3 flex items-center justify-between"><span className="text-xs">{data.entries.total} · {page}/{Math.max(1,data.entries.last_page)}</span><div className="flex gap-2"><button className={button} disabled={page<=1} onClick={()=>setPage(p=>p-1)}>{t('السابق','Previous')}</button><button className={button} disabled={page>=data.entries.last_page} onClick={()=>setPage(p=>p+1)}>{t('التالي','Next')}</button></div></div>
            </section>
        </>}
        {(group||entry||cancel)&&<div className="fixed inset-0 z-[100] flex items-center justify-center bg-black/50 p-3"><section role="dialog" aria-modal="true" className={panel+' max-h-[85dvh] w-full max-w-xl overflow-y-auto'}><div className="mb-4 flex justify-between gap-2"><h2 className="font-bold">{group?t('بيانات الجمعية','Group details'):entry?t('حركة مالية فعلية','Actual financial movement'):t('إلغاء الحركة','Void movement')}</h2><button disabled={busy} className={button} onClick={close}>{t('إغلاق','Close')}</button></div>
            {actionError&&<p role="alert" className="mb-3 text-sm text-red-500">{actionError}</p>}
            {group&&<form className="space-y-3" onSubmit={e=>{e.preventDefault();const {id,...payload}=group;void save(id?'/'+id:'',id?'PATCH':'POST',{...payload,payout_on:payload.payout_on||null});}}>
                {field(t('اسم الجمعية','Group name'),group.name,v=>setGroup({...group,name:v}))}
                <div className="grid grid-cols-2 gap-2">{field(t('تاريخ البداية','Start date'),group.starts_on,v=>setGroup({...group,starts_on:v}),'date')}{field(t('تاريخ النهاية','End date'),group.ends_on,v=>setGroup({...group,ends_on:v}),'date',true,{min:group.starts_on})}{field(t('موعد الاستلام المتوقع (اختياري)','Expected payout date (optional)'),group.payout_on,v=>setGroup({...group,payout_on:v}),'date',false,{min:group.starts_on,max:group.ends_on||undefined})}{field(t('قيمة القسط','Contribution amount'),group.installment,v=>setGroup({...group,installment:v}),'number',true,{min:'0.01',step:'0.01'})}{field(t('عدد الأقساط','Number of contributions'),group.installments,v=>setGroup({...group,installments:v}),'number',true,{min:'1',max:'600',step:'1'})}{field(t('قيمة الاستلام المتوقعة','Expected payout'),group.expected_payout,v=>setGroup({...group,expected_payout:v}),'number',true,{min:'0.01',step:'0.01'})}</div>
                {field(t('ملاحظات','Notes'),group.notes,v=>setGroup({...group,notes:v}),'text',false)}<p className="text-xs">{t('إنشاء الجمعية لا يغيّر الصندوق؛ فقط تسجيل دفعة فعلية يغيّره.','Creating the group does not affect cash; recording an actual movement does.')}</p><button disabled={busy} className={primary} type="submit">{t('حفظ الجمعية','Save group')}</button></form>}
            {entry&&<form className="space-y-3" onSubmit={e=>{e.preventDefault();const {id,...payload}=entry;void save('/entries'+(id?'/'+id:''),id?'PATCH':'POST',{...payload,reference:payload.reference||null,confirmed});}}>
                <p className="font-semibold">{chosen?.name}</p><label className="block text-xs">{t('نوع الحركة','Movement type')}<select className={input} value={entry.kind} onChange={e=>setEntry({...entry,kind:e.target.value})}><option value="contribution">{t('قسط مدفوع','Paid contribution')}</option><option value="payout">{t('مبلغ مستلم','Payout received')}</option></select></label>
                {field(t('المبلغ الفعلي','Actual amount'),entry.amount,v=>setEntry({...entry,amount:v}),'number',true,{min:'0.01',step:'0.01'})}{field(t('تاريخ الدفع أو الاستلام الفعلي','Actual movement date'),entry.occurred_on,v=>setEntry({...entry,occurred_on:v}),'date',true,{min:chosen?.starts_on,max:today()})}
                <label className="block text-xs">{t('طريقة الدفع','Method')}<select className={input} value={entry.method} onChange={e=>setEntry({...entry,method:e.target.value})}><option value="cash">{t('نقداً','Cash')}</option><option value="bank_transfer">{t('حوالة بنكية','Bank transfer')}</option></select></label>
                {field(t('المرجع (اختياري)','Reference (optional)'),entry.reference,v=>setEntry({...entry,reference:v}),'text',false)}{field(t('ملاحظات','Notes'),entry.notes,v=>setEntry({...entry,notes:v}),'text',false)}
                <p className="text-sm font-semibold">{entry.kind==='contribution'?t('سيُخصم من الصندوق: ','Cash out: '):t('سيُضاف إلى الصندوق: ','Cash in: ')}<bdi>{money(entry.amount||0,chosen?.currency)}</bdi></p><label className="flex items-start gap-2 text-xs"><input type="checkbox" checked={confirmed} onChange={e=>setConfirmed(e.target.checked)}/>{t('أؤكد أن الحركة فعلية ولم تُسجل مسبقاً في سند أو مصروف آخر.','I confirm this actual movement is not recorded in another receipt or expense.')}</label><button type="submit" disabled={busy||!confirmed} className={primary}>{t('حفظ الحركة','Save movement')}</button></form>}
            {cancel&&<div className="space-y-3"><p>{t('إلغاء الحركة يعكس أثرها في الصندوق والدفتر دون حذف سجلها.','Voiding reverses the cash and ledger impact without deleting history.')} <bdi>{money(cancel.amount,cancel.currency)}</bdi></p><button className={button+' text-red-500'} disabled={busy} onClick={()=>void save('/entries/'+cancel.id,'DELETE')}>{t('تأكيد الإلغاء','Confirm void')}</button></div>}
        </section></div>}
    </main></AppShell>;
}
