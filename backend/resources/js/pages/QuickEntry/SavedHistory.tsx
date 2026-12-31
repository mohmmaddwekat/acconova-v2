import { PETTY_CATEGORIES } from './pettyCategories';
import { requestConfirmation } from '@/lib/confirmation';
import { apiRequest } from '@/lib/http';
import { useLiveRefresh } from '@/lib/live';
import { CashForm } from '@/pages/Finance/CashForm';
import { DocumentForm } from '@/pages/Finance/DocumentForm';
import { SavedProductionEditor } from '@/pages/Production/Index';
import { SavedMiscEditor } from './SavedMiscEditor';
import { apiErrorText } from '@/pages/Finance/shared';
import type { CashDetail, DocumentDetail, FinanceLookups } from '@/pages/Finance/types';
import { CalendarDays, CheckCircle2, ChevronDown, Clock3, ExternalLink, History, Pencil, RefreshCw, X } from 'lucide-react';
import { Fragment, useCallback, useEffect, useState } from 'react';

type SavedRow = {id:number;date:string;number:string;name:string|null;amount:string|null;currency:string|null;status:string;detail:string|null;kind?:string;method?:string;check_number?:string|null;line_count?:number;url:string|null;editor:string|null;direction?:'incoming'|'outgoing';target_id?:number;reference?:string|null;attendance?:{overtime_hours:string;overtime_rate:string;deduction_override:string|number|null;day_amount_override:string|number|null}};
type Group = {type:string;count:number;page:number;last_page:number;rows:SavedRow[]};
type Editor = {row:SavedRow;type:string;document?:DocumentDetail;cash?:CashDetail};
type FinancialAccounts = {partners:{id:number;name:string}[];groups:{id:number;name:string;currency:string}[]};
const panel='rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)]';
const btn='inline-flex items-center justify-center gap-1.5 rounded-xl border border-[var(--ac-line)] px-3 py-2 text-xs font-semibold hover:bg-[var(--ac-accent-soft)] disabled:opacity-40';
const primary=btn+' bg-[var(--ac-accent-solid)] text-[var(--ac-accent-solid-text)]';
const field='w-full rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] p-2 text-sm';
const labels:Record<string,[string,string]> = {draft:['مسودة','Draft'],posted:['معتمد','Posted'],issued:['صادرة','Issued'],paid:['مدفوعة','Paid'],partially_paid:['مدفوعة جزئياً','Partially paid'],overpaid:['دفعة زائدة','Overpaid'],bounced:['شيك راجع','Returned cheque'],present:['حاضر','Present'],absent:['غائب','Absent'],partially_reversed:['معكوس جزئياً','Partly reversed'],cash:['نقدي','Cash'],bank_transfer:['تحويل','Transfer'],check:['شيك','Cheque'],payment:['دفعة','Payment'],advance:['سلفة','Advance'],bonus:['مكافأة','Bonus'],deduction:['خصم','Deduction'],allowance:['بدل','Allowance'],work:['استحقاق عمل','Work'],contribution:['قسط','Contribution'],payout:['استلام','Payout'],draw:['مسحوبات','Draw'],draw_return:['رد مسحوبات','Draw return'],capital_deposit:['رأس مال','Capital deposit'],capital_return:['رد رأس مال','Capital return'],profit_payment:['دفع أرباح','Profit payment'],customer_receipt:['قبض عميل','Customer receipt'],supplier_payment:['دفع مورد','Supplier payment'],tax_payment:['ضريبة','Tax'],government_fee:['رسوم','Fees']};

