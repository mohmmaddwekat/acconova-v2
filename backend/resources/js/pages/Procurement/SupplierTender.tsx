import { Head } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';

export type TenderItem = { description: string; quantity: string | number; product_id?: number | null };
export type Proposal = { unit_prices?: string[]; technical: string; delivery_days: number; warranty_months: number; payment_terms: string };
export type PortalTender = { number: string; type: string; title: string; requirements: string; currency: string; deadline: string; items: TenderItem[] };

const field = 'w-full rounded-lg border border-[var(--ac-line)] bg-[var(--ac-bg)] px-3 py-2 text-sm text-[var(--ac-text)]';

export function ProposalForm({ tender, onSubmit, busy, ar, allowAttachment = false }: { tender: PortalTender; onSubmit: (proposal: Proposal, attachment?: File | null) => Promise<void>; busy: boolean; ar: boolean; allowAttachment?: boolean }) {
    const text = (a: string, e: string) => ar ? a : e;
    const [prices, setPrices] = useState(tender.items.map(() => ''));
    const [technical, setTechnical] = useState('');
    const [delivery, setDelivery] = useState('0');
    const [warranty, setWarranty] = useState('0');
    const [terms, setTerms] = useState('');
    const [attachment, setAttachment] = useState<File | null>(null);
    const [attachmentError, setAttachmentError] = useState('');
    const rfi = tender.type === 'rfi';
    const total = tender.items.reduce((sum, item, i) => sum + Number(item.quantity) * Number(prices[i] || 0), 0);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (attachmentError) return;
        void onSubmit({ ...(rfi ? {} : { unit_prices: prices }), technical, delivery_days: Number(delivery), warranty_months: Number(warranty), payment_terms: terms }, attachment);
    };

    return <form onSubmit={submit} className="space-y-4">
        {!rfi && <div className="overflow-x-auto"><table className="w-full text-start text-sm"><thead className="text-[var(--ac-text-muted)]"><tr>
            <th className="p-2 text-start">{text('البند','Item')}</th><th className="p-2 text-start">{text('الكمية','Qty')}</th><th className="p-2 text-start">{text('سعر الوحدة','Unit price')} ({tender.currency})</th>
        </tr></thead><tbody>{tender.items.map((item, index) => <tr key={index} className="border-t border-[var(--ac-line)]">
            <td className="p-2">{item.description}</td><td className="p-2">{item.quantity}</td>
            <td className="p-2"><input aria-label={text('سعر','Price')+' '+item.description} required type="number" min="0" max="100000000" step="0.0001" className={field+' min-w-24'} value={prices[index]} onChange={event => setPrices(old => old.map((p,i) => i === index ? event.target.value : p))}/></td>
        </tr>)}</tbody></table><p className="mt-3 text-end font-semibold">{text('الإجمالي','Total')}: {total.toLocaleString(undefined,{maximumFractionDigits:4})} {tender.currency}</p></div>}
        <label className="block text-sm">{text('العرض الفني والمواصفات','Technical proposal')}<textarea required rows={5} maxLength={20000} className={field+' mt-1'} value={technical} onChange={event=>setTechnical(event.target.value)}/></label>
        <div className="grid gap-3 sm:grid-cols-2">
            <label className="text-sm">{text('أيام التسليم','Delivery days')}<input required type="number" min={0} max={3650} className={field+' mt-1'} value={delivery} onChange={event=>setDelivery(event.target.value)}/></label>
            <label className="text-sm">{text('الضمان بالأشهر','Warranty months')}<input required type="number" min={0} max={1200} className={field+' mt-1'} value={warranty} onChange={event=>setWarranty(event.target.value)}/></label>
        </div>
        <label className="block text-sm">{text('شروط الدفع','Payment terms')}<textarea required maxLength={2000} rows={2} className={field+' mt-1'} value={terms} onChange={event=>setTerms(event.target.value)}/></label>
        {allowAttachment && <div className="space-y-1"><label className="block text-sm">{text('مرفق العرض الاختياري (PDF، حتى 2 ميغابايت)','Optional offer attachment (PDF, up to 2 MiB)')}
            <input type="file" className={field+' mt-1'} accept=".pdf,application/pdf" disabled={busy} onChange={event=>{
                const file = event.target.files?.[0] ?? null;
                setAttachment(file);
                setAttachmentError(file && (file.size > 2097152 || !file.name.toLowerCase().endsWith('.pdf')) ? text('اختر ملف PDF حتى 2 ميغابايت','Choose a PDF up to 2 MiB') : '');
            }}/>
        </label><p className="text-xs text-[var(--ac-text-muted)]">{text('يحفظ المرفق مشفراً ويصبح قابلاً للتنزيل للمصرح لهم فقط بعد إغلاق المناقصة. لا يمكنك تغييره بعد الإرسال، ولا يوجد فحص مضاد للفيروسات.','The attachment is stored encrypted and is downloadable only by authorized staff after closing. It cannot be changed after submission; no antivirus scanning.')}</p>{attachmentError && <p role="alert" className="text-sm text-red-500">{attachmentError}</p>}</div>}
        <button type="submit" disabled={busy || !!attachmentError} className="rounded-lg bg-[var(--ac-accent-solid)] px-4 py-3 text-sm font-semibold text-[var(--ac-accent-solid-text)] disabled:opacity-50">{text('إرسال العرض النهائي','Submit final offer')}</button>
    </form>;
}

