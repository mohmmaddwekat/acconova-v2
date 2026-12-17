import { Head, Link, usePage } from '@inertiajs/react';
import type { AppPageProps } from '@/types/app';
import { useEffect, useState, type FormEvent } from 'react';
import { AppShell } from '@/layouts/AppShell';
import { useLocale } from '@/lib/i18n';
import { apiRequest } from '@/lib/http';
import { ProposalForm, type PortalTender, type Proposal, type TenderItem } from './SupplierTender';

type Weights = { price: number; technical: number; delivery: number; warranty: number };
type Scores = Omit<Weights,'price'>;
type Offer = { id: number; supplier_name: string; supplier_id: number; submitted_at: string|null; proposal: Proposal|null; scores: Scores|null; total: string|null; weighted_score: number|null };
type Tender = PortalTender & { id:number; requisition_id:number|null; budget:string|null; status:string; sealed:boolean; can_close:boolean; weights:Weights; offers:Offer[]; winning_invitation_id:number|null; purchase_order_id:number|null; award_reason:string|null };
type Requisition = {id:number;number:string;description:string;quantity:string;product_id:number|null;note:string|null;expected_unit_cost:string|null};
type Data = { data:Tender[]; requisitions:Requisition[]; currency:string; can_manage:boolean; can_evaluate:boolean; can_award:boolean; can_convert:boolean; suppliers:{id:number;name:string;company_name:string|null}[]; products:{id:number;name:string;unit:string|null}[] };
type Draft = { requisition_id:number|null; type:string; title:string; requirements:string; budget:string; deadline:string; sealed:boolean; weights:Weights; items:TenderItem[] };

const api = '/api/procurement/tenders';
const field = 'w-full rounded-lg border border-[var(--ac-line)] bg-[var(--ac-bg)] px-3 py-2.5 text-sm text-[var(--ac-text)]';
const card = 'rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 sm:p-5';
const btn = 'rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 py-2 text-sm font-medium disabled:opacity-50';
const primary = 'rounded-lg bg-[var(--ac-accent-solid)] px-4 py-2 text-sm font-semibold text-[var(--ac-accent-solid-text)] disabled:opacity-50';
const blank = (): Draft => ({requisition_id:null,type:'rfp',title:'',requirements:'',budget:'',deadline:'',sealed:true,weights:{price:40,technical:30,delivery:20,warranty:10},items:[{description:'',quantity:'1',product_id:null}]});

