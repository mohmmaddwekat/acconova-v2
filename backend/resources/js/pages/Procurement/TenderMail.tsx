import { useEffect, useState } from 'react';
import { apiRequest } from '@/lib/http';

type Settings = { enabled: boolean; available: boolean; can_configure: boolean; can_send: boolean };
type Recipient = { id: number; name: string; email: string|null; last_attempt: { kind: string; status: string; created_at: string }|null };
const root='/api/procurement/tenders';
const field='w-full rounded-lg border border-[var(--ac-line)] bg-[var(--ac-bg)] px-3 py-2 text-sm text-[var(--ac-text)]';
const button='rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 py-2 text-sm font-medium disabled:opacity-50';

export default function TenderMail({ar, tender, revision, invalidateLink}: {ar:boolean; tender:number|null; revision:number; invalidateLink:()=>void}) {
    const tr=(a:string,e:string)=>ar?a:e;
    const [settings,setSettings]=useState<Settings|null>(null);
    const [recipients,setRecipients]=useState<Recipient[]>([]);
    const [eligible,setEligible]=useState(false);
    const [selected,setSelected]=useState('');
    const [kind,setKind]=useState<'invitation'|'reminder'>('invitation');
    const [language,setLanguage]=useState<'ar'|'en'>(ar?'ar':'en');
    const [confirm,setConfirm]=useState(false);
    const [busy,setBusy]=useState(false);
    const [notice,setNotice]=useState('');
    const [error,setError]=useState('');
    const [refresh,setRefresh]=useState(0);
    const recipient=recipients.find(r=>String(r.id)===selected);
    useEffect(()=>{
        let live=true;
        void apiRequest<Settings>(root+'/mail/settings').then(r=>{if(live)setSettings(r);}).catch(e=>{if(live)setError(e.message);});
        return ()=>{live=false;};
    },[revision,refresh]);
    useEffect(()=>{
        let live=true;setRecipients([]);setEligible(false);setSelected('');setConfirm(false);
        if(tender&&settings?.can_send)void apiRequest<{eligible:boolean;data:Recipient[]}>(root+'/'+tender+'/mail/recipients').then(r=>{if(live){setEligible(r.eligible);setRecipients(r.data);}}).catch(e=>{if(live)setError(e.message);});
        return ()=>{live=false;};
    },[tender,revision,refresh,settings?.can_send]);
    if(!settings||(!settings.can_configure&&!settings.can_send))return error?<p role="alert" className="text-red-500 text-sm">{error}</p>:null;
    const toggle=async()=>{
        if(!settings)return;
        setBusy(true);setNotice('');setError('');
        try{setSettings(await apiRequest<Settings>(root+'/mail/settings',{method:'PATCH',body:JSON.stringify({enabled:!settings.enabled})}));}
        catch(e){setError(e instanceof Error?e.message:tr('تعذر الحفظ','Could not save'));}
        finally{setBusy(false);}
    };
    const send=async()=>{
        if(!recipient?.email||!tender||!confirm)return;
        setBusy(true);setError('');setNotice('');invalidateLink();
        try{
            await apiRequest(root+'/'+tender+'/mail/recipients/'+recipient.id,{method:'POST',body:JSON.stringify({kind,language,confirmed_email:recipient.email,replace_link:true})});
            setNotice(tr('قبلت خدمة البريد الرسالة. لم يتم تأكيد وصولها للمورد. الرابط السابق ملغى.','The mail transport accepted the message. Supplier delivery is not confirmed. The previous link is invalid.'));
        }catch(e){
            setError((e instanceof Error?e.message:tr('تعذر الإرسال','Send failed'))+' '+tr('إذا بدأت محاولة الإرسال فقد أُلغي الرابط السابق؛ حدّث الحالة أو أنشئ رابطاً يدوياً.','If a send attempt started, the previous link was invalidated; refresh the status or create a manual link.'));
        }finally{setBusy(false);setRefresh(r=>r+1);setConfirm(false);}
    };
    const states:Record<string,string>={pending:tr('محاولة غير مؤكدة','Unconfirmed attempt'),transport_accepted:tr('قبله ناقل البريد','Transport accepted'),failed_unknown:tr('فشل أو حالة غير معروفة','Failed or unknown')};
    return <section className="rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 space-y-3 text-sm">
        <div className="flex flex-wrap items-center justify-between gap-2"><h2 className="font-semibold">{tr('إرسال دعوات وتذكيرات الموردين','Supplier email invitations and reminders')}</h2>{settings.can_configure&&<button type="button" className={button} disabled={busy} onClick={()=>void toggle()}>{settings.enabled?tr('إيقاف الإرسال','Disable email'):tr('تفعيل الإرسال اليدوي','Enable manual email')}</button>}</div>
        <p className="text-[var(--ac-text-muted)]">{tr('الإرسال اختياري وعند الطلب فقط. لا توجد رسائل تلقائية. يتم إنشاء رابط جديد في كل دعوة أو تذكير، ويُلغى الرابط السابق حتى لو أخفقت خدمة البريد.','Email is opt-in and on demand only. Nothing is sent automatically. Every invitation or reminder generates a new link and revokes the previous one, even if mail transport fails.')}</p>
        {!settings.available&&<p className="text-amber-600">{tr('خدمة البريد الآمنة أو رابط HTTPS غير متاح؛ استخدم الروابط اليدوية.','Secure mail transport or HTTPS URL is unavailable; use manual links.')}</p>}
        {!settings.enabled&&<p>{tr('الإرسال غير مفعّل لهذه المؤسسة.','Email is disabled for this organization.')}</p>}
        {settings.enabled&&settings.available&&settings.can_send&&eligible&&<div className="space-y-3">
            <label className="block">{tr('المورد المدعو ولم يقدم عرضاً','Invited supplier without a response')}<select className={field} value={selected} onChange={e=>{setSelected(e.target.value);setConfirm(false);}}><option value="">{tr('اختر المورد','Select supplier')}</option>{recipients.map(r=><option key={r.id} value={r.id} disabled={!r.email}>{r.name||'#'+r.id} — {r.email||tr('بلا بريد','No email')}</option>)}</select></label>
            {recipient&&<div className="space-y-2">
                {recipient.last_attempt&&<p>{tr('آخر محاولة','Last attempt')}: {states[recipient.last_attempt.status]??recipient.last_attempt.status} · {recipient.last_attempt.created_at}</p>}
                <div className="grid sm:grid-cols-2 gap-2"><label>{tr('نوع الرسالة','Message type')}<select className={field} value={kind} onChange={e=>{setKind(e.target.value as typeof kind);setConfirm(false);}}><option value="invitation">{tr('دعوة','Invitation')}</option><option value="reminder">{tr('تذكير','Reminder')}</option></select></label><label>{tr('لغة الرسالة','Message language')}<select className={field} value={language} onChange={e=>{setLanguage(e.target.value as typeof language);setConfirm(false);}}><option value="ar">العربية</option><option value="en">English</option></select></label></div>
                <label className="flex items-start gap-2"><input className="mt-1" type="checkbox" checked={confirm} onChange={e=>setConfirm(e.target.checked)}/><span>{tr('أؤكد أن هذا البريد هو جهة الاتصال المطلوبة وأنني أوافق على إرسال رابط جديد وإلغاء السابق:','I confirm this is the intended recipient and authorize sending a new link and revoking the old one:')} <strong dir="ltr">{recipient.email}</strong></span></label>
                <button className={button} disabled={busy||!confirm||!recipient.email} onClick={()=>void send()}>{tr('إرسال الآن','Send now')}</button>
            </div>}
        </div>}
        {settings.can_send&&!eligible&&<p className="text-[var(--ac-text-muted)]">{tr('اختر مناقصة منشورة داخل الموعد لإرسال بريد لمورد مدعو.','Select an open tender within its deadline to email an invited supplier.')}</p>}
        {notice&&<p role="status">{notice}</p>}{error&&<p role="alert" className="text-red-500">{error}</p>}
    </section>;
}
