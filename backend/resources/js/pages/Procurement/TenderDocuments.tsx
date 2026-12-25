import { requestConfirmation } from '@/lib/confirmation';
import { apiRequest } from '@/lib/http';
import { useEffect, useRef, useState } from 'react';

type Doc = { id:number; name:string; visibility:'internal'|'suppliers'; size:number; sha256:string; uploaded_by:number|null; created_at:string; archived_at:string|null; archived_by:number|null; archive_reason:string|null };
const field='rounded-lg border border-[var(--ac-line)] bg-[var(--ac-bg)] px-3 py-2 text-sm';
const btn='rounded-lg border border-[var(--ac-line)] px-3 py-2 text-sm disabled:opacity-50';

export default function TenderDocuments({tender, draft, canManage, ar, onChanged}:{tender:number;draft:boolean;canManage:boolean;ar:boolean;onChanged:()=>Promise<void>}) {
    const t=(a:string,e:string)=>ar?a:e;
    const path='/api/procurement/tenders/'+tender+'/documents';
    const [docs,setDocs]=useState<Doc[]|null>(null);
    const [file,setFile]=useState<File|null>(null);
    const [visibility,setVisibility]=useState<'internal'|'suppliers'>('internal');
    const [archive,setArchive]=useState<number|null>(null);
    const [reason,setReason]=useState('');
    const [busy,setBusy]=useState(false);
    const [error,setError]=useState('');
    const [notice,setNotice]=useState('');
    const input=useRef<HTMLInputElement>(null);
    useEffect(()=>{
        const ctl=new AbortController();
        apiRequest<{data:Doc[]}>(path,{signal:ctl.signal}).then(r=>{if(!ctl.signal.aborted)setDocs(r.data);}).catch(()=>{if(!ctl.signal.aborted)setError(t('تعذر تحميل المستندات','Could not load documents'));});
        return()=>ctl.abort();
    // eslint-disable-next-line react-hooks/exhaustive-deps
    },[path]);
    async function reload() {
        const r=await apiRequest<{data:Doc[]}>(path);setDocs(r.data);await onChanged();
        setNotice(t('تم الحفظ؛ أي طلب اعتماد سابق للمسودة تم إبطاله.','Saved; any previous draft approval request is superseded.'));
    }
    async function upload() {
        if(!file||busy)return;
        if(file.size>5*1024*1024){setError(t('الحد الأقصى 5 ميغابايت','Maximum 5 MiB'));return;}
        if(visibility==='suppliers'&&!(await requestConfirmation(t('سيتمكن كل مورد مدعو من تنزيل هذا الملف عند نشر المناقصة. هل تؤكد؟','All invited suppliers can download this file when published. Confirm?'))))return;
        setBusy(true);setError('');setNotice('');
        try{const form=new FormData();form.append('file',file);form.append('visibility',visibility);await apiRequest(path,{method:'POST',body:form});setFile(null);if(input.current)input.current.value='';await reload();}catch(e){setError(e instanceof Error?e.message:t('تعذر رفع المستند','Upload failed'));}finally{setBusy(false);}
    }
    async function archiveDoc() {
        if(!archive||!reason.trim()||busy)return;
        setBusy(true);setError('');setNotice('');
        try{await apiRequest(path+'/'+archive+'/archive',{method:'PATCH',body:JSON.stringify({reason})});setArchive(null);setReason('');await reload();}catch(e){setError(e instanceof Error?e.message:t('تعذرت الأرشفة','Archive failed'));}finally{setBusy(false);}
    }
    return <section className="rounded-xl border border-[var(--ac-line)] p-4 space-y-3"><h3 className="font-semibold">{t('مستندات المناقصة','Tender documents')}</h3>
        <p className="text-xs text-[var(--ac-text-muted)]">{t('PDF فقط، 5 ميغابايت لكل ملف، 20 مستنداً بما فيها المؤرشفة. المستند الداخلي لا يراه المورد، ومستند الموردين يظهر لجميع المدعوين بعد النشر وحتى الموعد النهائي. لا يمكن تغيير المستندات بعد النشر. لا يوجد فحص مضاد للفيروسات؛ استخدم ملفات موثوقة. هذه ليست مرفقات عروض الموردين.','PDF only, 5 MiB per file, 20 documents including archived versions. Internal files are not exposed to suppliers; supplier documents are available to every invited supplier after publication until the deadline. Documents cannot change after publication. No antivirus scanning; use trusted files. These are not supplier bid attachments.')}</p>
        {error&&<p role="alert" className="text-sm text-red-500">{error}</p>}{notice&&<p role="status" className="text-sm">{notice}</p>}
        {canManage&&draft&&<div className="space-y-2"><div className="flex flex-wrap gap-2"><input ref={input} type="file" accept=".pdf,application/pdf" aria-label={t('ملف PDF','PDF file')} className={field} onChange={e=>setFile(e.target.files?.[0]??null)}/><select aria-label={t('رؤية المستند','Visibility')} className={field} value={visibility} onChange={e=>setVisibility(e.target.value as 'internal'|'suppliers')}><option value="internal">{t('داخلي فقط','Internal only')}</option><option value="suppliers">{t('لكل الموردين المدعوين','All invited suppliers')}</option></select><button className={btn} type="button" disabled={busy||!file} onClick={()=>void upload()}>{t('رفع','Upload')}</button></div></div>}
        {!docs&&!error&&<p className="text-sm">{t('جار التحميل…','Loading…')}</p>}{docs?.length===0&&<p className="text-sm">{t('لا مستندات بعد.','No documents yet.')}</p>}
        {docs?.map(d=><div className="rounded-lg border border-[var(--ac-line)] p-3 space-y-1" key={d.id}><div className="flex flex-wrap items-center gap-2"><a href={path+'/'+d.id} download className="break-all text-sm text-[var(--ac-accent)] underline">{d.name}</a><span className="text-xs">{d.visibility==='internal'?t('داخلي','Internal'):t('للموردين','Suppliers')} · {Math.ceil(d.size/1024)} KB · {d.archived_at?t('مؤرشف','Archived'):t('حالي','Current')}</span>{canManage&&draft&&!d.archived_at&&<button type="button" disabled={busy} className={btn} onClick={()=>{setArchive(d.id);setReason('');}}>{t('أرشفة','Archive')}</button>}</div><p className="text-xs">{d.created_at} · {t('رفع بواسطة','Uploaded by')} #{d.uploaded_by??'—'}</p>{d.archived_at&&<p className="text-xs">{d.archived_at} · #{d.archived_by??'—'} · {d.archive_reason}</p>}
        {archive===d.id&&<div className="flex flex-wrap gap-2"><input className={field} aria-label={t('سبب الأرشفة','Archive reason')} placeholder={t('سبب الأرشفة','Archive reason')} maxLength={2000} value={reason} onChange={e=>setReason(e.target.value)}/><button className={btn} disabled={busy||!reason.trim()} type="button" onClick={()=>void archiveDoc()}>{t('تأكيد الأرشفة','Confirm archive')}</button><button className={btn} type="button" onClick={()=>setArchive(null)}>{t('إلغاء','Cancel')}</button></div>}</div>)}
    </section>;
}