export default function Tenders() {
    const ar = useLocale() === 'ar';
    const organization = usePage<AppPageProps>().props.workspace.activeOrganization;
    const canContracts = organization?.permissions?.includes('finance.contracts.view') ?? ['owner','admin'].includes(organization?.role ?? '');

    const text = (a:string,e:string)=>ar?a:e;
    const [data,setData]=useState<Data|null>(null);
    const [current,setCurrent]=useState<number|null>(()=>Number(new URLSearchParams(window.location.search).get('tender'))||null);
    const [draft,setDraft]=useState<Draft|null>(null);
    const [editing,setEditing]=useState<number|null>(null);
    const [busy,setBusy]=useState(false);
    const [error,setError]=useState('');
    const [message,setMessage]=useState('');
    const [search,setSearch]=useState('');
    const [status,setStatus]=useState('');
    const [supplier,setSupplier]=useState('');
    const [inviteLink,setInviteLink]=useState('');
    const [manual,setManual]=useState<number|null>(null);
    const [scores,setScores]=useState<Record<number,Scores>>({});
    const [winner,setWinner]=useState('');
    const [reason,setReason]=useState('');
    const active=data?.data.find(t=>t.id===current);
    const criteria: {key:keyof Weights; label:string}[] = [{key:'price',label:text('السعر','Price')},{key:'technical',label:text('فني','Technical')},{key:'delivery',label:text('التسليم','Delivery')},{key:'warranty',label:text('الضمان','Warranty')}];
    const labels:Record<string,string>={draft:text('مسودة','Draft'),open:text('مفتوح','Open'),closed:text('مغلق للتقييم','Closed for evaluation'),awarded:text('تمت الترسية','Awarded'),converted:text('أمر شراء','Purchase order'),cancelled:text('ملغى','Cancelled')};
    const fromRequisition=(r:Requisition):Draft=>({...blank(),requisition_id:r.id,title:r.description,requirements:r.note||r.description,budget:r.expected_unit_cost?String(Number(r.quantity)*Number(r.expected_unit_cost)):'',items:[{description:r.description,quantity:r.quantity,product_id:r.product_id}]});
    const reload=async()=>{const result=await apiRequest<Data>(api);setData(result);return result;};
    useEffect(()=>{void reload().then(result=>{
        const source=Number(new URLSearchParams(window.location.search).get('requisition'));
        const r=result.requisitions.find(r=>r.id===source);
        if(r&&result.can_manage)setDraft(fromRequisition(r));
    }).catch(e=>setError(e.message));},[]);
    const action=async(path:string,method='POST',body?:unknown,success?:string)=>{
        setBusy(true);setError('');setMessage('');
        try{
            const result=await apiRequest<{data:{id?:number;url?:string;number?:string}}>(api+path,{method,...(body===undefined?{}:{body:JSON.stringify(body)})});
            await reload();setMessage(success??text('تم الحفظ','Saved'));
            return result.data;
        }catch(e){setError(e instanceof Error?e.message:text('تعذرت العملية','Action failed'));return null;}
        finally{setBusy(false);}
    };
    const select=(id:number)=>{setCurrent(id);setDraft(null);setEditing(null);setSupplier('');setInviteLink('');setWinner('');setReason('');setManual(null);setScores({});setError('');setMessage('');};
    const saveDraft=async(event:FormEvent)=>{
        event.preventDefault();if(!draft)return;
        const result=await action(editing?'/'+editing:'',editing?'PATCH':'POST',{...draft,budget:draft.budget||null});
        if(result){select(result.id??editing!);setMessage(text('تم حفظ الطلب','Tender saved'));}
    };
    const changeItem=(index:number,patch:Partial<TenderItem>)=>setDraft(old=>old&&({...old,items:old.items.map((item,i)=>i===index?{...item,...patch}:item)}));
    const visible=data?.data.filter(t=>(!status||t.status===status)&&[t.title,t.number,t.type].join(' ').toLowerCase().includes(search.toLowerCase()))??[];
    const closeAllowed=active?.can_close;
    const money=(amount:string|null,currency:string)=>amount===null?'—':Number(amount).toLocaleString(undefined,{maximumFractionDigits:4})+' '+currency;

    return <AppShell><Head title={text('المناقصات وطلبات العروض','Tenders & RFx')+' — AccoNova'}/>
        <main className="mx-auto max-w-[1680px] space-y-5 p-3 text-[var(--ac-text)] sm:p-6" dir={ar?'rtl':'ltr'}>
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div><Link href="/app/finance" className="text-sm text-[var(--ac-accent)]">{text('المالية والمشتريات','Finance & purchases')}</Link><h1 className="mt-1 text-2xl font-semibold sm:text-3xl">{text('المناقصات وطلبات العروض','Tenders & RFx')}</h1></div>
                <div className="flex flex-wrap gap-2">{canContracts&&<Link href="/app/purchases/contracts" className={btn}>{text('العقود والالتزامات','Contracts & obligations')}</Link>}<Link href="/app/purchases/requisitions" className={btn}>{text('طلبات الشراء','Requisitions')}</Link><Link href="/app/purchases/orders" className={btn}>{text('أوامر الشراء','Purchase orders')}</Link>{data?.can_manage&&<button className={primary} type="button" disabled={busy} onClick={()=>{setDraft(blank());setEditing(null);setCurrent(null);setError('');}}>+ {text('طلب جديد','New tender')}</button>}</div>
            </header>
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">{[['',text('إجمالي الطلبات','Total tenders')],['open',text('مفتوحة','Open')],['closed',text('بانتظار التقييم','In evaluation')],['awarded',text('تمت الترسية','Awarded')]].map(([key,label])=><button key={key} className={card+' text-start'} onClick={()=>setStatus(key)}><div className="text-sm text-[var(--ac-text-muted)]">{label}</div><div className="mt-2 text-2xl font-semibold">{data?.data.filter(t=>!key||t.status===key).length??'—'}</div></button>)}</div>
            {error&&<div role="alert" className={card+' border-red-400 text-sm text-red-500'}>{error}</div>}
            {message&&<div role="status" className={card+' text-sm text-[var(--ac-accent)]'}>{message}</div>}
            {draft&&<section className={card}>
                <div className="mb-4 flex justify-between"><h2 className="font-semibold">{editing?text('تعديل الطلب','Edit tender'):text('إنشاء طلب عروض','Create tender')}</h2><button className={btn} onClick={()=>setDraft(null)}>{text('إلغاء','Cancel')}</button></div>
                <form onSubmit={saveDraft} className="space-y-4">
                    {!editing&&<label className="block text-sm">{text('طلب شراء معتمد (اختياري)','Approved requisition (optional)')}<select className={field} value={draft.requisition_id??''} onChange={e=>{const r=data?.requisitions.find(r=>r.id===Number(e.target.value));setDraft(r?fromRequisition(r):{...draft,requisition_id:null});}}><option value="">{text('طلب مستقل','Standalone request')}</option>{data?.requisitions.map(r=><option key={r.id} value={r.id}>{r.number} — {r.description}</option>)}</select></label>}
                    {draft.requisition_id&&<p className="text-xs text-[var(--ac-text-muted)]">{text('البنود والكميات من طلب الشراء المعتمد.','Items and quantities come from the approved requisition.')}</p>}
                    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                        <label className="text-sm">{text('نوع الطلب','Request type')}<select disabled={editing!==null} className={field} value={draft.type} onChange={e=>setDraft({...draft,type:e.target.value})}><option value="rfp">RFP — {text('طلب عروض','Proposals')}</option><option value="rfq">RFQ — {text('أسعار','Quotations')}</option><option value="rfi" disabled={!!draft.requisition_id}>RFI — {text('معلومات','Information')}</option></select></label>
                        <label className="text-sm md:col-span-1">{text('عنوان الطلب','Title')}<input required maxLength={180} className={field} value={draft.title} onChange={e=>setDraft({...draft,title:e.target.value})}/></label>
                        <label className="text-sm">{text('آخر موعد','Deadline')}<input required type="date" className={field} value={draft.deadline} onChange={e=>setDraft({...draft,deadline:e.target.value})}/></label>
                        <label className="text-sm">{text('الميزانية التقديرية','Budget')} ({data?.currency})<input type="number" min="0" step="0.0001" className={field} value={draft.budget} onChange={e=>setDraft({...draft,budget:e.target.value})}/></label>
                    </div>
                    <label className="block text-sm">{text('المواصفات والشروط','Requirements and conditions')}<textarea required rows={4} maxLength={20000} className={field} value={draft.requirements} onChange={e=>setDraft({...draft,requirements:e.target.value})}/></label>
                    <div className="flex items-center gap-2"><input type="checkbox" id="sealed" checked={draft.sealed} onChange={e=>setDraft({...draft,sealed:e.target.checked})}/><label htmlFor="sealed" className="text-sm">{text('عروض سرية حتى انتهاء الموعد','Sealed offers until the deadline')}</label></div>
                    <h3 className="font-semibold">{text('البنود المطلوبة','Requested items')}</h3>
                    {draft.items.map((item,i)=><div key={i} className="grid gap-2 sm:grid-cols-[1fr_2fr_100px_auto]">
                        <select aria-label={text('المنتج','Product')} disabled={!!draft.requisition_id} className={field} value={item.product_id??''} onChange={e=>{const p=data?.products.find(p=>p.id===Number(e.target.value));changeItem(i,{product_id:p?.id??null,description:p?.name??item.description});}}><option value="">{text('خدمة أو بند حر','Service or custom item')}</option>{data?.products.map(p=><option key={p.id} value={p.id}>{p.name}</option>)}</select>
                        <input aria-label={text('وصف البند','Item description')} disabled={!!draft.requisition_id} required maxLength={255} className={field} value={item.description} onChange={e=>changeItem(i,{description:e.target.value})}/>
                        <input aria-label={text('الكمية','Quantity')} disabled={!!draft.requisition_id} required type="number" min="0.0001" max="1000000" step="0.0001" className={field} value={item.quantity} onChange={e=>changeItem(i,{quantity:e.target.value})}/>
                        <button type="button" className={btn} disabled={draft.items.length===1} onClick={()=>setDraft({...draft,items:draft.items.filter((_,n)=>i!==n)})}>{text('حذف','Remove')}</button>
                    </div>)}
                    <button type="button" className={btn} disabled={!!draft.requisition_id||draft.items.length>=100} onClick={()=>setDraft({...draft,items:[...draft.items,{description:'',quantity:'1',product_id:null}]})}>+ {text('بند','Item')}</button>
                    <h3 className="font-semibold">{text('أوزان التقييم (المجموع 100%)','Evaluation weights (total 100%)')}</h3>
                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">{criteria.map(c=><label className="text-sm" key={c.key}>{c.label} %<input required type="number" min={0} max={100} className={field} value={draft.weights[c.key]} onChange={e=>setDraft({...draft,weights:{...draft.weights,[c.key]:Number(e.target.value)}})}/></label>)}</div>
                    <button type="submit" className={primary} disabled={busy||Object.values(draft.weights).reduce((a,b)=>a+b,0)!==100}>{text('حفظ المسودة','Save draft')}</button>
                </form>
            </section>}
            <section className={card+' space-y-3'}>
                <div className="flex flex-wrap gap-2"><input className={field+' sm:!w-64'} value={search} placeholder={text('بحث بالعنوان أو الرقم','Search title or number')} onChange={e=>setSearch(e.target.value)}/><select aria-label={text('الحالة','Status')} className={field+' sm:!w-48'} value={status} onChange={e=>setStatus(e.target.value)}><option value="">{text('كل الحالات','All statuses')}</option>{Object.entries(labels).map(([key,val])=><option key={key} value={key}>{val}</option>)}</select></div>
                <div className="overflow-x-auto"><table className="w-full text-sm"><thead className="text-[var(--ac-text-muted)]"><tr>{[text('الرقم / الطلب','Number / tender'),text('الحالة','Status'),text('الموعد','Deadline'),text('العروض','Offers')].map(h=><th key={h} className="p-3 text-start">{h}</th>)}</tr></thead><tbody>{visible.map(t=><tr key={t.id} className={'border-t border-[var(--ac-line)] '+(current===t.id?'bg-[var(--ac-accent-soft)]':'')}><td className="p-3"><button type="button" onClick={()=>select(t.id)} className="text-start font-semibold text-[var(--ac-accent)]">{t.title}<span className="block text-xs text-[var(--ac-text-muted)]">{t.number} · {t.type.toUpperCase()}</span></button></td><td className="p-3">{labels[t.status]}</td><td className="p-3 whitespace-nowrap">{t.deadline}</td><td className="p-3">{t.offers.filter(o=>o.submitted_at).length}/{t.offers.length}</td></tr>)}</tbody></table>{visible.length===0&&<p className="py-8 text-center text-sm text-[var(--ac-text-muted)]">{data?text('لا توجد طلبات','No tenders'):text('جاري التحميل','Loading…')}</p>}</div>
            </section>
            {active&&<section className={card+' space-y-4'} key={active.id}>
                <div className="flex flex-wrap items-center justify-between gap-2"><div><h2 className="text-xl font-semibold">{active.title}</h2><p className="text-sm text-[var(--ac-text-muted)]">{active.number} · {labels[active.status]} · {active.currency}</p></div>
                {(data?.can_manage||data?.can_convert)&&<div className="flex flex-wrap gap-2">
                    {data?.can_manage&&active.status==='draft'&&<><button className={btn} disabled={busy} onClick={()=>{setEditing(active.id);setDraft({requisition_id:active.requisition_id,type:active.type,title:active.title,requirements:active.requirements,budget:active.budget??'',deadline:active.deadline,sealed:active.sealed,items:active.items,weights:active.weights});window.scrollTo({top:0,behavior:'smooth'});}}>{text('تعديل','Edit')}</button><button className={primary} disabled={busy||!active.offers.length} onClick={()=>void action('/'+active.id+'/publish')}>{text('نشر الطلب','Publish')}</button></>}
                    {data?.can_manage&&active.status==='open'&&<button className={primary} disabled={busy||!closeAllowed} onClick={()=>void action('/'+active.id+'/close')}>{text('إغلاق للتقييم','Close for evaluation')}</button>}
                    {data?.can_manage&&['draft','open','closed'].includes(active.status)&&<button className={btn} disabled={busy} onClick={()=>{if(window.confirm(text('إلغاء هذا الطلب؟','Cancel this tender?')))void action('/'+active.id+'/cancel');}}>{text('إلغاء الطلب','Cancel tender')}</button>}
                    {data?.can_convert&&active.status==='awarded'&&<button className={primary} disabled={busy} onClick={()=>void action('/'+active.id+'/purchase-order','POST',undefined,text('تم إنشاء مسودة أمر شراء','Purchase order draft created'))}>{text('إنشاء أمر شراء','Create purchase order')}</button>}
                </div>}</div>
                <p className="whitespace-pre-wrap text-sm">{active.requirements}</p>
                <div className="grid gap-2 text-sm sm:grid-cols-3"><span>{text('الموعد','Deadline')}: {active.deadline}</span><span>{text('الميزانية','Budget')}: {money(active.budget,active.currency)}</span><span>{active.sealed?text('عروض سرية','Sealed offers'):text('عروض مفتوحة','Unsealed offers')}</span></div>
                <ul className="list-disc ps-5 text-sm">{active.items.map((item,i)=><li key={i}>{item.description} × {item.quantity}</li>)}</ul>
                {active.award_reason&&<p className="rounded-lg bg-[var(--ac-accent-soft)] p-3 text-sm">{text('سبب الاختيار','Award reason')}: {active.award_reason}</p>}
                {active.purchase_order_id&&<Link className={primary+' inline-block'} href="/app/purchases/orders">{text('عرض أوامر الشراء','Open purchase orders')} #{active.purchase_order_id}</Link>}
                {data?.can_manage&&['draft','open'].includes(active.status)&&<div className="rounded-xl border border-[var(--ac-line)] p-3 space-y-3"><h3 className="font-semibold">{text('دعوة الموردين','Invite suppliers')}</h3><div className="flex flex-wrap gap-2"><select aria-label={text('المورد','Supplier')} className={field+' sm:!w-64'} value={supplier} onChange={e=>setSupplier(e.target.value)}><option value="">{text('اختر مورد','Select supplier')}</option>{data.suppliers.map(s=><option key={s.id} value={s.id}>{s.company_name||s.name}</option>)}</select><button className={primary} disabled={busy||!supplier} onClick={async()=>{const result=await action('/'+active.id+'/invite','POST',{supplier_id:Number(supplier)});if(result?.url)setInviteLink(result.url);}}>{text('إنشاء رابط / تجديده','Create / renew link')}</button></div>{inviteLink&&<div className="space-y-2"><p className="text-xs">{text('انسخ الرابط وارسله للمورد. الرابط يعمل بعد نشر الطلب ويُعرض هنا مرة واحدة.','Copy and share the private link. It becomes available after publishing and is shown only here.')}</p><input readOnly value={inviteLink} className={field} onFocus={e=>e.target.select()}/><button className={btn} onClick={()=>void navigator.clipboard.writeText(inviteLink).then(()=>setMessage(text('تم النسخ','Copied'))).catch(()=>setMessage(text('حدد الرابط وانسخه يدوياً','Select and copy the link manually')))}>{text('نسخ','Copy')}</button></div>}</div>}
                <h3 className="font-semibold">{text('مقارنة العروض','Offer comparison')}</h3>
                {active.sealed&&active.status==='open'&&<p className="text-sm text-[var(--ac-text-muted)]">{text('تفاصيل العروض محجوبة حتى الإغلاق بعد الموعد.','Offer details remain sealed until closing after the deadline.')}</p>}
                <div className="overflow-x-auto"><table className="w-full text-sm"><thead className="text-[var(--ac-text-muted)]"><tr>{[text('المورد','Supplier'),text('الإجمالي','Total'),text('التسليم / الضمان','Delivery / warranty'),text('فني وشروط الدفع','Technical / terms'),text('التقييم','Score'),text('الإجراء','Action')].map(h=><th key={h} className="p-2 text-start">{h}</th>)}</tr></thead><tbody>
                    {active.offers.map(o=><tr key={o.id} className="border-t border-[var(--ac-line)]"><td className="p-3 font-medium">{o.supplier_name}{active.winning_invitation_id===o.id&&<p className="text-xs text-[var(--ac-accent)]">{text('الفائز','Winner')}</p>}<p className="text-xs text-[var(--ac-text-muted)]">{o.submitted_at?text('مستلم','Received'):text('بانتظار العرض','Pending')}</p></td><td className="p-2 whitespace-nowrap">{money(o.total,active.currency)}</td><td className="p-2">{o.proposal?text(o.proposal.delivery_days+' يوم / '+o.proposal.warranty_months+' شهر',o.proposal.delivery_days+' days / '+o.proposal.warranty_months+' months'):'—'}</td><td className="max-w-sm whitespace-pre-wrap break-words p-2">{o.proposal?<details><summary className="cursor-pointer text-[var(--ac-accent)]">{text('عرض التفاصيل','View details')}</summary>{o.proposal.technical}<p className="mt-2">{o.proposal.payment_terms}</p>{o.proposal.unit_prices?.map((price,i)=><p key={i}>{active.items[i]?.description}: {price} {active.currency}</p>)}</details>:'—'}</td><td className="p-2 font-semibold">{o.weighted_score===null?'—':o.weighted_score+'%'}</td><td className="p-2">
                    {data?.can_manage&&active.status==='open'&&!active.sealed&&!o.submitted_at&&<button className={btn} onClick={()=>setManual(o.id)}>{text('تسجيل عرض','Record offer')}</button>}
                    {data?.can_evaluate&&active.status==='closed'&&active.type!=='rfi'&&o.proposal&&<div className="min-w-44 space-y-1">{criteria.filter(c=>c.key!=='price').map(c=>{const key=c.key as keyof Scores;return <label key={key} className="flex items-center justify-between gap-1 text-xs">{c.label}<input type="number" min={0} max={100} className={field+' !w-20'} value={(scores[o.id]??o.scores??{technical:0,delivery:0,warranty:0})[key]} onChange={e=>setScores(old=>({...old,[o.id]:{...(old[o.id]??o.scores??{technical:0,delivery:0,warranty:0}),[key]:Number(e.target.value)}}))}/></label>;})}<button className={btn} disabled={busy} onClick={()=>void action('/'+active.id+'/offers/'+o.id+'/score','PATCH',scores[o.id]??o.scores??{technical:0,delivery:0,warranty:0})}>{text('حفظ التقييم','Save score')}</button></div>}
                    </td></tr>)}
                </tbody></table></div>
                {manual!==null&&<div className="space-y-3 rounded-xl border border-[var(--ac-line)] p-4"><button className={btn} onClick={()=>setManual(null)}>{text('إغلاق','Close')}</button><ProposalForm key={manual} tender={active} busy={busy} ar={ar} onSubmit={async proposal=>{if(await action('/'+active.id+'/offers/'+manual,'POST',proposal))setManual(null);}}/></div>}
                {data?.can_award&&active.status==='closed'&&active.type!=='rfi'&&<form className="space-y-3 rounded-xl border border-[var(--ac-line)] p-4" onSubmit={async e=>{e.preventDefault();if(window.confirm(text('تأكيد ترسية العرض؟','Confirm award?')))await action('/'+active.id+'/award','POST',{invitation_id:Number(winner),reason});}}><h3 className="font-semibold">{text('ترسية العرض','Award tender')}</h3><select required aria-label={text('الفائز','Winner')} value={winner} className={field} onChange={e=>setWinner(e.target.value)}><option value="">{text('اختر عرضاً مقيماً','Select evaluated offer')}</option>{active.offers.filter(o=>o.scores).map(o=><option key={o.id} value={o.id}>{o.supplier_name} — {o.weighted_score}%</option>)}</select><textarea required maxLength={2000} className={field} placeholder={text('سبب اختيار المورد','Reason for selection')} value={reason} onChange={e=>setReason(e.target.value)}/><button type="submit" className={primary} disabled={busy||!winner||active.offers.some(o=>o.submitted_at&&!o.scores)}>{text('اعتماد المورد الفائز','Award supplier')}</button></form>}
            </section>}
        </main>
    </AppShell>;
}
