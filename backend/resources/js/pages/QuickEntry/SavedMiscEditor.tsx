import { requestConfirmation } from '@/lib/confirmation';
import { apiRequest } from '@/lib/http';
import { apiErrorText } from '@/pages/Finance/shared';
import type { DocumentDetail, DocumentLine, FinanceLookups } from '@/pages/Finance/types';
import { Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';

const field='w-full min-w-0 rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] p-2 text-sm';
const button='inline-flex items-center justify-center gap-1 rounded-xl border border-[var(--ac-line)] px-3 py-2 text-xs font-semibold disabled:opacity-50';
const blank=():DocumentLine=>({product_id:null,warehouse_id:null,tax_rule_id:null,description:'',unit:'',quantity:'1',unit_price:'0',price_status:'final',discount_percent:'0',discount_type:'percent',discount_value:'0',tax_rate:'0',affects_inventory:false});

export function SavedMiscEditor({id,ar,today,lookups,onClose,onSaved}:{id:number;ar:boolean;today:string;lookups:FinanceLookups;onClose:()=>void;onSaved:()=>void}) {
    const t=(a:string,e:string)=>ar?a:e;
    const [document,setDocument]=useState<DocumentDetail|null>(null);
    const [lines,setLines]=useState<DocumentLine[]>([]);
    const [date,setDate]=useState('');
    const [notes,setNotes]=useState('');
    const [reason,setReason]=useState('');
    const [discountType,setDiscountType]=useState<'percent'|'fixed'>('percent');
    const [discount,setDiscount]=useState('0');
    const [busy,setBusy]=useState(false);
    const [error,setError]=useState('');
    useEffect(()=>{
        let active=true;
        apiRequest<{data:DocumentDetail}>('/api/finance/documents/'+id).then(({data})=>{
            if(!active)return;
            setDocument(data);setLines(data.lines.map(line=>({...line})));setDate(data.issue_date);
            setNotes(data.notes??'');setDiscountType(data.document_discount_type??'percent');setDiscount(data.document_discount_value??'0');
        }).catch(failure=>{if(active)setError(apiErrorText(failure));});
        return()=>{active=false;};
    },[id]);
    const patch=(index:number,change:Partial<DocumentLine>)=>setLines(current=>current.map((line,i)=>i===index?{...line,...change}:line));
    const selectProduct=(index:number,value:string)=>{
        const product=lookups.products.find(item=>item.id===Number(value));
        if(!product){patch(index,{product_id:null,affects_inventory:false,warehouse_id:null});return;}
        patch(index,{product_id:product.id,description:product.name,unit:product.unit??'',unit_price:product.unit_price,tax_rate:product.tax_rate,tax_rule_id:null,affects_inventory:product.track_inventory});
    };
    const save=async()=>{
        if(busy||!document||reason.trim().length<5||!date||!lines.length||lines.some(line=>(!line.product_id&&!line.description.trim())||Number(line.quantity)<=0||Number(line.unit_price)<0))return;
        if(!(await requestConfirmation(t('اعتماد التصحيح وإعادة تسجيل الفاتورة والقبض النقدي المرتبط؟','Confirm replacing the invoice and its linked cash receipt?'))))return;
        setBusy(true);setError('');
        try{
            await apiRequest('/api/finance/misc-sales/'+id+'/correct',{method:'POST',body:JSON.stringify({reason:reason.trim(),issue_date:date,notes,document_discount_type:discountType,document_discount_value:discount,lines})});
            onSaved();
        }catch(failure){setError(apiErrorText(failure));}finally{setBusy(false);}
    };
    return <section className="space-y-3 rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-3">
        <div className="flex flex-wrap items-center justify-between gap-2"><b>{t('تصحيح فاتورة متفرقات','Correct walk-in sale')} {document?.number}</b><button type="button" disabled={busy} className={button} onClick={onClose}>{t('إغلاق','Close')}</button></div>
        {error&&<p role="alert" className="text-sm text-red-500">{error}</p>}
        {!document?<p className="text-sm">{error?t('تعذر تحميل الفاتورة','Could not load invoice'):t('جارٍ التحميل…','Loading…')}</p>:<>
        <p className="text-xs text-[var(--ac-text-muted)]">{t('يتم تصحيح الفاتورة والقبض معاً، مع الاحتفاظ بسجل الحركات الأصلية.','The invoice and receipt are corrected together, retaining the original audit history.')}</p>
        <div className="grid gap-2 sm:grid-cols-3">
            <label className="text-xs">{t('التاريخ','Date')}<input className={field} type="date" max={today} value={date} disabled={busy} onChange={e=>setDate(e.target.value)}/></label>
            <label className="text-xs">{t('نوع الخصم','Discount type')}<select className={field} value={discountType} disabled={busy} onChange={e=>setDiscountType(e.target.value as 'percent'|'fixed')}><option value="percent">%</option><option value="fixed">{t('مبلغ','Fixed')}</option></select></label>
            <label className="text-xs">{t('الخصم','Discount')}<input className={field} type="number" min="0" step="0.0001" value={discount} disabled={busy} onChange={e=>setDiscount(e.target.value)}/></label>
        </div>
        {lines.map((line,index)=><div key={index} className="grid gap-2 rounded-lg border border-[var(--ac-line)] p-2 sm:grid-cols-2 lg:grid-cols-4">
            <label className="text-xs">{t('الصنف','Product')}<select className={field} value={line.product_id??''} disabled={busy} onChange={e=>selectProduct(index,e.target.value)}><option value="">{t('بيان حر','Free text')}</option>{line.product_id&&!lookups.products.some(p=>p.id===line.product_id)&&<option value={line.product_id}>{line.description}</option>}{lookups.products.filter(p=>p.usage!=='purchase').map(p=><option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
            <label className="text-xs">{t('البيان','Description')}<input className={field} value={line.description} disabled={busy} onChange={e=>patch(index,{description:e.target.value})}/></label>
            <label className="text-xs">{t('الوحدة','Unit')}<input className={field} value={line.unit} disabled={busy} onChange={e=>patch(index,{unit:e.target.value})}/></label>
            <label className="text-xs">{t('الكمية','Quantity')}<input className={field} type="number" min="0.0001" step="0.0001" value={line.quantity} disabled={busy} onChange={e=>patch(index,{quantity:e.target.value})}/></label>
            <label className="text-xs">{t('السعر','Price')}<input className={field} type="number" min="0" step="0.0001" value={line.unit_price} disabled={busy} onChange={e=>patch(index,{unit_price:e.target.value})}/></label>
            <label className="text-xs">{t('الضريبة %','Tax %')}<input className={field} type="number" min="0" max="100" step="0.0001" value={line.tax_rate} disabled={busy} onChange={e=>patch(index,{tax_rate:e.target.value,tax_rule_id:null})}/></label>
            <label className="text-xs">{t('المستودع','Warehouse')}<select className={field} value={line.warehouse_id??''} disabled={busy} onChange={e=>patch(index,{warehouse_id:e.target.value?Number(e.target.value):null})}><option value="">{t('الافتراضي','Default')}</option>{line.warehouse_id&&!lookups.warehouses.some(w=>w.id===line.warehouse_id)&&<option value={line.warehouse_id}>#{line.warehouse_id}</option>}{lookups.warehouses.map(w=><option key={w.id} value={w.id}>{w.name}</option>)}</select></label>
            <div className="flex flex-wrap items-center gap-2"><label className="flex items-center gap-1 text-xs"><input type="checkbox" checked={line.affects_inventory} disabled={busy||!line.product_id} onChange={e=>patch(index,{affects_inventory:e.target.checked})}/>{t('يؤثر على المخزون','Affects stock')}</label><button className={button} type="button" disabled={busy||lines.length<=1} onClick={()=>setLines(current=>current.filter((_,i)=>i!==index))}><Trash2 size={13}/>{t('إزالة بند','Remove line')}</button></div>
        </div>)}
        <button type="button" className={button} disabled={busy||lines.length>=200} onClick={()=>setLines(current=>[...current,blank()])}><Plus size={14}/>{t('إضافة بند','Add line')}</button>
        <div className="grid gap-2 sm:grid-cols-2"><label className="text-xs">{t('الملاحظات','Notes')}<textarea className={field} value={notes} disabled={busy} maxLength={1000} onChange={e=>setNotes(e.target.value)}/></label><label className="text-xs">{t('سبب التصحيح','Correction reason')}<textarea className={field} value={reason} disabled={busy} maxLength={1000} onChange={e=>setReason(e.target.value)}/></label></div>
        <button type="button" className={button+' bg-[var(--ac-accent)] text-white'} disabled={busy||reason.trim().length<5||!lines.length||!date} onClick={()=>void save()}>{busy?t('جارٍ الحفظ…','Saving…'):t('حفظ واعتماد التصحيح','Save and post correction')}</button>
        </>}
    </section>;
}
