import { apiRequest } from '@/lib/http';
import { apiErrorText } from '@/pages/Finance/shared';
import { Link } from '@inertiajs/react';
import { useState } from 'react';

type Review = {id:number;number:string;direction:string;method:string;date:string;amount:number;status:string|null;eligible:boolean;linked:boolean;reference:string|null;notes:string|null;destination:string|null;settled_on:string|null};
type Pair = {receipt_id:number;number:string;date:string;amount:number;method:string;payments:{id:number;number:string;date:string;method:string}[]};
export type PhysicalCashData = {other_review?:{from:string;to:string;count:number;incoming:number;outgoing:number;fingerprint:string};pair_count:number;pairs:Pair[];excluded_cash_out:number;incoming:number;outgoing:number;net:number;staff_unspecified:number;net_if_staff_cash:number;confirmed_in:number;confirmed_out:number;endorsed_in:number;endorsed_out:number;returned_in:number;returned_out:number;unreviewed_in:number;unreviewed_out:number;review_count:number;review_total?:number;review_rows:Review[]};

export function PhysicalCash({data,ar,amount,canManage,from,to,today,onSaved}:{data:PhysicalCashData;ar:boolean;amount:(n:number)=>string;canManage:boolean;from:string;to:string;today:string;onSaved:()=>void}) {
    const t=(a:string,e:string)=>ar?a:e;
    const [staffCash,setStaffCash]=useState(true);
    const [opening,setOpening]=useState('');
    const [actual,setActual]=useState('');
    const [edit,setEdit]=useState<Review|null>(null);
    const [pair,setPair]=useState<{receipt:Pair;payment:Pair['payments'][number]}|null>(null);
    const [destination,setDestination]=useState('noncash');
    const [date,setDate]=useState('');
    const [notes,setNotes]=useState('');
    const [confirm,setConfirm]=useState(false);
    const [busy,setBusy]=useState(false);
    const [error,setError]=useState('');
    const [bulk,setBulk]=useState(false);
    const [bulkNote,setBulkNote]=useState('');
    const [bulkConfirm,setBulkConfirm]=useState(false);
    const [bulkMessage,setBulkMessage]=useState('');
    const review=data.other_review;
    const saveBulk=async()=>{
        if(!review||!bulkConfirm||!bulkNote.trim()||busy)return;
        setBusy(true);setError('');
        try{
            await apiRequest('/api/reports/cash-box/physical-other-batch',{method:'POST',body:JSON.stringify({from:review.from,to:review.to,fingerprint:review.fingerprint,notes:bulkNote.trim(),confirmed:true})});
            setBulk(false);setBulkMessage(t('تم حفظ التصنيف مع سجل تدقيق دون تغيير السندات.','Classification saved with audit history; vouchers unchanged.'));onSaved();
        }catch(e){setError(apiErrorText(e));}finally{setBusy(false);}
    };
    const net=staffCash?data.net_if_staff_cash:data.net;
    const projected=opening.trim()!==''&&Number.isFinite(Number(opening))?Number(opening)+net:null;
    const outgoing=data.outgoing+(staffCash?data.staff_unspecified:0);
    const field='mt-1 w-full min-w-0 rounded-lg border border-[var(--ac-line)] bg-[var(--ac-bg)] p-2 text-sm';
    const button='rounded-lg border border-[var(--ac-line)] px-3 py-2 text-xs font-semibold disabled:opacity-40';
    const save=async()=>{
        if(!edit||!confirm||busy)return;
        setBusy(true);setError('');
        try {
            await apiRequest('/api/reports/cash-box/physical/'+edit.id,{method:'POST',body:JSON.stringify({destination,settled_on:destination==='unclassified'?null:date,notes,confirmed:true})});
            setEdit(null);onSaved();
        }catch(e){setError(apiErrorText(e));}finally{setBusy(false);}
    };
    const savePair=async()=>{
        if(!pair||!confirm||busy)return;
        setBusy(true);setError('');
        try{
            await apiRequest('/api/reports/cash-box/physical-pair',{method:'POST',body:JSON.stringify({receipt_id:pair.receipt.receipt_id,payment_id:pair.payment.id,confirmed:true})});
            setPair(null);onSaved();
        }catch(e){setError(apiErrorText(e));}finally{setBusy(false);}
    };
    return <section className="mt-4 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4">
        <h2 className="font-bold text-[var(--ac-text)]">{t('مطابقة النقد الفعلي','Physical cash reconciliation')}</h2>
        <p className="mt-1 text-xs text-[var(--ac-text-muted)]">{from} — {to} · {t('نستبعد الشيكات المجيّرة والمعلقة والمرتجعة و«أخرى» والبنوك. لا تدخل قيمة شيك أو أخرى إلا إذا أكدت أن النقد تحرك فعلياً ولم يسجل مرة أخرى.','Endorsed, pending and returned cheques, Other and bank methods are excluded. Cheque/Other counts only after confirming actual cash moved and was not recorded elsewhere.')}</p>
        <label className="mt-3 flex items-start gap-2 text-xs"><input type="checkbox" checked={staffCash} onChange={e=>setStaffCash(e.target.checked)}/>{t('اعتبار دفعات وسلف الموظفين نقدية (طريقة الدفع غير مسجلة)','Treat staff payments and advances as cash (method unspecified)')} · <bdi>{amount(data.staff_unspecified)}</bdi></label>
        <div className="mt-3 grid grid-cols-2 gap-2 lg:grid-cols-3">{([[t('مقبوض نقدي','Cash received'),data.incoming],[t('مدفوع نقدي','Cash paid'),outgoing],[t('صافي النقد المقدّر للفترة','Estimated period cash net'),net]] as const).map(([label,v])=><div key={label} className="rounded-lg bg-[var(--ac-surface-soft)] p-3"><p className="text-xs">{label}</p><b dir="ltr" className="block text-lg tabular-nums">{amount(v)}</b></div>)}</div>
        <div className="mt-3 grid gap-2 sm:grid-cols-2"><label className="text-xs">{t('النقد الفعلي في بداية الفترة','Actual cash at period start')}<input className={field} type="number" step="0.01" value={opening} onChange={e=>setOpening(e.target.value)}/></label><label className="text-xs">{t('النقد الفعلي في نهاية الفترة','Actual cash at period end')}<input className={field} type="number" step="0.01" value={actual} onChange={e=>setActual(e.target.value)}/></label></div>
        {projected!==null&&<div className="mt-2 text-sm">{t('النقد المتوقع حسب الحركة المسجلة: ','Expected cash from recorded movements: ')}<bdi>{amount(projected)}</bdi>{actual.trim()!==''&&Number.isFinite(Number(actual))&&<p>{t('الفرق (المتوقع ناقص الفعلي): ','Difference (expected less actual): ')}<bdi className="font-bold">{amount(projected-Number(actual))}</bdi></p>}</div>}
        <p className="mt-1 text-xs">{t('هذه المقارنة تقديرية ولا تحفظ الرصيد الافتتاحي المدخل.','This reconciliation is an estimate; the entered opening balance is not saved.')}</p>
        {bulkMessage&&<p role="status" className="mt-3 text-sm text-emerald-600">{bulkMessage}</p>}
        {review&&review.count>0&&<div className="mt-4 rounded-xl border border-[var(--ac-line)] p-3">
            <h3 className="font-semibold">{t('تصحيح سندات «أخرى» القديمة','Correct legacy Other vouchers')} ({review.count})</h3>
            <p className="mt-1 text-xs">{t('غير مصنفة ضمن الفترة فقط. إذا تحققت أنها شيكات مجيّرة أو مقاصات أو تسويات غير نقدية، يمكنك اعتمادها دفعة واحدة. الأرصدة والقيود الأصلية لا تتغير.','Unclassified within this period only. If verified as endorsed cheques, offsets or noncash settlements, approve them together. Original balances and journal entries remain unchanged.')}</p>
            <p className="mt-2 text-sm">{t('وارد','In')}: <bdi>{amount(review.incoming)}</bdi> · {t('صادر','Out')}: <bdi>{amount(review.outgoing)}</bdi></p>
            {canManage&&<button className={button+' mt-2'} type="button" onClick={()=>{setBulk(true);setBulkNote('');setBulkConfirm(false);setError('');}}>{t('اعتماد غير نقدي لكل هذه السندات','Confirm all these as noncash')}</button>}
        </div>}
        {bulk&&review&&<div className="fixed inset-0 z-[100] flex items-center justify-center bg-black/50 p-3"><form className="max-w-md w-full space-y-3 rounded-xl bg-[var(--ac-surface)] p-4" onSubmit={e=>{e.preventDefault();void saveBulk();}}>
            <h3 className="font-bold">{t('تأكيد التصنيف الجماعي','Confirm batch classification')} · {review.count}</h3>
            <p className="text-sm">{review.from} — {review.to} · {t('وارد','In')} <bdi>{amount(review.incoming)}</bdi> · {t('صادر','Out')} <bdi>{amount(review.outgoing)}</bdi></p>
            <label className="block text-xs">{t('سبب التصحيح (سجل التدقيق)','Correction reason (audit log)')}<input required className={field} value={bulkNote} onChange={e=>setBulkNote(e.target.value)}/></label>
            <label className="flex gap-2 text-xs"><input type="checkbox" checked={bulkConfirm} onChange={e=>setBulkConfirm(e.target.checked)}/>{t('راجعت جميع السندات في الفترة وأؤكد عدم تحرك النقد. لن يتغير حساب أي طرف أو مصروف.','I verified all these vouchers are noncash. No party balance or expense will change.')}</label>
            {error&&<p role="alert" className="text-red-500 text-xs">{error}</p>}
            <div className="flex gap-2"><button className={button} disabled={busy||!bulkConfirm||!bulkNote.trim()} type="submit">{t('حفظ التصنيف','Save classification')}</button><button className={button} disabled={busy} type="button" onClick={()=>setBulk(false)}>{t('إلغاء','Cancel')}</button></div>
        </form></div>}
        <details className="mt-4 rounded-xl border border-[var(--ac-line)] p-3"><summary className="cursor-pointer text-sm font-semibold">{t('تفاصيل تصنيف الشيكات','Cheque classification details')}</summary><div className="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">{([[t('شيكات مجيّرة مرتبطة (لا تدخل النقد)','Linked endorsements (excluded)'),data.endorsed_in,data.endorsed_out],[t('شيكات مرتجعة / ملغاة','Returned / cancelled cheques'),data.returned_in,data.returned_out],[t('شيكات مصروفة وأخرى بحاجة تصنيف','Cleared cheques / Other awaiting classification'),data.unreviewed_in,data.unreviewed_out],[t('تحصيل / صرف نقدي مؤكد من شيكات وأخرى','Confirmed cash from cheques / Other'),data.confirmed_in,data.confirmed_out]] as const).map(([label,i,o])=><div key={label} className="rounded-lg border border-[var(--ac-line)] p-2 text-xs"><b>{label}</b><p>{t('وارد','In')}: <bdi>{amount(i)}</bdi></p><p>{t('صادر','Out')}: <bdi>{amount(o)}</bdi></p></div>)}</div>
        <div className="mt-3 rounded-lg border border-[var(--ac-line)] p-3 text-sm">{t('سندات موردين مسجلة نقداً وتأكد أنها شيكات مجيّرة — مستبعدة من المدفوعات النقدية: ','Confirmed cash-coded supplier payments actually endorsed — excluded from cash paid: ')}<bdi className="font-bold">{amount(data.excluded_cash_out)}</bdi></div></details>
        <details className="mt-3 rounded-xl border border-[var(--ac-line)] p-3"><summary className="cursor-pointer font-semibold text-sm">{t('مطابقات محتملة بين شيكات العملاء ودفعات الموردين','Possible customer cheque / supplier payment matches')} ({data.pair_count})</summary><p className="mt-2 text-xs">{t('المبلغ المتساوي والتاريخ لا يثبتان أنه نفس الشيك. افتح السندين وتأكد قبل الربط. يظهر السند الصادر سواء سجل نقداً أو شيكاً أو أخرى.','Equal amounts and dates do not prove an endorsement. Verify both records before linking. Cash, cheque and Other payments are shown.')}</p>
            {data.pairs.map(r=><div key={r.receipt_id} className="mt-2 rounded-lg border border-[var(--ac-line)] p-2 text-xs"><p><Link className="underline text-[var(--ac-accent)]" href={'/app/receipts/'+r.receipt_id}>{r.number}</Link> · {r.date} · {r.method} · <bdi>{amount(r.amount)}</bdi></p>{r.payments.map(p=><div key={p.id} className="mt-1 flex flex-wrap justify-between gap-2"><Link className="underline text-[var(--ac-accent)]" href={'/app/payments/'+p.id}>{p.number} · {p.date} · {p.method}</Link>{canManage&&<button className={button} onClick={()=>{setPair({receipt:r,payment:p});setConfirm(false);setError('');}}>{t('ربط بعد التحقق','Confirm link')}</button>}</div>)}</div>)}
        </details>
        {pair&&<div className="fixed inset-0 z-[100] flex items-center justify-center bg-black/50 p-3"><form className="max-w-md w-full space-y-3 rounded-xl bg-[var(--ac-surface)] p-4" onSubmit={e=>{e.preventDefault();void savePair();}}><h3 className="font-bold">{t('تأكيد تجيير نفس الشيك','Confirm same cheque endorsement')}</h3><p>{pair.receipt.number} → {pair.payment.number} · <bdi>{amount(pair.receipt.amount)}</bdi></p><label className="flex gap-2 text-xs"><input type="checkbox" checked={confirm} onChange={e=>setConfirm(e.target.checked)}/>{t('أؤكد أنه نفس الشيك ولم يتحرك نقد فعلي. لن يتغير رصيد العميل أو المورد.','I confirm this is the same cheque and no physical cash moved. Party balances will not change.')}</label>{error&&<p className="text-red-500 text-xs">{error}</p>}<div className="flex gap-2"><button className={button} disabled={busy||!confirm} type="submit">{t('تأكيد الربط','Confirm link')}</button><button className={button} disabled={busy} type="button" onClick={()=>setPair(null)}>{t('إلغاء','Cancel')}</button></div></form></div>}
        <details className="mt-3 rounded-xl border border-[var(--ac-line)] p-3"><summary className="cursor-pointer font-semibold text-sm">{t('مراجعة وتصنيف الشيكات وأخرى','Review cheques and Other')} ({data.review_count})</summary><p className="mt-2 text-xs">{t('أخرى غير نقدية افتراضياً. لا تعتبر شيكاً مجيراً أو مبلغاً محصلاً نقداً إلا بعد التحقق من السند. اختيار غير نقدي لا يغير حساب العميل أو المورد.','Other is noncash by default. Verify the record before classifying a cheque as cash. A noncash classification does not change customer or supplier balances.')}</p>
            {data.review_rows.map(r=><div key={r.id} className="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[var(--ac-line)] p-2 text-xs"><div><Link className="underline text-[var(--ac-accent)]" href={'/app/'+(r.direction==='incoming'?'receipts/':'payments/')+r.id}>{r.number}</Link> · {r.date} · {r.method==='other'?t('أخرى','Other'):t('شيك','Cheque')} · {r.direction==='incoming'?t('وارد','In'):t('صادر','Out')} · <bdi>{amount(r.amount)}</bdi><p>{r.reference} {r.notes}</p><p>{r.linked?t('مجيّر — مستبعد','Endorsed — excluded'):r.destination==='cash'?t('نقدي مؤكد','Confirmed cash'):r.destination==='noncash'?t('غير نقدي مؤكد','Confirmed noncash'):t('غير مصنف','Unclassified')} {r.settled_on}</p></div>{canManage&&(r.eligible||r.destination)&&<button className={button} onClick={()=>{setEdit(r);setDestination(r.destination??'noncash');setDate(r.settled_on??r.date);setNotes('');setConfirm(false);setError('');}}>{t('تصنيف','Classify')}</button>}</div>)}
            {(data.review_total??data.review_count)>data.review_rows.length&&<p className="text-xs">{t('أول 100 سجل؛ تظهر السجلات غير المصنفة أولاً.','First 100 records; unclassified records appear first.')}</p>}
        </details>
        {edit&&<div className="fixed inset-0 z-[100] flex items-center justify-center bg-black/50 p-3"><form className="max-w-md w-full space-y-3 rounded-xl bg-[var(--ac-surface)] p-4" onSubmit={e=>{e.preventDefault();void save();}}><h3 className="font-bold">{edit.number} · <bdi>{amount(edit.amount)}</bdi></h3><label className="block text-xs">{t('هل تحرك نقد فعلي؟','Did physical cash move?')}<select className={field} value={destination} onChange={e=>{setDestination(e.target.value);setConfirm(false);}}>{edit.eligible&&<><option value="noncash">{t('لا — تجيير / بنك / تسوية غير نقدية','No — endorsement / bank / noncash settlement')}</option><option value="cash">{t('نعم — نقد فعلي','Yes — actual cash')}</option></>}<option value="unclassified">{t('إلغاء التصنيف السابق','Remove previous classification')}</option></select></label>{destination!=='unclassified'&&<label className="block text-xs">{t('تاريخ التحصيل أو الدفع الفعلي','Actual settlement date')}<input className={field} required type="date" min={edit.date} max={today} value={date} onChange={e=>{setDate(e.target.value);setConfirm(false);}}/></label>}<label className="block text-xs">{t('ملاحظة','Note')}<input className={field} value={notes} onChange={e=>setNotes(e.target.value)}/></label><label className="flex items-start gap-2 text-xs"><input type="checkbox" checked={confirm} onChange={e=>setConfirm(e.target.checked)}/>{t('راجعت السند وأؤكد أن النقد إن وجد لم يسجل في حركة نقدية أخرى.','I reviewed the record and confirm any cash was not already recorded elsewhere.')}</label>{error&&<p role="alert" className="text-xs text-red-500">{error}</p>}<div className="flex gap-2"><button className={button} disabled={busy||!confirm} type="submit">{t('حفظ التصنيف','Save classification')}</button><button className={button} disabled={busy} type="button" onClick={()=>setEdit(null)}>{t('إلغاء','Cancel')}</button></div></form></div>}
    </section>;
}
