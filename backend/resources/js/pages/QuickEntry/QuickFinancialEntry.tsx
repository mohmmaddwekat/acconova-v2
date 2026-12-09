import { apiRequest } from '@/lib/http';
import { apiErrorText } from '@/pages/Finance/shared';
import type { FinanceLookups } from '@/pages/Finance/types';
import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

type Kind = 'partner' | 'savings' | 'tax';
type Partner = {id: number; name: string; paid: number; remaining: number};
type Savings = {id: number; name: string; currency: string; installment: string; payout_remaining: number};
type Form = {kind: Kind; target: string; movement: string; amount: string; date: string; method: string; reference: string; notes: string};
type CashResult = {id: number; number: string; status: string};
const panel = 'rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-3 sm:p-4';
const field = 'mt-1 w-full min-w-0 rounded-lg border border-[var(--ac-line)] bg-[var(--ac-bg)] p-2 text-sm text-[var(--ac-text)]';
const btn = 'rounded-lg border border-[var(--ac-line)] px-3 py-2 text-xs font-semibold disabled:opacity-50';
const primary = btn + ' bg-[var(--ac-accent-solid)] text-[var(--ac-accent-solid-text)]';

export function QuickFinancialEntry({ar,today,lookups,onSaved}: {ar:boolean; today:string; lookups:FinanceLookups; onSaved:()=>void}) {
    const t = (a:string,e:string) => ar?a:e;
    const perms=lookups.permissions;
    const canGroups=perms.cash_view&&perms.cash_pay&&perms.cash_receive;
    const canTax=perms.cash_view&&perms.cash_pay;
    const [form,setForm]=useState<Form|null>(null);
    const [partners,setPartners]=useState<Partner[]>([]);
    const [savings,setSavings]=useState<Savings[]>([]);
    const [loading,setLoading]=useState(false);
    const [loadError,setLoadError]=useState('');
    const [error,setError]=useState('');
    const [notice,setNotice]=useState('');
    const [confirmed,setConfirmed]=useState(false);
    const [busy,setBusy]=useState(false);
    const saving=useRef(false);
    const [draft,setDraft]=useState<CashResult|null>(null);
    const [duplicates,setDuplicates]=useState<{id:number;number:string;status:string;movement_date:string}[]>([]);
    const [acknowledged,setAcknowledged]=useState(false);
    const [version,setVersion]=useState(0);
    const [check,setCheck]=useState({number:'',bank:'',due:''});
    const kind=form?.kind;
    useEffect(()=>{
        if(kind!=='partner'&&kind!=='savings')return;
        const controller=new AbortController();
        setLoading(true);setLoadError('');
        const url=kind==='partner'?'/api/finance/partners?'+new URLSearchParams({from:today,to:today}):'/api/finance/savings-groups';
        apiRequest<{data:{partners?:Partner[];groups?:Savings[]}}>(url,{signal:controller.signal})
            .then(r=>{if(!controller.signal.aborted){if(kind==='partner')setPartners(r.data.partners??[]);else setSavings((r.data.groups??[]).filter(g=>g.currency===lookups.currency));}})
            .catch(e=>{if(!controller.signal.aborted)setLoadError(apiErrorText(e));})
            .finally(()=>{if(!controller.signal.aborted)setLoading(false);});
        return ()=>controller.abort();
    },[kind,today,version,lookups.currency]);
    if(!canGroups&&!canTax)return null;
    const open=(next:Kind)=>{
        if(saving.current||draft)return;
        setForm({kind:next,target:'',movement:next==='partner'?'profit_payment':next==='savings'?'contribution':'tax_payment',amount:'',date:today,method:'cash',reference:'',notes:''});
        setConfirmed(false);setAcknowledged(false);setDuplicates([]);setError('');setNotice('');setLoadError('');setCheck({number:'',bank:'',due:''});
    };
    const patch=(changes:Partial<Form>)=>{
        setForm(current=>current?{...current,...changes}:current);
        setConfirmed(false);setAcknowledged(false);setDuplicates([]);setError('');
    };
    const finish=(message:string)=>{
        setNotice(message);setDraft(null);setDuplicates([]);setAcknowledged(false);setConfirmed(false);setForm(current=>current?{...current,amount:'',reference:'',notes:''}:current);setVersion(v=>v+1);onSaved();
    };
    const obligations=lookups.government_obligations.filter(o=>['open','partial'].includes(o.status)&&Number(o.balance_due)>0&&o.currency===lookups.currency);
    const obligation=obligations.find(o=>String(o.id)===form?.target);
    const taxMethods=['cash','bank_transfer','check'].filter(m=>lookups.settings.payment_methods.includes(m));
    const methodValid=form?.kind!=='tax'||taxMethods.includes(form.method);
    const submit=async()=>{
        if(!form||!confirmed||saving.current||!methodValid)return;
        saving.current=true;setBusy(true);setError('');setNotice('');
        try{
            const amount=Number(form.amount);
            if(!Number.isFinite(amount)||amount<=0||!form.date||form.date>today)throw new Error(t('راجع المبلغ والتاريخ.','Check amount and date.'));
            if(form.kind==='partner'||form.kind==='savings'){
                if(!form.target)throw new Error(t('اختر الحساب أولاً.','Select an account first.'));
                const payload={kind:form.movement,amount,occurred_on:form.date,method:form.method,notes:form.notes||null,confirmed:true};
                const path=form.kind==='partner'?'/api/finance/partners/entries':'/api/finance/savings-groups/entries';
                await apiRequest(path,{method:'POST',body:JSON.stringify(form.kind==='partner'?{...payload,partner_id:Number(form.target),notes:[form.reference,form.notes].filter(Boolean).join(' · ')||null}:{...payload,group_id:Number(form.target),reference:form.reference||null})});
                finish(t('تم حفظ الحركة وتحديث الصندوق.','Movement saved; cash box updated.'));
                return;
            }
            if(form.target&&!obligation&&!draft)throw new Error(t('المستحق لم يعد مفتوحاً؛ حدّث القائمة.','Obligation no longer open; refresh.'));
            if(obligation&&amount>Number(obligation.balance_due)&&!draft)throw new Error(t('المبلغ أكبر من رصيد المستحق.','Amount exceeds outstanding balance.'));
            let existing=draft;
            if(!existing){
                if(form.method==='check'&&(!check.number||!check.due))throw new Error(t('أدخل رقم الشيك وتاريخ استحقاقه.','Enter cheque number and due date.'));
                const query=new URLSearchParams({direction:'outgoing',amount:String(amount),movement_date:form.date,method:form.method,reference:form.reference});
                const found=await apiRequest<{data:typeof duplicates}>('/api/finance/cash-movements/duplicate-check',{method:'POST',body:JSON.stringify(Object.fromEntries(query))});
                if(found.data.length&&!acknowledged){setDuplicates(found.data);setError(t('توجد سندات مشابهة. راجعها قبل الحفظ.','Review possible duplicates before saving.'));return;}
                const payload={direction:'outgoing',category:form.movement,government_obligation_id:form.target?Number(form.target):null,amount,currency:lookups.currency,movement_date:form.date,method:form.method,reference:form.reference||null,notes:form.notes||null,...(form.method==='check'?{check_number:check.number,check_bank:check.bank||null,check_due_date:check.due}:{})};
                const created=await apiRequest<{data:CashResult}>('/api/finance/cash-movements',{method:'POST',body:JSON.stringify(payload)});
                existing=created.data;setDraft(existing);
            }
            const posted=await apiRequest<{data:CashResult}>('/api/finance/cash-movements/'+existing.id+'/post',{method:'POST',body:JSON.stringify({acknowledge_duplicate:acknowledged})});
            if(posted.data.status==='posted'){finish(t('تم اعتماد سند الصرف ','Payment posted ')+posted.data.number);setCheck({number:'',bank:'',due:''});}
            else {setDraft(posted.data);setError(t('السند لم يعتمد بعد. راجع السند الأصلي.','Payment not posted; review the original record.'));}
        }catch(e){setError(apiErrorText(e));}
        finally{saving.current=false;setBusy(false);}
    };
    return <section className={panel}>
        <div className="flex flex-wrap items-center justify-between gap-2"><div><h2 className="font-bold text-[var(--ac-text)]">{t('إدخال مالي سريع','Quick financial entry')}</h2><p className="mt-1 text-xs text-[var(--ac-text-muted)]">{t('حركات الشركاء والجمعيات والضرائب تحفظ مباشرة في سجلاتها الأصلية، دون تسجيلها مجدداً في الجدول أدناه.','Partner, savings and tax movements save to their original records; do not enter them again below.')}</p></div></div>
        <div className="mt-3 flex flex-wrap gap-2">{canGroups&&<><button type="button" disabled={busy||!!draft} className={kind==='partner'?primary:btn} onClick={()=>open('partner')}>{t('أرباح الشركاء','Partner profits')}</button><button type="button" disabled={busy||!!draft} className={kind==='savings'?primary:btn} onClick={()=>open('savings')}>{t('الجمعيات المالية','Savings groups')}</button></>}{canTax&&<button type="button" disabled={busy||!!draft} className={kind==='tax'?primary:btn} onClick={()=>open('tax')}>{t('الضرائب والرسوم','Taxes & fees')}</button>}</div>
        {notice&&<p role="status" className="mt-3 text-sm text-emerald-600">{notice}</p>}
        {form&&<form className="mt-3 space-y-3 border-t border-[var(--ac-line)] pt-3" onSubmit={e=>{e.preventDefault();void submit();}}>
            <div className="flex flex-wrap items-center justify-between gap-2"><Link className="text-xs font-semibold text-[var(--ac-accent)] underline" href={kind==='partner'?'/app/finance/partners':kind==='savings'?'/app/finance/savings-groups':'/app/finance/taxes'}>{t('فتح السجل الأصلي / إضافة حساب','Open original records / add account')}</Link><button type="button" disabled={busy||!!draft} className={btn} onClick={()=>{setForm(null);setError('');}}>{t('إغلاق','Close')}</button></div>
            {loadError&&<p role="alert" className="text-xs text-red-500">{loadError} <button type="button" className="underline" onClick={()=>setVersion(v=>v+1)}>{t('إعادة المحاولة','Retry')}</button></p>}
            <fieldset disabled={busy||!!draft} className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                {kind==='partner'&&<label className="text-xs">{t('الشريك','Partner')}<select required className={field} value={form.target} onChange={e=>patch({target:e.target.value})}><option value="">{loading?t('جارٍ التحميل','Loading'):t('اختر الشريك','Select partner')}</option>{partners.map(p=><option key={p.id} value={p.id}>{p.name}</option>)}</select></label>}
                {kind==='savings'&&<label className="text-xs">{t('الجمعية','Savings group')}<select required className={field} value={form.target} onChange={e=>{const g=savings.find(v=>String(v.id)===e.target.value);patch({target:e.target.value,amount:g?String(form.movement==='payout'?g.payout_remaining:g.installment):''});}}><option value="">{loading?t('جارٍ التحميل','Loading'):t('اختر الجمعية','Select group')}</option>{savings.map(g=><option key={g.id} value={g.id}>{g.name}</option>)}</select></label>}
                {kind==='tax'&&<label className="text-xs">{t('المستحق الحكومي (اختياري)','Government obligation (optional)')}<select className={field} value={form.target} onChange={e=>{const o=obligations.find(v=>String(v.id)===e.target.value);patch({target:e.target.value,...(o?{amount:o.balance_due,movement:o.obligation_type==='government_fee'?'government_fee':'tax_payment'}:{})});}}><option value="">{t('دفعة مباشرة دون مستحق','Direct payment')}</option>{obligations.map(o=><option key={o.id} value={o.id}>{o.title} — {o.balance_due} {o.currency}</option>)}</select></label>}
                <label className="text-xs">{t('نوع الحركة','Movement')}<select className={field} value={form.movement} onChange={e=>{const g=savings.find(v=>String(v.id)===form.target);patch({movement:e.target.value,...(kind==='savings'&&g?{amount:String(e.target.value==='payout'?g.payout_remaining:g.installment)}:{})});}}>
                    {kind==='partner'?<><option value="profit_payment">{t('دفع أرباح','Profit payment')}</option><option value="draw">{t('مسحوبات الشريك','Partner drawing')}</option><option value="draw_return">{t('إعادة مسحوبات','Return drawings')}</option><option value="capital_deposit">{t('إيداع رأس مال','Capital deposit')}</option><option value="capital_return">{t('رد رأس مال','Capital return')}</option></>:kind==='savings'?<><option value="contribution">{t('قسط مدفوع','Paid contribution')}</option><option value="payout">{t('استلام الجمعية','Payout received')}</option></>:<><option value="tax_payment">{t('دفع ضريبة','Tax payment')}</option><option value="government_fee">{t('رسوم حكومية','Government fee')}</option></>}
                </select></label>
                <label className="text-xs">{t('المبلغ','Amount')} · {lookups.currency}<input type="number" required min="0.01" step="0.01" className={field} value={form.amount} onChange={e=>patch({amount:e.target.value})}/></label>
                <label className="text-xs">{t('تاريخ الحركة الفعلي','Actual movement date')}<input type="date" required max={today} className={field} value={form.date} onChange={e=>patch({date:e.target.value})}/></label>
                <label className="text-xs">{t('طريقة الدفع','Method')}<select required className={field} value={form.method} onChange={e=>patch({method:e.target.value})}>{(kind==='tax'?taxMethods:['cash','bank_transfer']).map(m=><option key={m} value={m}>{m==='cash'?t('نقداً','Cash'):m==='check'?t('شيك','Cheque'):t('حوالة بنكية','Bank transfer')}</option>)}</select></label>
                <label className="text-xs">{t('مرجع (اختياري)','Reference (optional)')}<input maxLength={120} className={field} value={form.reference} onChange={e=>patch({reference:e.target.value})}/></label>
                <label className="text-xs sm:col-span-2">{t('البيان / الملاحظات','Description / notes')}<input maxLength={1000} className={field} value={form.notes} onChange={e=>patch({notes:e.target.value})}/></label>
                {kind==='tax'&&form.method==='check'&&<><label className="text-xs">{t('رقم الشيك','Cheque number')}<input required className={field} value={check.number} onChange={e=>{setCheck({...check,number:e.target.value});setConfirmed(false);}}/></label><label className="text-xs">{t('البنك','Bank')}<input className={field} value={check.bank} onChange={e=>{setCheck({...check,bank:e.target.value});setConfirmed(false);}}/></label><label className="text-xs">{t('الاستحقاق','Due date')}<input required type="date" className={field} value={check.due} onChange={e=>{setCheck({...check,due:e.target.value});setConfirmed(false);}}/></label></>}
            </fieldset>
            {kind==='tax'&&!methodValid&&<p className="text-xs text-red-500">{t('اختر طريقة دفع مفعلة من القائمة.','Choose an enabled payment method.')}</p>}
            {duplicates.length>0&&<div className="space-y-1 text-xs"><p className="font-semibold">{t('سندات مشابهة','Similar payments')}</p>{duplicates.map(d=><Link key={d.id} href={'/app/payments/'+d.id} className="block underline text-[var(--ac-accent)]">{d.number} · {d.movement_date} · {d.status}</Link>)}</div>}
            {(duplicates.length>0||draft)&&<label className="flex items-center gap-2 text-xs"><input type="checkbox" checked={acknowledged} disabled={busy} onChange={e=>setAcknowledged(e.target.checked)}/>{t('راجعت السندات المشابهة وأؤكد أن الحركة مختلفة.','I reviewed similar records and confirm this is a separate payment.')}</label>}
            {draft&&<p className="text-xs">{t('تم إنشاء مسودة؛ لا تسجل دفعة جديدة. راجعها إذا تطلبت اعتماداً. ','Draft created; do not create another payment. Review approval if required. ')}<Link href={'/app/payments/'+draft.id} className="underline text-[var(--ac-accent)]">{draft.number}</Link></p>}
            {error&&<p role="alert" className="text-sm text-red-500">{error}</p>}
            <div className="flex flex-wrap items-center gap-3"><label className="flex items-center gap-2 text-xs"><input type="checkbox" checked={confirmed} disabled={busy} onChange={e=>setConfirmed(e.target.checked)}/>{t('أؤكد أن الحركة فعلية وغير مسجلة مسبقاً.','I confirm this actual movement was not previously recorded.')}</label><button type="submit" className={primary} disabled={busy||loading||!confirmed||!methodValid||(duplicates.length>0&&!acknowledged)}>{busy?t('جارٍ الحفظ','Saving'):draft?t('إعادة محاولة اعتماد السند','Retry posting'):t('حفظ الحركة','Save movement')}</button></div>
            {kind==='tax'&&<p className="text-xs text-[var(--ac-text-muted)]">{t('يُعتمد السند حسب صلاحيات واعتمادات النظام. الشيك المعلق لا يخصم من الصندوق النقدي حتى يصرف.','Posting follows existing approval rules. A pending cheque does not reduce the cash box until cleared.')}</p>}
        </form>}
    </section>;
}
