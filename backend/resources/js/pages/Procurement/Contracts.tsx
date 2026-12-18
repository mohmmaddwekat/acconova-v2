import { Head, Link } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { AppShell } from '@/layouts/AppShell';
import { useLocale } from '@/lib/i18n';
import { apiRequest } from '@/lib/http';
import { FileText } from 'lucide-react';

type Obligation = { id: number; title: string; due_on: string; status: string; resolution: string | null };
type Approval = { id: number; requested_by: number | null; request_reason: string; created_at: string };
type EventRow = { id: number; actor_id: number | null; event: string; details: Record<string, string | number | boolean | null>; created_at: string };
type History = { data: EventRow[]; current_page: number; last_page: number };
type RecordRow = { pending_approval: Approval | null; id: number; number: string; title: string; supplier_id: number; supplier_name: string; tender_id: number | null; tender_number: string | null; currency: string; value: string; reference: string | null; starts_on: string; ends_on: string; notice_days: number; status: string; notes: string | null; status_reason: string | null; expiring: boolean; late_obligations: number; obligations: Obligation[] };
type Tender = { id: number; number: string; title: string; currency: string; total: string; supplier_id: number };
type Data = { data: RecordRow[]; eligible_tenders: Tender[]; suppliers: { id: number; name: string; company_name: string | null }[]; currency: string; can_manage: boolean; can_activate: boolean; can_review: boolean; can_configure_policy: boolean; activation_required: boolean; viewer_id: number; truncated: boolean };
type Draft = { tender_id: string; supplier_id: string; title: string; reference: string; value: string; starts_on: string; ends_on: string; notice_days: number; notes: string };

const api = '/api/procurement/contracts';
const card = 'rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 sm:p-5';
const input = 'mt-1 w-full rounded-lg border border-[var(--ac-line)] bg-[var(--ac-bg)] px-3 py-2 text-sm text-[var(--ac-text)]';
const button = 'inline-flex items-center justify-center gap-2 rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 py-2 text-sm font-medium disabled:opacity-45';
const primary = button + ' border-[var(--ac-accent)] bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]';
const blank = (): Draft => ({tender_id: '', supplier_id: '', title: '', reference: '', value: '', starts_on: '', ends_on: '', notice_days: 30, notes: ''});

function HistoryPanel({path, revision, ar}: {path: string; revision: number; ar: boolean}) {
    const t = (a: string, e: string) => ar ? a : e;
    const [page, setPage] = useState(1);
    const [history, setHistory] = useState<History | null>(null);
    const [error, setError] = useState('');
    useEffect(() => {
        let cancelled = false;
        setHistory(null); setError('');
        void apiRequest<History>(path+'?page='+page).then(result => {if(!cancelled)setHistory(result);}).catch(e => {if(!cancelled)setError(e.message);});
        return () => {cancelled = true;};
    }, [path, page, revision]);
    const events: Record<string,string> = {
        created:t('إنشاء سجل العقد','Contract created'), draft_updated:t('إصدار مسودة جديد','Draft revised'),
        activation_requested:t('طلب تفعيل','Activation requested'), activation_approved:t('اعتماد التفعيل','Activation approved'),
        activation_rejected:t('رفض التفعيل','Activation rejected'), activation_superseded:t('إبطال طلب التفعيل بسبب تغيير','Activation request superseded'),
        status_changed:t('تغيير الحالة','Status changed'), obligation_added:t('إضافة التزام','Obligation added'),
        obligation_completed:t('إكمال التزام','Obligation completed'), obligation_waived:t('إعفاء التزام','Obligation waived'),
        policy_changed:t('تغيير سياسة الاعتماد','Approval policy changed'),
        attachment_added:t('إضافة مرفق','Attachment added'), attachment_archived:t('أرشفة مرفق','Attachment archived'),
    };
    const fields: Record<string,string> = {title:t('العنوان','Title'),reference:t('المرجع','Reference'),supplier_id:t('رقم المورد','Supplier ID'),tender_id:t('رقم المناقصة','Tender ID'),currency:t('العملة','Currency'),value:t('القيمة','Value'),starts_on:t('البداية','Start'),ends_on:t('النهاية','End'),notice_days:t('مهلة التجديد','Notice days'),notes:t('الشروط','Terms'),approval_id:t('رقم الطلب','Approval ID'),reason:t('السبب','Reason'),previous:t('السابق','Previous'),status:t('الحالة','Status'),required:t('الاعتماد مطلوب','Approval required'),obligation_id:t('رقم الالتزام','Obligation ID'),due_on:t('الاستحقاق','Due date')};
    const statuses: Record<string,string> = {draft:t('مسودة','Draft'),active:t('نشط','Active'),completed:t('مكتمل','Completed'),cancelled:t('ملغى','Cancelled')};
    const format = (v: string | number | boolean | null) => typeof v==='boolean' ? (v?t('نعم','Yes'):t('لا','No')) : v===null ? '—' : statuses[String(v)]??String(v);
    return <div className="space-y-2">
        {error&&<p role="alert" className="text-sm text-red-600 dark:text-red-400">{error}</p>}
        {!history&&!error&&<p className="text-xs">{t('جار التحميل…','Loading…')}</p>}
        {history?.data.length===0&&<p className="text-xs text-[var(--ac-text-muted)]">{t('لا توجد أحداث مسجلة؛ يبدأ السجل من تفعيل هذه الميزة.','No recorded events; history begins when this feature is deployed.')}</p>}
        {history?.data.map(e=><details key={e.id} className="rounded-lg border border-[var(--ac-line)] p-2 text-sm">
            <summary className="cursor-pointer">{events[e.event]??e.event} · {e.created_at} · {t('المستخدم','User')} #{e.actor_id??'—'}</summary>
            <dl className="mt-2 grid gap-1 sm:grid-cols-2">{Object.entries(e.details).map(([k,v])=><div key={k} className="min-w-0"><dt className="text-xs text-[var(--ac-text-muted)]">{fields[k]??k}</dt><dd className="whitespace-pre-wrap break-words">{format(v)}</dd></div>)}</dl>
        </details>)}
        {history&&history.last_page>1&&<div className="flex items-center gap-2"><button className={button} disabled={page<=1} onClick={()=>setPage(p=>p-1)}>{t('السابق','Previous')}</button><span className="text-xs">{history.current_page}/{history.last_page}</span><button className={button} disabled={page>=history.last_page} onClick={()=>setPage(p=>p+1)}>{t('التالي','Next')}</button></div>}
    </div>;
}