export function SavedHistory({ar,date,today,setDate,selectedDays,lookups,financialAccounts,names,colors,onChange}:{ar:boolean;date:string;today:string;setDate:(date:string)=>void;selectedDays:string[];lookups:FinanceLookups|null;financialAccounts:FinancialAccounts;names:Record<string,string>;colors:Record<string,string>;onChange:()=>void}) {
    const t=(a:string,e:string)=>ar?a:e;
    const label=(value:string)=>labels[value]?.[ar?0:1]??value;
    const pettyCategory=(value?:string)=>PETTY_CATEGORIES.find(([key])=>key===value)?.[ar?1:2]??t('نثرية غير مصنفة','Unclassified petty expense');
    const [groups,setGroups]=useState<Group[]>([]);
    const [collapsedDays,setCollapsedDays]=useState<string[]>([]);
    const [endDate,setEndDate]=useState(date);
    const [calendarOnly,setCalendarOnly]=useState(true);
    const selectionKey=JSON.stringify([...new Set(selectedDays)].sort());
    const [calendarKey,setCalendarKey]=useState(selectionKey);
    const calendarDays=JSON.parse(calendarKey) as string[];
    const [pagination,setPagination]=useState({page:1,last_page:1,total:0});
    const rangeEnd=endDate<date?date:endDate;
    const useSelection=calendarOnly&&calendarDays.length>0;
    const queryFrom=calendarOnly?(calendarDays[0]??today):date;
    const queryTo=calendarOnly?(calendarDays[calendarDays.length-1]??today):rangeEnd;
    const [type,setType]=useState('all'),[page,setPage]=useState(1),[revision,setRevision]=useState(0);
    const [loading,setLoading]=useState(true),[error,setError]=useState(''),[notice,setNotice]=useState('');
    const [editor,setEditor]=useState<Editor|null>(null),[busy,setBusy]=useState(false),[editError,setEditError]=useState('');
    const [amount,setAmount]=useState(''),[editDate,setEditDate]=useState(''),[notes,setNotes]=useState(''),[reason,setReason]=useState('');
    const [attendanceStatus,setAttendanceStatus]=useState('present');
    const [fundTarget,setFundTarget]=useState(''),[fundKind,setFundKind]=useState(''),[fundMethod,setFundMethod]=useState('cash'),[fundReference,setFundReference]=useState('');
    const [fundConfirmed,setFundConfirmed]=useState(false);
    const [overtimeHours,setOvertimeHours]=useState('0'),[overtimeRate,setOvertimeRate]=useState('0');
    const [deduction,setDeduction]=useState(''),[dayAmount,setDayAmount]=useState('');
    const reload=useCallback(()=>setRevision(v=>v+1),[]);
    const refreshIfIdle=useCallback(()=>{if(!editor)reload();},[editor,reload]);
    useLiveRefresh(refreshIfIdle);
    // Follow every calendar selection change, not just the initial mount.
    // Keep the current filter stable while a correction is being edited.
    useEffect(()=>{if(!editor)setCalendarKey(selectionKey);},[selectionKey,editor]);
    const queryDays=useSelection?calendarKey:'[]';
    useEffect(()=>{setPage(1);setNotice('');},[queryFrom,queryTo,type,queryDays]);
    useEffect(()=>{
        if(!queryFrom)return;
        const days=JSON.parse(queryDays) as string[];
        if(days.length>366){
            setGroups([]);setPagination({page:1,last_page:1,total:0});setLoading(false);
            setError(ar?'اختر 366 يوماً أو أقل، أو استخدم فترة مخصصة.':'Select up to 366 days, or use a custom period.');
            return;
        }
        const controller=new AbortController();
        setLoading(true);setError('');
        const params=new URLSearchParams({date:queryFrom,end_date:queryTo,page:String(page),unified:'1'});
        days.forEach(day=>params.append('days[]',day));
        if(type!=='all')params.set('type',type);
        apiRequest<{data:Group[];pagination:{page:number;last_page:number;total:number}}>('/api/quick-entry/history?'+params,{signal:controller.signal})
            .then(r=>{if(!controller.signal.aborted){setGroups(r.data);setPagination(r.pagination);}})
            .catch(e=>{if(!controller.signal.aborted)setError(apiErrorText(e));})
            .finally(()=>{if(!controller.signal.aborted)setLoading(false);});
        return()=>controller.abort();
    },[queryFrom,queryTo,type,page,revision,queryDays,ar]);
    const open=(row:SavedRow,groupType:string)=>{
        setEditError('');setReason('');setAmount(String(Math.abs(Number(row.amount??0))));setEditDate(row.date||date);setNotes(row.detail??'');
        setAttendanceStatus(row.status==='absent'?'absent':'present');
        setFundTarget(String(row.target_id??''));setFundKind(row.kind??'');setFundMethod(row.method??'cash');setFundReference(row.reference??'');setFundConfirmed(false);
        setOvertimeHours(row.attendance?.overtime_hours??'0');setOvertimeRate(row.attendance?.overtime_rate??'0');
        setDeduction(String(row.attendance?.deduction_override??''));setDayAmount(String(row.attendance?.day_amount_override??''));
        setEditor({row,type:groupType});
    };
    const saved=(draft=false)=>{setEditor(null);setNotice(draft?t('حُفظت مسودة التصحيح؛ الأصل لم يتغير حتى الاعتماد.','Correction draft saved; the original remains until posting.'):t('تم حفظ التعديل وتحديث السجل.','Correction saved and history refreshed.'));reload();onChange();};
    const startFinancial=async()=>{
        if(!editor||busy)return;
        const {row,type:groupType}=editor;
        setBusy(true);setEditError('');
        try {
            const root=row.editor==='document'?'/api/finance/documents/':'/api/finance/cash-movements/';
            const path=root+row.id+(row.status==='draft'?'':'/correct');
            const options=row.status==='draft'?{}:{method:'POST',body:JSON.stringify({reason:reason.trim()})};
            if(row.editor==='document'){
                const r=await apiRequest<{data:DocumentDetail}>(path,options);
                setEditor({row,type:groupType,document:r.data});
            }else{
                const r=await apiRequest<{data:CashDetail}>(path,options);
                setEditor({row,type:groupType,cash:r.data});
            }
        }catch(e){setEditError(apiErrorText(e));}finally{setBusy(false);}
    };
    const saveSimple=async()=>{
        if(!editor||busy)return;
        const {row}=editor;
        setBusy(true);setEditError('');
        try{
            const payload=row.editor==='cheque_return'?{date:editDate,reason:notes.trim(),confirmed:true}:row.editor==='attendance'?{occurred_on:editDate,status:attendanceStatus,quantity:attendanceStatus==='present'?amount:null,overtime_hours:attendanceStatus==='present'?overtimeHours:'0',overtime_rate:overtimeRate,notes,reason:reason.trim(),deduction_override:attendanceStatus==='absent'&&deduction!==''?deduction:null,day_amount_override:attendanceStatus==='present'&&dayAmount!==''?dayAmount:null}:row.editor==='staff'?{amount,occurred_on:editDate,notes,reason:reason.trim()}:{[row.editor==='partner'?'partner_id':'group_id']:Number(fundTarget),kind:fundKind,method:fundMethod,amount,occurred_on:editDate,notes,confirmed:fundConfirmed,...(row.editor==='savings'?{reference:fundReference.trim()||null}: {})};
            const path=row.editor==='cheque_return'?'/api/finance/returned-cheques/'+row.id:row.editor==='attendance'?'/api/staff/'+row.target_id+'/attendance/'+row.id:row.editor==='staff'?'/api/staff/'+row.target_id+'/entries/'+row.id:'/api/finance/'+(row.editor==='partner'?'partners':'savings-groups')+'/entries/'+row.id;
            await apiRequest(path,{method:'PATCH',body:JSON.stringify(payload)});
            saved();
        }catch(e){setEditError(apiErrorText(e));}finally{setBusy(false);}
    };
    const counts=groups.reduce((sum,g)=>sum+g.count,0),empty=groups.filter(g=>!g.count).length;
    const displayed=groups.filter(g=>type==='all'?g.count>0:g.type===type);
    const financial=editor?.row.editor==='document'||editor?.row.editor==='cash';
    const records=displayed.flatMap(g=>g.rows.map(row=>({row,type:g.type}))).sort((a,b)=>(a.row.date??'').localeCompare(b.row.date??'')||a.type.localeCompare(b.type)||a.row.id-b.row.id);
    const dayGroups=Array.from(records.reduce((days,record)=>{
        const day=record.row.date;
        const group=days.get(day)??[];
        group.push(record);
        days.set(day,group);
        return days;
    },new Map<string,typeof records>()));
    const maxPage=pagination.last_page;
    const attendance=editor?.row.editor==='attendance';
    const chequeReturn=editor?.row.editor==='cheque_return';
    const fund=editor?.row.editor==='partner'||editor?.row.editor==='savings';
    const fundOptions=editor?.row.editor==='partner'?financialAccounts.partners:financialAccounts.groups.filter(group=>group.currency===editor?.row.currency);
    const fundKinds=editor?.row.editor==='partner'?['capital_deposit','capital_return','draw','draw_return','profit_payment']:['contribution','payout'];
    const editorPanel=editor&&(editor.row.editor==='production'?<SavedProductionEditor key={editor.row.id} runId={editor.row.id} ar={ar} onClose={()=>{setEditor(null);reload();onChange();}} onSaved={()=>saved()}/>:editor.row.editor==='misc'&&lookups?<SavedMiscEditor key={editor.row.id} id={editor.row.id} ar={ar} today={today} lookups={lookups} onClose={()=>{setEditor(null);reload();onChange();}} onSaved={()=>saved()}/>:<section aria-label={t('تعديل السجل','Edit record')} className={panel+' overflow-hidden border-[var(--ac-accent)]'}>
            <header className="sticky top-0 z-10 flex justify-between gap-2 border-b border-[var(--ac-line)] bg-[var(--ac-surface)] p-4"><div><b>{t('تعديل السجل','Edit record')} · {editor.row.number}</b><p className="text-xs text-[var(--ac-text-muted)]">{editor.row.name}</p></div><button type="button" className={btn} disabled={busy} onClick={async ()=>{if((editor.document||editor.cash)&&!(await requestConfirmation(t('إغلاق النموذج؟ قد تبقى مسودة التصحيح محفوظة.','Close editor? A correction draft may remain.'))))return;setEditor(null);reload();onChange();}}><X size={17}/>{t('إغلاق','Close')}</button></header>
            {editor.document&&lookups?<div className="p-3"><DocumentForm kind={editor.type==='purchase'?'purchase_invoice':'sale_invoice'} lookups={lookups} ar={ar} initial={editor.document} onSaved={d=>saved(d.status==='draft')} onDeleted={()=>saved()}/></div>:editor.cash&&lookups?<div className="p-3"><CashForm direction={editor.row.direction??'outgoing'} lookups={lookups} ar={ar} initial={editor.cash} embedded onSaved={(_movement,posted)=>saved(!posted)}/></div>:<div className="space-y-3 p-4">
                {chequeReturn?<><p className="text-xs text-[var(--ac-text-muted)]">{t('تصحيح تاريخ الرجوع وسببه يحدّث طرفي الشيك المجيّر معاً؛ مبلغ الشيك الأصلي يبقى محفوظاً.','Correct the return date and reason for both linked sides; the original cheque amount remains unchanged.')}</p><div className="grid gap-3 sm:grid-cols-2"><label className="text-xs">{t('تاريخ الرجوع','Return date')}<input className={field} type="date" max={today} value={editDate} onChange={e=>setEditDate(e.target.value)}/></label><label className="text-xs">{t('سبب الرجوع','Return reason')}<textarea className={field} value={notes} onChange={e=>setNotes(e.target.value)} maxLength={1000}/></label></div><button type="button" className={primary} disabled={busy||!editDate||!notes.trim()} onClick={async ()=>{if((await requestConfirmation(t('اعتماد تصحيح الشيك الراجع؟','Confirm returned cheque correction?'))))void saveSimple();}}>{t('حفظ التصحيح','Save correction')}</button></>:attendance?<><div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <label className="text-xs font-semibold">{t('الحالة','Status')}<select className={field} value={attendanceStatus} onChange={e=>{setAttendanceStatus(e.target.value);if(e.target.value==='present'&&Number(amount)<=0)setAmount('1');}}><option value="present">{t('حاضر','Present')}</option><option value="absent">{t('غائب','Absent')}</option></select></label>
                    <label className="text-xs font-semibold">{t('التاريخ','Date')}<input className={field} type="date" value={editDate} max={today} onChange={e=>setEditDate(e.target.value)}/></label>
                    {attendanceStatus==='present'?<><label className="text-xs font-semibold">{t('الكمية / ساعات العمل','Quantity / hours')}<input className={field} type="number" min="0.0001" step="0.0001" value={amount} onChange={e=>setAmount(e.target.value)}/></label><label className="text-xs font-semibold">{t('ساعات إضافية','Overtime hours')}<input className={field} type="number" min="0" max="24" step="0.0001" value={overtimeHours} onChange={e=>setOvertimeHours(e.target.value)}/></label><label className="text-xs font-semibold">{t('أجرة الساعة الإضافية','Overtime rate')}<input className={field} type="number" min="0" step="0.0001" value={overtimeRate} onChange={e=>setOvertimeRate(e.target.value)}/></label><label className="text-xs font-semibold">{t('مبلغ يوم مخصص (اختياري)','Custom day amount (optional)')}<input className={field} type="number" min="0.0001" step="0.0001" value={dayAmount} onChange={e=>setDayAmount(e.target.value)}/></label></>:<label className="text-xs font-semibold">{t('خصم مخصص (اختياري)','Custom deduction (optional)')}<input className={field} type="number" min="0" step="0.0001" value={deduction} onChange={e=>setDeduction(e.target.value)}/></label>}
                    <label className="text-xs font-semibold sm:col-span-2">{t('الملاحظات','Notes')}<textarea className={field} value={notes} onChange={e=>setNotes(e.target.value)} maxLength={2000}/></label>
                    <label className="text-xs font-semibold sm:col-span-2">{t('سبب التصحيح','Correction reason')}<input className={field} value={reason} onChange={e=>setReason(e.target.value)} maxLength={1000}/></label></div>
                    <button type="button" className={primary} disabled={busy||!reason.trim()||!editDate||(attendanceStatus==='present'&&Number(amount)<=0)} onClick={()=>void saveSimple()}>{t('حفظ وتصحيح المستحقات','Save and correct payroll')}</button>
                </>:financial?<><p className="text-sm">{editor.row.status==='draft'?t('سيتم فتح المسودة الأصلية لتعديلها.','Open the existing draft for editing.'):t('سيتم إنشاء مسودة تصحيح مرتبطة بالسند. يبقى الأصل معتمداً إلى أن تعتمد التصحيح.','A linked correction draft will be created. The original remains posted until correction is posted.')}</p>{editor.row.status!=='draft'&&<label className="block text-xs">{t('سبب التصحيح','Correction reason')}<textarea className={field} value={reason} onChange={e=>setReason(e.target.value)} maxLength={1000}/></label>}<button className={primary} disabled={busy||!lookups||(editor.row.status!=='draft'&&reason.trim().length<5)} onClick={()=>void startFinancial()}>{t('فتح نموذج التعديل','Open editor')}</button></>:<>
                    <label className="block text-xs">{t('المبلغ','Amount')}<input className={field} type="number" min="0.01" step="0.0001" value={amount} onChange={e=>setAmount(e.target.value)}/></label>
                    <label className="block text-xs">{t('التاريخ','Date')}<input className={field} type="date" value={editDate} max={today} onChange={e=>setEditDate(e.target.value)}/></label>
                    {fund&&<><div className="grid gap-3 sm:grid-cols-2"><label className="block text-xs">{editor.row.editor==='partner'?t('الشريك','Partner'):t('الجمعية','Savings group')}<select className={field} value={fundTarget} onChange={e=>{setFundTarget(e.target.value);setFundConfirmed(false);}}><option value="">{t('اختر الحساب','Select account')}</option>{fundOptions.map(option=><option key={option.id} value={option.id}>{option.name}</option>)}</select></label><label className="block text-xs">{t('نوع الحركة','Movement type')}<select className={field} value={fundKind} onChange={e=>{setFundKind(e.target.value);setFundConfirmed(false);}}>{fundKinds.map(kind=><option key={kind} value={kind}>{label(kind)}</option>)}</select></label><label className="block text-xs">{t('طريقة الدفع','Payment method')}<select className={field} value={fundMethod} onChange={e=>{setFundMethod(e.target.value);setFundConfirmed(false);}}><option value="cash">{label('cash')}</option><option value="bank_transfer">{label('bank_transfer')}</option></select></label>{editor.row.editor==='savings'&&<label className="block text-xs">{t('المرجع','Reference')}<input className={field} value={fundReference} maxLength={120} onChange={e=>setFundReference(e.target.value)}/></label>}</div><p className="text-xs text-[var(--ac-text-muted)]">{t('العملة الأصلية:','Original currency:')} <bdi>{editor.row.currency}</bdi> · {t('يتم عكس الحركة الأصلية وترحيل البديلة مع الاحتفاظ بالأثر المحاسبي.','The original movement is reversed and replaced with an accounting trail.')}</p><label className="flex items-center gap-2 text-xs"><input type="checkbox" checked={fundConfirmed} onChange={e=>setFundConfirmed(e.target.checked)}/>{t('أؤكد تصحيح هذه الحركة المالية','I confirm this financial correction')}</label></>}
                    <label className="block text-xs">{t('الملاحظات','Notes')}<textarea className={field} value={notes} onChange={e=>setNotes(e.target.value)} maxLength={2000}/></label>
                    {editor.row.editor==='staff'&&<label className="block text-xs">{t('سبب التصحيح','Correction reason')}<input className={field} value={reason} onChange={e=>setReason(e.target.value)}/></label>}
                    <button type="button" className={primary} disabled={busy||!editDate||Number(amount)<=0||(editor.row.editor==='staff'&&!reason.trim())||(fund&&(!fundConfirmed||!fundOptions.some(option=>String(option.id)===fundTarget)||!fundKinds.includes(fundKind)||!['cash','bank_transfer'].includes(fundMethod)))} onClick={()=>void saveSimple()}>{t('حفظ التعديل','Save correction')}</button>
                </>}{editError&&<p role="alert" className="text-sm text-red-500">{editError}</p>}
            </div>}
        </section>);
    return <section className={panel+' overflow-hidden'}>
        <header className="border-b border-[var(--ac-line)] p-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div><h3 className="flex items-center gap-2 text-base font-bold"><History size={18}/>{t('مراجعة وتعديل السجلات','Review and edit entries')}</h3><p className="mt-1 text-xs text-[var(--ac-text-muted)]">{t('اختر فترة واعرض جميع أنواع العمليات في جدول واحد. افتح الصف لتعديله دون مغادرة الجدول.','Choose a period and review all entry types in one table. Expand a row to edit without leaving the table.')}</p></div>
                <button className={btn} type="button" disabled={!!editor} onClick={reload}><RefreshCw size={14}/>{t('تحديث','Refresh')}</button>
            </div>
            <div className="mt-3 flex flex-wrap items-center gap-2"><button type="button" className={calendarOnly?primary:btn} disabled={!!editor} onClick={()=>{setCalendarKey(selectionKey);setCalendarOnly(true);}}>{t('الأيام المختارة من التقويم','Selected calendar days')} · {calendarDays.length}</button><button type="button" className={!calendarOnly?primary:btn} disabled={!!editor} onClick={()=>{if(calendarOnly){setDate(queryFrom);setEndDate(queryTo);}setCalendarOnly(false);}}>{t('فترة مخصصة','Custom period')}</button>{useSelection&&<span className="text-xs text-[var(--ac-text-muted)]"><bdi>{calendarDays.map(day=>day.split('-').reverse().join('/')).join(' · ')}</bdi></span>}{calendarOnly&&!calendarDays.length&&<span className="text-xs text-[var(--ac-text-muted)]">{t('لم يتم تحديد أيام من التقويم؛ يعرض التاريخ الحالي.','No calendar days selected; showing the current date.')}</span>}{editor&&calendarKey!==selectionKey&&<span className="text-xs text-[var(--ac-text-muted)]">{t('سيتم تحديث الأيام بعد إغلاق التعديل.','Calendar changes will apply after editing.')}</span>}</div>
            <div className="mt-4 grid gap-2 sm:grid-cols-4">
                <label className="text-xs font-semibold">{t('من تاريخ','From date')}<input className={field+' mt-1'} type="date" min="2000-01-01" max={today} disabled={!!editor||calendarOnly} value={queryFrom} onChange={e=>{if(e.target.value){setDate(e.target.value);if(e.target.value>endDate)setEndDate(e.target.value);}}}/></label>
                <label className="text-xs font-semibold">{t('إلى تاريخ','To date')}<input className={field+' mt-1'} type="date" min={queryFrom} max={today} disabled={!!editor||calendarOnly} value={queryTo} onChange={e=>{if(e.target.value)setEndDate(e.target.value);}}/></label>
                <div className="rounded-xl bg-[var(--ac-accent-soft)] p-3"><span className="text-xs">{t('السجلات المحفوظة','Saved records')}</span><b className="block text-xl tabular-nums">{loading?'…':counts}</b></div>
                <div className="rounded-xl bg-[var(--ac-surface-soft)] p-3"><span className="text-xs">{t('أنواع بلا سجلات','Types without entries')}</span><b className="block text-xl tabular-nums">{loading?'…':empty}</b></div>
            </div>
            <div className="mt-3 flex flex-wrap gap-1.5"><button type="button" className={type==='all'?primary:btn} disabled={!!editor} onClick={()=>setType('all')}>{t('الكل','All')} · {counts}</button>{groups.map(g=><button type="button" key={g.type} className={type===g.type?primary:btn} disabled={!!editor} onClick={()=>setType(g.type)}>{g.count?<CheckCircle2 size={13}/>:<Clock3 size={13}/>} {names[g.type]??g.type} · {g.count}</button>)}</div>
        </header>
        {notice&&<p role="status" className="p-3 text-sm text-emerald-600">{notice}</p>}
        {!loading&&!error&&records.length>0&&<div className="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--ac-line)] bg-[var(--ac-accent-soft)] px-4 py-2 text-xs">
            <span className="text-[var(--ac-text-muted)]">{dayGroups.length} {t('يوم في هذه الصفحة','days on this page')} · {records.length} {t('صف','rows')}</span>
            <div className="flex flex-wrap gap-1.5"><button type="button" className={btn} onClick={()=>setCollapsedDays(current=>[...new Set([...current,...dayGroups.map(([day])=>day)])].filter(day=>day!==editor?.row.date))}><ChevronDown size={14} className="rotate-180"/>{t('طيّ الأيام','Collapse days')}</button><button type="button" className={btn} onClick={()=>setCollapsedDays([])}><ChevronDown size={14}/>{t('فتح الأيام','Open days')}</button></div>
        </div>}
        {loading?<p className="p-8 text-center text-sm">{t('جارٍ تحميل السجلات…','Loading entries…')}</p>:error?<p role="alert" className="p-4 text-sm text-red-500">{error}</p>:records.length===0?<div className="p-8 text-center text-sm text-[var(--ac-text-muted)]"><CalendarDays className="mx-auto mb-2" size={25}/>{t('لا توجد سجلات في هذه الفترة والنوع.','No records in this period and type.')}</div>:<div className="overflow-x-auto">
            <table className="w-full min-w-[900px] text-start text-xs">
                <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]"><tr>{[t('النوع','Type'),t('التاريخ','Date'),t('الطرف / البيان','Party / item'),t('السند / الرقم','Record / number'),t('الإجمالي / المبلغ','Total / amount'),t('الدفعة / الطريقة','Payment / method'),t('الحالة','Status'),t('الإجراء','Action')].map(h=><th key={h} className="px-3 py-3 text-start font-bold whitespace-nowrap">{h}</th>)}</tr></thead>
                <tbody>{dayGroups.map(([day,group])=>{
                    const editingDay=editor?.row.date===day;
                    const folded=collapsedDays.includes(day)&&!editingDay;
                    const confirmed=group.every(({row})=>row.status!=='draft'&&row.status!=='bounced');
                    const summary=Object.entries(group.reduce<Record<string,number>>((result,{type:rowType})=>{result[rowType]=(result[rowType]??0)+1;return result;},{}));
                    const parsed=new Date(day+'T00:00:00');
                    const weekday=Number.isNaN(parsed.getTime())?'':new Intl.DateTimeFormat(ar?'ar':'en',{weekday:'long'}).format(parsed);
                    return <Fragment key={day}>
                        <tr className="border-t border-[var(--ac-line)] bg-[var(--ac-accent-soft,#e3eeff)]" style={confirmed?{backgroundColor:'color-mix(in srgb, #0b8a5a 15%, var(--ac-surface))'}:undefined}>
                            <td colSpan={8} className="px-4 py-2">
                                <div className="sticky start-0 flex max-w-[calc(100vw-3rem)] flex-wrap items-center gap-2 text-sm font-bold sm:max-w-none">
                                    <button type="button" aria-expanded={!folded} aria-label={folded?t('فتح هذا اليوم','Open this day'):t('طيّ هذا اليوم','Collapse this day')} disabled={editingDay} className="grid size-7 place-items-center rounded-md text-[var(--ac-accent)] hover:bg-[var(--ac-surface)] disabled:opacity-50" onClick={()=>setCollapsedDays(current=>current.includes(day)?current.filter(value=>value!==day):[...current,day])}><ChevronDown size={16} className={folded?(ar?'rotate-90':'-rotate-90'):''}/></button>
                                    <button type="button" disabled={editingDay} className="flex flex-wrap items-center gap-2 text-start" onClick={()=>setCollapsedDays(current=>current.includes(day)?current.filter(value=>value!==day):[...current,day])}>{weekday} <bdi dir="ltr">{day.slice(8)}/{day.slice(5,7)}/{day.slice(0,4)}</bdi></button>
                                    <span className="rounded-full bg-[var(--ac-surface)] px-2 py-0.5 text-[11px] text-[var(--ac-text)]">{group.length} {t('صف','rows')}</span>
                                    {summary.map(([rowType,count])=><span key={rowType} className="inline-flex items-center gap-1 rounded-md bg-[var(--ac-surface)] px-2 py-1 text-[11px] font-normal"><span className="size-2 rounded-full" style={{backgroundColor:colors[rowType]??'var(--ac-accent)'}}/>{names[rowType]??rowType} · {count}</span>)}
                                </div>
                            </td>
                        </tr>
                        {!folded&&group.map(({row,type:rowType})=>{
                    const active=editor?.row.id===row.id&&editor.type===rowType;
                    const rowColor=colors[rowType]??'var(--ac-accent)';
                    const petty=rowType==='petty';
                    const category=petty?pettyCategory(row.kind):null;
                    const detail=petty&&row.detail===row.reference&&/^PETTY-\d{8}-[a-z_]+$/.test(row.reference??'')?null:row.detail;
                    return <Fragment key={rowType+':'+row.id}>
                        <tr className={'border-t border-[var(--ac-line)] '+(active?'bg-[var(--ac-accent-soft)]':'hover:bg-[var(--ac-surface-soft)]')} style={{backgroundColor:`color-mix(in srgb, ${rowColor} ${active?18:7}%, var(--ac-surface))`}}>
                            <td className="p-3 font-semibold whitespace-nowrap" style={{borderInlineStart:`6px solid ${rowColor}`}}><span className="inline-flex items-center gap-1.5"><span className="size-2 rounded-full" style={{backgroundColor:rowColor}}/>{names[rowType]??rowType}</span></td>
                            <td className="p-3 whitespace-nowrap"><bdi>{row.date}</bdi></td>
                            <td className="p-3">{row.name||(petty?category:rowType==='misc'?t('متفرقات','Walk-in sale'):'—')}<p className="mt-1 max-w-[240px] break-words text-[11px] text-[var(--ac-text-muted)]">{[petty?(row.name?category:null):row.kind?label(row.kind):null,detail].filter(Boolean).join(' · ')}</p></td>
                            <td className="p-3 whitespace-nowrap font-semibold">{row.number}<p className="mt-1 text-[11px] font-normal text-[var(--ac-text-muted)]">{row.check_number?t('شيك: ','Cheque: ')+row.check_number:row.line_count!=null?row.line_count+' '+t('بنود','lines'):''}</p></td>
                            <td className="p-3 whitespace-nowrap font-semibold"><bdi>{row.amount==null?'—':Number(row.amount).toLocaleString('en',{maximumFractionDigits:4})+' '+(row.currency??'')}</bdi></td>
                            <td className="p-3">{row.method?label(row.method):'—'}</td>
                            <td className="p-3 whitespace-nowrap"><span className={row.status==='bounced'?'text-red-500':row.status==='draft'?'text-amber-600':'text-[var(--ac-text-soft)]'}>{label(row.status)}</span></td>
                            <td className="sticky end-0 p-3" style={{backgroundColor:`color-mix(in srgb, ${rowColor} ${active?18:7}%, var(--ac-surface))`}}><div className="flex flex-wrap gap-1">{row.editor&&<button type="button" className={active?primary:btn} disabled={!!editor} onClick={()=>open(row,rowType)}><Pencil size={13}/>{active?t('قيد التعديل','Editing'):t('تعديل','Edit')}</button>}{row.url&&<a className={btn} href={row.url} target="_blank" rel="noreferrer"><ExternalLink size={13}/>{row.editor?t('الأصل','Original'):t('فتح السجل','Open record')}</a>}</div></td>
                        </tr>
                        {active&&<tr><td colSpan={8} className="border-b border-[var(--ac-line)] p-2 sm:p-3"><div className="sticky start-0 max-w-[calc(100vw-3rem)] sm:max-w-none">{editorPanel}</div></td></tr>}
                    </Fragment>;
                        })}
                    </Fragment>;
                })}</tbody>
            </table>
        </div>}
        {editor&&(loading||!!error||!records.some(({row,type:rowType})=>row.id===editor.row.id&&rowType===editor.type))&&<div className="p-3">{editorPanel}</div>}
        {!loading&&!error&&maxPage>1&&<footer className="flex flex-wrap items-center justify-between gap-2 border-t border-[var(--ac-line)] p-3 text-xs"><span>{t('دفعة عرض','Batch')} {pagination.page}/{maxPage} · {records.length} {t('صف','rows')}</span><div className="flex gap-2"><button type="button" className={btn} disabled={pagination.page<=1||!!editor} onClick={()=>setPage(pagination.page-1)}>{t('السابق','Previous')}</button><button type="button" className={btn} disabled={pagination.page>=maxPage||!!editor} onClick={()=>setPage(pagination.page+1)}>{t('التالي','Next')}</button></div></footer>}
    </section>;
}