export default function SupplierTender({ tender, submitted, accepting, submitUrl, documents = [] }: { tender: PortalTender; submitted: boolean; accepting: boolean; submitUrl: string; documents?: {id:number;name:string;size:number;url:string}[] }) {
    const locale = useLocale();
    const [ar,setAr] = useState(locale === 'ar');
    const [done,setDone] = useState(submitted);
    const [busy,setBusy] = useState(false);
    const [error,setError] = useState('');
    const text = (a: string, e: string) => ar ? a : e;
    return <main dir={ar?'rtl':'ltr'} className="min-h-screen bg-[var(--ac-bg)] p-4 text-[var(--ac-text)] sm:p-10">
        <Head title={tender.number+' — AccoNova'}/>
        <div className="mx-auto max-w-3xl space-y-5">
            <header className="flex items-center justify-between"><b className="text-xl">AccoNova</b><button type="button" onClick={()=>setAr(!ar)} className={field+' !w-auto'}>{ar?'English':'العربية'}</button></header>
            <section className="rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-6">
                <p className="text-xs text-[var(--ac-text-muted)]">{tender.number} · {tender.type.toUpperCase()}</p>
                <h1 className="my-2 text-2xl font-semibold">{tender.title}</h1>
                <p className="text-sm">{text('آخر موعد','Deadline')}: {tender.deadline}</p>
                <p className="mt-4 whitespace-pre-wrap text-sm">{tender.requirements}</p>
                {documents.length>0&&<section className="mt-4 space-y-2"><h2 className="font-semibold">{text('مستندات المناقصة للموردين','Tender documents for suppliers')}</h2>{documents.map(d=><a key={d.id} className="block break-all rounded-lg border border-[var(--ac-line)] p-3 text-sm text-[var(--ac-accent)] underline" href={d.url} download rel="noreferrer">{d.name} · {Math.ceil(d.size/1024)} KB</a>)}<p className="text-xs">{text('نزّل المستندات من هذا الرابط الخاص قبل الموعد النهائي.','Download these files through this private invitation before the deadline.')}</p></section>}
                <ul className="mt-4 list-disc ps-5 text-sm">{tender.items.map((item,i)=><li key={i}>{item.description} × {item.quantity}</li>)}</ul>
            </section>
            <section className="rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-6">
                {done ? <p role="status" className="text-sm font-semibold">{text('تم استلام عرضك بنجاح. لا يمكن تعديل العرض بعد الإرسال.','Your offer was received. Submitted offers cannot be changed.')}</p> : !accepting ? <p>{text('انتهت فترة استقبال العروض.','Submissions are closed.')}</p> : <>
                    <h2 className="mb-4 text-lg font-semibold">{text('تقديم عرض المورد','Supplier offer')}</h2>
                    {error && <p role="alert" className="mb-3 text-red-500">{error}</p>}
                    <ProposalForm tender={tender} busy={busy} ar={ar} allowAttachment onSubmit={async (proposal, attachment)=>{
                        setBusy(true);setError('');
                        try {
                            let body: FormData | string = JSON.stringify(proposal);
                            if (attachment) {
                                const form = new FormData();
                                proposal.unit_prices?.forEach(price=>form.append('unit_prices[]', price));
                                form.append('technical', proposal.technical);
                                form.append('delivery_days', String(proposal.delivery_days));
                                form.append('warranty_months', String(proposal.warranty_months));
                                form.append('payment_terms', proposal.payment_terms);
                                form.append('attachment', attachment);
                                body = form;
                            }
                            await apiRequest(submitUrl,{method:'POST',body});setDone(true);
                        }
                        catch(e){setError(e instanceof Error?e.message:text('تعذر الإرسال','Submission failed'));}
                        finally{setBusy(false);}
                    }}/>
                </>}
            </section>
        </div>
    </main>;
}