type AttachmentRow = {id:number;name:string;size:number;sha256:string;created_at:string;archived_at:string|null;archive_reason:string|null};

function AttachmentsPanel({id, editable, revision, ar, busy, action}: {id:number;editable:boolean;revision:number;ar:boolean;busy:boolean;action:(path:string,method:string,body:unknown)=>Promise<number|null>}) {
    const t = (a:string,e:string)=>ar?a:e;
    const [rows,setRows] = useState<AttachmentRow[]|null>(null);
    const [file,setFile] = useState<File|null>(null);
    const [fileVersion,setFileVersion] = useState(0);
    const [error,setError] = useState('');
    const [archive,setArchive] = useState<number|null>(null);
    const [reason,setReason] = useState('');
    const path = '/'+id+'/attachments';
    useEffect(()=>{
        let alive=true;
        setRows(null);setError('');
        void apiRequest<{data:AttachmentRow[]}>(api+path).then(r=>{if(alive)setRows(r.data);}).catch(e=>{if(alive)setError(e.message);});
        return ()=>{alive=false;};
    },[path,revision]);
    return <section className="space-y-2 border-t border-[var(--ac-line)] pt-3">
        <h3 className="font-semibold">{t('مرفقات العقد الخاصة','Private contract attachments')}</h3>
        <p className="text-xs text-[var(--ac-text-muted)]">{t('PDF فقط، 5 ميغابايت للملف، 20 إصداراً لكل عقد. تحفظ النسخ المؤرشفة وتُقفل المرفقات بعد التفعيل. لا تُرسل للموردين.','PDF only, 5 MB per file, 20 versions per contract. Archived versions remain available; attachments are locked after activation. Not shared with suppliers.')}</p>
        {error&&<p role="alert" className="text-red-600 dark:text-red-400 text-sm">{error}</p>}
        {!rows&&!error&&<p className="text-xs">{t('جار التحميل…','Loading…')}</p>}
        {rows?.length===0&&<p className="text-xs text-[var(--ac-text-muted)]">{t('لا توجد ملفات.','No files.')}</p>}
        {rows?.map(r=><div key={r.id} className="rounded-xl border border-[var(--ac-line)] p-3 text-sm space-y-2">
            <div className="flex flex-wrap justify-between gap-2"><div className="min-w-0"><strong className="break-all">{r.name}</strong><p className="text-xs text-[var(--ac-text-muted)]">{Math.max(1,Math.ceil(r.size/1024))} KB · {r.created_at} · {r.archived_at?t('مؤرشف','Archived'):t('حالي','Current')}</p></div><div className="flex gap-2"><a href={api+path+'/'+r.id} className={button}>{t('تنزيل','Download')}</a>{editable&&!r.archived_at&&<button disabled={busy} className={button} onClick={()=>{setArchive(r.id);setReason('');}}>{t('أرشفة','Archive')}</button>}</div></div>
            {r.archive_reason&&<p className="break-words text-xs">{t('سبب الأرشفة','Archive reason')}: {r.archive_reason}</p>}
            <details className="text-xs"><summary>{t('بصمة سلامة الملف','File integrity hash')}</summary><code className="break-all">{r.sha256}</code></details>
            {editable&&archive===r.id&&<form className="flex flex-wrap gap-2" onSubmit={async e=>{e.preventDefault();if(await action(path+'/'+r.id+'/archive','PATCH',{reason})){setArchive(null);setReason('');}}}><input className={input} required maxLength={2000} placeholder={t('سبب الأرشفة','Archive reason')} value={reason} onChange={e=>setReason(e.target.value)}/><button className={button} disabled={busy}>{t('تأكيد','Confirm')}</button><button type="button" className={button} onClick={()=>setArchive(null)}>{t('إلغاء','Cancel')}</button></form>}
        </div>)}
        {editable&&rows&&rows.length<20&&<form className="space-y-2" onSubmit={async e=>{e.preventDefault();if(!file)return;const body=new FormData();body.append('file',file);if(await action(path,'POST',body)){setFile(null);setFileVersion(v=>v+1);}}}>
            <label className="block text-xs">{t('إرفاق مستند PDF','Attach PDF document')}<input key={fileVersion} className={input} type="file" accept="application/pdf,.pdf" required onChange={e=>setFile(e.target.files?.[0]??null)}/></label>
            <button className={primary} disabled={busy||!file||file.size>5*1024*1024}>{t('رفع الملف','Upload file')}</button>
            {file&&file.size>5*1024*1024&&<p role="alert" className="text-xs text-red-600">{t('الملف أكبر من الحد.','The file exceeds the size limit.')}</p>}
        </form>}
        {editable&&<p className="text-xs text-[var(--ac-text-muted)]">{t('إضافة أو أرشفة ملف تبطل أي طلب تفعيل معلق. لا توجد خدمة فحص برمجيات خبيثة؛ نزّل الملفات من مصادر موثوقة فقط.','Adding or archiving a file supersedes pending activation. No malware scanning service is configured; use trusted documents only.')}</p>}
    </section>;
}

function ReminderSettings({ar}: {ar: boolean}) {
    const t = (a:string,e:string)=>ar?a:e;
    const [settings,setSettings] = useState<{enabled:boolean;obligation_days:number}|null>(null);
    const [enabled,setEnabled] = useState(false);
    const [days,setDays] = useState('7');
    const [busy,setBusy] = useState(false);
    const [error,setError] = useState('');
    const [notice,setNotice] = useState('');
    const path=api+'/reminders/settings';
    useEffect(()=>{
        let alive=true;
        void apiRequest<{enabled:boolean;obligation_days:number}>(path).then(result=>{
            if(alive){setSettings(result);setEnabled(result.enabled);setDays(String(result.obligation_days));}
        }).catch(e=>{if(alive)setError(e.message);});
        return()=>{alive=false;};
    },[path]);
    async function save(e:FormEvent) {
        e.preventDefault();
        if(busy||!settings)return;
        setBusy(true);setError('');setNotice('');
        try {
            const result=await apiRequest<{enabled:boolean;obligation_days:number}>(path,{method:'PATCH',body:JSON.stringify({enabled,obligation_days:Number(days)})});
            setSettings(result);setEnabled(result.enabled);setDays(String(result.obligation_days));
            setNotice(t('تم حفظ تفضيلات التنبيهات.','Reminder preferences saved.'));
            window.dispatchEvent(new Event('notifications-changed'));
        } catch(e) {setError(e instanceof Error?e.message:t('تعذر الحفظ','Could not save'));}
        finally{setBusy(false);}
    }
    return <section className={card+' space-y-3'}>
        <div className="flex flex-wrap justify-between gap-2"><h2 className="font-semibold">{t('تذكيراتي بالعقود والالتزامات','My contract and obligation reminders')}</h2><Link href="/app/notifications" className="text-sm text-[var(--ac-accent)] underline">{t('مركز التنبيهات','Notification center')}</Link></div>
        <p className="text-xs leading-5 text-[var(--ac-text-muted)]">{t('اختياري لهذا المستخدم في المؤسسة الحالية فقط. تنبيهات داخلية للعقود النشطة حسب مهلة التجديد المسجلة، وللالتزامات المعلقة قبل الاستحقاق وعنده وبعده. لا بريد أو رسائل للموردين.','Opt-in for this user in this workspace only. Internal reminders for active contracts based on recorded renewal notice days, and pending obligations before, on and after the due date. No supplier emails or messages.')}</p>
        {error&&<p role="alert" className="text-sm text-red-500">{error}</p>}{notice&&<p role="status" className="text-sm">{notice}</p>}
        {!settings&&!error&&<p className="text-xs">{t('جار التحميل…','Loading…')}</p>}
        {settings&&<form onSubmit={save} className="flex flex-wrap items-end gap-3">
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={enabled} onChange={e=>setEnabled(e.target.checked)} disabled={busy}/>{t('فعّل تذكيراتي الداخلية','Enable my internal reminders')}</label>
            <label className="text-xs">{t('التزام: عدد الأيام قبل الموعد','Obligation: days before due')}<input className={input+' !w-28'} type="number" required min={0} max={30} step={1} value={days} onChange={e=>setDays(e.target.value)} disabled={busy}/></label>
            <button type="submit" className={primary} disabled={busy||(settings.enabled===enabled&&String(settings.obligation_days)===days)}>{t('حفظ تفضيلاتي','Save preferences')}</button>
        </form>}
    </section>;
}

export default function Contracts() {
    const ar = useLocale() === 'ar';
    const t = (a: string, e: string) => ar ? a : e;
    const [data, setData] = useState<Data | null>(null);
    const [selected, setSelected] = useState<number | null>(null);
    const [draft, setDraft] = useState<Draft | null>(null);
    const [editing, setEditing] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [filter, setFilter] = useState('all');
    const [search, setSearch] = useState('');
    const [obligationTitle, setObligationTitle] = useState('');
    const [obligationDue, setObligationDue] = useState('');
    const [reason, setReason] = useState('');
    const [policyReason, setPolicyReason] = useState('');
    const [showPolicyHistory, setShowPolicyHistory] = useState(false);
    const [showHistory, setShowHistory] = useState(false);
    const [reviewReason, setReviewReason] = useState('');
    const [revision, setRevision] = useState(0);
    const [transition, setTransition] = useState('');
    const [resolve, setResolve] = useState<{ id: number; status: 'completed' | 'waived' } | null>(null);
    const [resolution, setResolution] = useState('');
    const active = data?.data.find(r => r.id === selected);
    const labels: Record<string, string> = {draft:t('مسودة','Draft'), active:t('نشط','Active'), completed:t('مكتمل','Completed'), cancelled:t('ملغى','Cancelled'), pending:t('معلق','Pending'), waived:t('معفى','Waived')};
    const money = (v: string, currency: string) => new Intl.NumberFormat(ar ? 'ar' : 'en', {maximumFractionDigits: 4}).format(Number(v)) + ' ' + currency;
    const reload = async () => {const contract = new URLSearchParams(window.location.search).get('contract');const result=await apiRequest<Data>(api+(contract&&/^\d+$/.test(contract)?'?contract='+contract:''));setData(result);return result;};
    useEffect(() => {void reload().then(result => {
        const contract = Number(new URLSearchParams(window.location.search).get('contract'));
        if(contract&&result.data.some(row=>row.id===contract)){setSelected(contract);return;}
        const tender = Number(new URLSearchParams(window.location.search).get('tender'));
        const found = result.eligible_tenders.find(r => r.id === tender);
        if (found && result.can_manage) setDraft({...blank(), tender_id: String(found.id), supplier_id: String(found.supplier_id), title: found.title, value: found.total});
    }).catch(e => setError(e.message));}, []);
    const action = async (path: string, method: string, body: unknown) => {
        setBusy(true);setError('');setNotice('');
        try {
            const result = await apiRequest<{data:{id:number}; approval_pending?: boolean}>(api+path,{method,body:body instanceof FormData?body:JSON.stringify(body)});
            await reload();setRevision(v=>v+1);setNotice(result.approval_pending?t('تم إرسال طلب التفعيل للمراجعة؛ العقد لا يزال مسودة.','Activation requested; the contract remains a draft.'):t('تم الحفظ','Saved'));return result.data.id;
        } catch (e) {setError(e instanceof Error ? e.message : t('تعذرت العملية','Action failed'));return null;}
        finally {setBusy(false);}
    };
    const open = (id: number) => {setSelected(id);setReviewReason('');setShowHistory(false);setDraft(null);setEditing(false);setReason('');setTransition('');setResolve(null);setResolution('');setObligationTitle('');setObligationDue('');};
    const edit = (r: RecordRow) => {
        setEditing(true);setDraft({tender_id:r.tender_id ? String(r.tender_id) : '',supplier_id:String(r.supplier_id),title:r.title,reference:r.reference??'',value:r.value,starts_on:r.starts_on,ends_on:r.ends_on,notice_days:r.notice_days,notes:r.notes??''});
    };
    const patch = (value: Partial<Draft>) => setDraft(old => old ? {...old,...value} : old);
    const save = async (e: FormEvent) => {
        e.preventDefault();if(!draft)return;
        const body={...draft,tender_id:draft.tender_id?Number(draft.tender_id):null,supplier_id:draft.supplier_id?Number(draft.supplier_id):null};
        const id=await action(editing?'/'+selected:'',editing?'PATCH':'POST',body);
        if(id)open(id);
    };
    const visible = data?.data.filter(r => (filter==='all'||filter===r.status||(filter==='expiring'&&r.expiring)) && (r.number+' '+r.title+' '+r.supplier_name).toLowerCase().includes(search.toLowerCase()))??[];

    return <AppShell><Head title={t('عقود المشتريات','Procurement contracts')}/>
        <main dir={ar?'rtl':'ltr'} className="mx-auto max-w-[1500px] space-y-4 p-4 text-[var(--ac-text)] sm:p-6">
            <header className="flex flex-wrap justify-between gap-3">
                <div><Link href="/app/purchases/tenders" className="text-xs font-semibold text-[var(--ac-accent)]">{t('المناقصات','Tenders')}</Link><h1 className="mt-1 text-2xl font-bold">{t('عقود المشتريات والالتزامات','Procurement contracts & obligations')}</h1><p className="mt-1 text-sm text-[var(--ac-text-muted)]">{t('تابع العقد بعد الترسية، وتجديده والتزاماته ومواعيد التنفيذ.','Track agreements after award, renewal dates and obligations.')}</p></div>
                {data?.can_manage && <button disabled={busy} className={primary} onClick={()=>{setSelected(null);setEditing(false);setDraft(blank());}}>+ {t('عقد جديد','New contract')}</button>}
            </header>
            {error&&<p role="alert" className={card+' border-red-500/40 text-sm'}>{error}</p>}
            {notice&&<p role="status" className={card+' text-sm text-[var(--ac-accent)]'}>{notice}</p>}
            {data && <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {[['all',t('العقود المعروضة','Listed contracts'),data.data.length],['active',t('نشطة','Active'),data.data.filter(r=>r.status==='active').length],['expiring',t('قريبة الانتهاء أو منتهية','Expiring or expired'),data.data.filter(r=>r.expiring).length],['draft',t('مسودات','Drafts'),data.data.filter(r=>r.status==='draft').length]].map(([key,label,value])=><button disabled={busy} key={String(key)} onClick={()=>setFilter(String(key))} className={card+' text-start'}><div className="text-xs text-[var(--ac-text-muted)]">{label}</div><div className="mt-1 text-2xl font-semibold">{value}</div></button>)}
            </div>}
            {data && <ReminderSettings ar={ar}/>}
            {data?.can_configure_policy&&<section className={card+' space-y-3'}>
                <h2 className="font-semibold">{t('سياسة الاعتماد الداخلي','Internal approval policy')}</h2>
                <p className="text-sm">{data.activation_required?t('التفعيل يتطلب مراجعة من مستخدم آخر مخوّل.','Activation requires independent review by an authorized user.'):t('التفعيل المباشر مسموح للمخوّلين.','Authorized users can activate directly.')}</p>
                <p className="text-xs text-[var(--ac-text-muted)]">{t('تغيير السياسة يلغي الطلبات المعلقة ولا يفعّل أي عقد تلقائياً.','Changing policy supersedes pending requests and never activates a contract automatically.')}</p>
                <form className="flex flex-wrap items-end gap-2" onSubmit={async e=>{e.preventDefault();if(await action('/policy','PATCH',{activation_required:!data.activation_required,reason:policyReason}))setPolicyReason('');}}>
                    <label className="flex-1 text-xs">{t('سبب تغيير السياسة','Policy change reason')}<input className={input} required maxLength={2000} value={policyReason} onChange={e=>setPolicyReason(e.target.value)}/></label>
                    <button className={primary} disabled={busy}>{data.activation_required?t('إيقاف شرط المراجعة','Disable independent review'):t('اشتراط المراجعة','Require independent review')}</button>
                </form>
                <button className={button} onClick={()=>setShowPolicyHistory(v=>!v)}>{showPolicyHistory?t('إخفاء سجل السياسة','Hide policy history'):t('سجل السياسة','Policy history')}</button>
                {showPolicyHistory&&<HistoryPanel path={api+'/policy/history'} revision={revision} ar={ar}/>}
            </section>}
            {draft&&<section className={card}>
                <div className="mb-3 flex justify-between"><h2 className="font-semibold">{editing?t('تعديل المسودة','Edit draft'):t('إنشاء عقد داخلي','Create internal contract record')}</h2><button className={button} disabled={busy} onClick={()=>setDraft(null)}>{t('إلغاء','Cancel')}</button></div>
                <form onSubmit={save} className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {!editing&&<label className="text-xs font-semibold">{t('مناقصة مرسّاة (اختياري)','Awarded tender (optional)')}<select value={draft.tender_id} className={input} onChange={e=>{const found=data?.eligible_tenders.find(r=>r.id===Number(e.target.value));setDraft(found?{...draft,tender_id:String(found.id),supplier_id:String(found.supplier_id),title:found.title,value:found.total}:{...draft,tender_id:'',supplier_id:'',value:''});}}><option value="">{t('عقد مستقل','Standalone contract')}</option>{data?.eligible_tenders.map(r=><option key={r.id} value={r.id}>{r.number} — {r.title}</option>)}</select></label>}
                    {!editing&&!draft.tender_id&&<label className="text-xs font-semibold">{t('المورد','Supplier')}<select required value={draft.supplier_id} onChange={e=>patch({supplier_id:e.target.value})} className={input}><option value="">{t('اختر المورد','Choose supplier')}</option>{data?.suppliers.map(r=><option key={r.id} value={r.id}>{r.company_name||r.name}</option>)}</select></label>}
                    <label className="text-xs font-semibold">{t('عنوان العقد','Contract title')}<input required maxLength={180} value={draft.title} onChange={e=>patch({title:e.target.value})} className={input}/></label>
                    <label className="text-xs font-semibold">{t('مرجع الاتفاقية','Agreement reference')}<input maxLength={120} value={draft.reference} onChange={e=>patch({reference:e.target.value})} className={input}/></label>
                    <label className="text-xs font-semibold">{t('القيمة المتفق عليها','Agreed value')} ({draft.tender_id?(data?.eligible_tenders.find(r=>r.id===Number(draft.tender_id))?.currency??active?.currency):data?.currency})<input required={!draft.tender_id} disabled={!!draft.tender_id} type="number" min="0" step="0.0001" className={input} value={draft.value} onChange={e=>patch({value:e.target.value})}/></label>
                    <label className="text-xs font-semibold">{t('بداية العقد','Start date')}<input required type="date" className={input} value={draft.starts_on} onChange={e=>patch({starts_on:e.target.value})}/></label>
                    <label className="text-xs font-semibold">{t('نهاية العقد','End date')}<input required type="date" min={draft.starts_on} className={input} value={draft.ends_on} onChange={e=>patch({ends_on:e.target.value})}/></label>
                    <label className="text-xs font-semibold">{t('التنبيه قبل النهاية (أيام)','Renewal notice (days)')}<input type="number" required min={0} max={365} className={input} value={draft.notice_days} onChange={e=>patch({notice_days:Number(e.target.value)})}/></label>
                    <label className="text-xs font-semibold sm:col-span-2 lg:col-span-3">{t('ملاحظات وشروط','Notes and terms')}<textarea maxLength={10000} rows={3} className={input} value={draft.notes} onChange={e=>patch({notes:e.target.value})}/></label>
                    <p className="text-xs text-[var(--ac-text-muted)] sm:col-span-2 lg:col-span-3">{t('العقد سجل إداري داخلي، وليس توقيعًا إلكترونيًا أو قيدًا ماليًا. قيمة الترسية والمورد يؤخذان من العرض الفائز عند الربط.','An internal administrative record, not an electronic signature or financial posting. Linked supplier and value come from the winning offer.')}</p>
                    <button disabled={busy} className={primary} type="submit">{t('حفظ المسودة','Save draft')}</button>
                </form>
            </section>}
            <div className="grid gap-4 xl:grid-cols-[1fr_1.2fr]">
                <section className={card+' min-w-0'}>
                    <div className="mb-3 flex flex-wrap gap-2"><input className={input+' mt-0 flex-1'} placeholder={t('ابحث بالعقد أو المورد','Find contract or supplier')} value={search} onChange={e=>setSearch(e.target.value)}/><select className={input+' mt-0 max-w-[180px]'} value={filter} onChange={e=>setFilter(e.target.value)}><option value="all">{t('كل الحالات','All statuses')}</option>{['draft','active','completed','cancelled','expiring'].map(key=><option key={key} value={key}>{labels[key]??t('قريب الانتهاء','Expiring')}</option>)}</select></div>
                    <div className="space-y-2">{visible.map(r=><button disabled={busy} key={r.id} className={'w-full rounded-xl border p-3 text-start '+(selected===r.id?'border-[var(--ac-accent)] bg-[var(--ac-accent-soft)]':'border-[var(--ac-line)]')} onClick={()=>open(r.id)}>
                        <div className="flex justify-between gap-2"><strong className="text-sm">{r.title}</strong><span className="text-xs">{labels[r.status]}</span></div>
                        <p className="mt-1 text-xs text-[var(--ac-text-muted)]">{r.number} · {r.supplier_name} · {money(r.value,r.currency)}</p>
                        <p className="mt-1 text-xs">{r.starts_on} — {r.ends_on}{r.expiring&&<span className="ms-2 text-amber-600 dark:text-amber-400">{t('انتبه للتجديد','Review renewal')}</span>}{r.late_obligations>0&&<span className="ms-2 text-red-600 dark:text-red-400">{r.late_obligations} {t('التزامات متأخرة','late obligations')}</span>}</p>
                    </button>)}</div>
                    {data&&visible.length===0&&<p className="p-4 text-center text-sm text-[var(--ac-text-muted)]">{t('لا توجد عقود مطابقة','No matching contracts')}</p>}
                    {data?.truncated&&<p className="mt-2 text-xs text-[var(--ac-text-muted)]">{t('القائمة تعرض أحدث 500 عقد فقط.','List limited to the latest 500 contracts.')}</p>}
                </section>
                {active?<section className={card+' space-y-4'}>
                    <div className="flex flex-wrap justify-between gap-2"><div><h2 className="text-lg font-bold">{active.title}</h2><p className="text-xs text-[var(--ac-text-muted)]">{active.number} · {active.supplier_name} · {labels[active.status]}</p></div>{data?.can_manage&&active.status==='draft'&&<button disabled={busy} className={button} onClick={()=>edit(active)}>{t('تعديل','Edit')}</button>}</div>
                    <div className="grid grid-cols-2 gap-3 text-sm"><div><p className="text-xs text-[var(--ac-text-muted)]">{t('القيمة','Value')}</p><strong>{money(active.value,active.currency)}</strong></div><div><p className="text-xs text-[var(--ac-text-muted)]">{t('مدة العقد','Contract term')}</p><strong>{active.starts_on} — {active.ends_on}</strong></div>{active.reference&&<div>{t('المرجع','Reference')}: {active.reference}</div>}{active.tender_id&&<Link className="text-[var(--ac-accent)]" href={'/app/purchases/tenders?tender='+active.tender_id}>{active.tender_number}</Link>}</div>
                    {active.notes&&<p className="whitespace-pre-wrap text-sm">{active.notes}</p>}
                    {active.status_reason&&<p className="text-xs text-[var(--ac-text-muted)]">{t('سبب آخر تغيير للحالة','Latest status reason')}: {active.status_reason}</p>}
                    <AttachmentsPanel key={active.id} id={active.id} editable={!!data?.can_manage&&active.status==='draft'} revision={revision} ar={ar} busy={busy} action={action}/>
                    <h3 className="font-semibold">{t('الالتزامات والمواعيد','Obligations & deadlines')}</h3>
                    {active.obligations.map(o=><div key={o.id} className="rounded-xl border border-[var(--ac-line)] p-3">
                        <div className="flex flex-wrap justify-between gap-2"><div><strong className="text-sm">{o.title}</strong><p className="text-xs text-[var(--ac-text-muted)]">{o.due_on} · {labels[o.status]}</p></div>
                        {data?.can_manage&&o.status==='pending'&&['draft','active'].includes(active.status)&&<div className="flex gap-1"><button disabled={busy} className={button} onClick={()=>{setResolve({id:o.id,status:'completed'});setResolution('');}}>{t('إكمال','Complete')}</button>{data.can_activate&&<button disabled={busy} className={button} onClick={()=>{setResolve({id:o.id,status:'waived'});setResolution('');}}>{t('إعفاء','Waive')}</button>}</div>}</div>
                        {o.resolution&&<p className="mt-1 text-xs">{o.resolution}</p>}
                        {resolve?.id===o.id&&<form className="mt-2 flex flex-wrap gap-2" onSubmit={async e=>{e.preventDefault();if(await action('/'+active.id+'/obligations/'+o.id,'PATCH',{status:resolve.status,resolution})){setResolve(null);setResolution('');}}}><input required maxLength={2000} className={input} placeholder={t('سبب أو تفاصيل التنفيذ','Reason or fulfillment details')} value={resolution} onChange={e=>setResolution(e.target.value)}/><button disabled={busy} className={primary}>{t('تأكيد','Confirm')}</button><button type="button" className={button} disabled={busy} onClick={()=>setResolve(null)}>{t('إلغاء','Cancel')}</button></form>}
                    </div>)}
                    {data?.can_manage&&['draft','active'].includes(active.status)&&<form className="grid gap-2 sm:grid-cols-2" onSubmit={async e=>{e.preventDefault();if(await action('/'+active.id+'/obligations','POST',{title:obligationTitle,due_on:obligationDue})){setObligationTitle('');setObligationDue('');}}}>
                        <label className="text-xs">{t('التزام جديد','New obligation')}<input required maxLength={180} className={input} value={obligationTitle} onChange={e=>setObligationTitle(e.target.value)}/></label><label className="text-xs">{t('موعد الاستحقاق','Due date')}<input required type="date" className={input} value={obligationDue} onChange={e=>setObligationDue(e.target.value)}/></label><button disabled={busy} className={button}>+ {t('إضافة التزام','Add obligation')}</button>
                    </form>}
                    {active.pending_approval&&<section className="space-y-2 rounded-xl border border-[var(--ac-line)] p-3">
                        <h3 className="font-semibold">{t('طلب تفعيل بانتظار الاعتماد','Activation awaiting approval')}</h3>
                        <p className="text-sm">{t('الطلب','Request')} #{active.pending_approval.id} · {t('المستخدم','User')} #{active.pending_approval.requested_by??'—'} · {active.pending_approval.created_at}</p>
                        <p className="whitespace-pre-wrap text-sm">{active.pending_approval.request_reason}</p>
                        <p className="text-xs text-[var(--ac-text-muted)]">{t('تعديل المسودة أو التزاماتها يبطل الطلب؛ لا يمكن اعتماد الطلب الشخصي.','Draft or obligation changes supersede this request; self-approval is prohibited.')}</p>
                        {data?.can_review&&active.pending_approval.requested_by!==null&&Number(active.pending_approval.requested_by)!==Number(data.viewer_id)&&<form className="space-y-2" onSubmit={e=>e.preventDefault()}>
                            <label className="text-xs">{t('سبب المراجعة','Review reason')}<input className={input} maxLength={2000} value={reviewReason} onChange={e=>setReviewReason(e.target.value)}/></label>
                            <div className="flex flex-wrap gap-2">{['approved','rejected'].map(decision=><button key={decision} type="button" className={decision==='approved'?primary:button} disabled={busy||!reviewReason.trim()} onClick={async()=>{if(await action('/'+active.id+'/approvals/'+active.pending_approval?.id+'/review','POST',{decision,reason:reviewReason}))setReviewReason('');}}>{decision==='approved'?t('اعتماد وتفعيل العقد','Approve and activate'):t('رفض طلب التفعيل','Reject request')}</button>)}</div>
                        </form>}
                    </section>}
                    {data?.can_activate&&['draft','active'].includes(active.status)&&<form className="space-y-2 border-t border-[var(--ac-line)] pt-3" onSubmit={async e=>{e.preventDefault();if(await action('/'+active.id+'/transition','POST',{status:transition,reason})){setTransition('');setReason('');}}}>
                        <h3 className="font-semibold">{t('تغيير الحالة الداخلية','Change internal status')}</h3>
                        <select required className={input} value={transition} onChange={e=>setTransition(e.target.value)}><option value="">{t('اختر إجراء','Choose action')}</option>{(active.status==='draft'?(active.pending_approval?['cancelled']:['active','cancelled']):['completed','cancelled']).map(s=><option key={s} value={s}>{labels[s]}</option>)}</select>
                        <input required maxLength={2000} className={input} placeholder={t('سبب التغيير','Reason for change')} value={reason} onChange={e=>setReason(e.target.value)}/><button disabled={busy} className={primary}>{transition==='active'&&data.activation_required?t('طلب الاعتماد','Request approval'):t('تأكيد الحالة','Confirm status')}</button>
                    </form>}
                    <div className="space-y-2 border-t border-[var(--ac-line)] pt-3">
                        <button className={button} onClick={()=>setShowHistory(v=>!v)}>{showHistory?t('إخفاء سجل الأحداث والإصدارات','Hide event and revision history'):t('سجل الأحداث والإصدارات','Event and revision history')}</button>
                        {showHistory&&<HistoryPanel key={active.id} path={api+'/'+active.id+'/history'} revision={revision} ar={ar}/>}
                    </div>
                </section>:<section className={card+' flex min-h-48 items-center justify-center text-sm text-[var(--ac-text-muted)]'}><FileText size={20} className="me-2"/>{t('اختر عقدًا لعرض تفاصيله','Select a contract to view details')}</section>}
            </div>
        </main>
    </AppShell>;
}
