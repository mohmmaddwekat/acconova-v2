import { AdminShell } from '@/layouts/AdminShell';
import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Select } from '@/components/ui/Select';
import { STATUS_TONES, card, hueOf, input, primary, secondary, type Options, type Pending, type Tool } from '@/features/marketplace/adminShared';
import { Head, Link } from '@inertiajs/react';
import { BadgeCheck, BookOpen, Boxes, CreditCard, Download, Plus, Search } from 'lucide-react';
import { useRef, useState } from 'react';

export default function Marketplace({ adminEmail, tools: initialTools, pending: initialPending, options }: { adminEmail: string; tools: Tool[]; pending: Pending[]; options: Options }) {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [tools, setTools] = useState(initialTools);
    const [pending, setPending] = useState(initialPending);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    const [query, setQuery] = useState('');
    const [system, setSystem] = useState('all');
    const newFile = useRef<HTMLInputElement>(null);

    async function run(action: () => Promise<{ tools?: Tool[]; pending?: Pending[]; tool_id?: number }>, done: string): Promise<number | null> {
        setBusy(true);
        setMessage('');

        try {
            const response = await action();
            if (response.tools) setTools(response.tools);
            if (response.pending) setPending(response.pending);
            setMessage(done);

            return response.tool_id ?? null;
        } catch (failure) {
            setMessage(failure instanceof ApiError ? Object.values(failure.errors).flat().join(' ') || failure.message : text('تعذر تنفيذ العملية', 'Could not complete the action'));

            return null;
        } finally {
            setBusy(false);
        }
    }

    async function upload(file: File | undefined): Promise<void> {
        if (! file) return;

        const form = new FormData();
        form.append('package', file);
        const id = await run(() => apiRequest<{ tools: Tool[]; tool_id: number }>('/admin/marketplace/upload', { method: 'POST', body: form }), text('تم رفع الحزمة وتشغيل الفحوصات الآلية', 'Package uploaded and automated checks ran'));

        if (id) window.location.assign(`/admin/marketplace/tools/${id}?tab=releases`);
    }

    const post = (url: string) => apiRequest<{ pending?: Pending[]; tools?: Tool[] }>(url, { method: 'POST' });
    const visible = tools.filter(item => (system === 'all' || item.systems.includes(system)) && `${item.name_en} ${item.name_ar ?? ''} ${item.slug}`.toLowerCase().includes(query.trim().toLowerCase()));

    return (
        <>
            <Head title={`${text('متجر الأدوات', 'Tools marketplace')} | AccoNova Admin`} />
            <AdminShell active="tools" adminEmail={adminEmail}>
                <header className="mb-6 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">{text('مكتبة الأدوات', 'Tools library')}</h1>
                        <p className="mt-1.5 max-w-3xl text-sm leading-6 text-slate-500 dark:text-slate-400">{text('ارفع حزمة ZIP فيها manifest.json، تمر بالفحوصات الآلية، ثم اعتماد الصلاحيات والوظائف، ثم النشر. لا يُقبل أي كود PHP.', 'Upload a ZIP with a manifest.json. It goes through automated checks, then permission and functional sign-off, then publishing. PHP code is never accepted.')}</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Link href="/admin/marketplace/guide" className={secondary}><BookOpen size={16} /> {text('دليل كتابة الأدوات', 'Tool authoring guide')}</Link>
                        <input ref={newFile} type="file" accept=".zip" className="hidden" onChange={event => { void upload(event.target.files?.[0]); event.target.value = ''; }} />
                        <button type="button" disabled={busy} className={primary} onClick={() => newFile.current?.click()}><Plus size={16} /> {text('أداة جديدة (ZIP)', 'New tool (ZIP)')}</button>
                    </div>
                </header>

                {message && <p role="status" className="mb-4 rounded-[10px] bg-blue-50 px-4 py-2.5 text-sm font-semibold text-blue-800 dark:bg-blue-950 dark:text-blue-200">{message}</p>}

                <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {([[text('الأدوات', 'Tools'), tools.length, Boxes], [text('منشورة', 'Live'), tools.filter(item => item.live_release_id).length, BadgeCheck], [text('إجمالي التثبيتات', 'Total installs'), tools.reduce((sum, item) => sum + item.installs_count, 0), Download], [text('دفعات بانتظار التأكيد', 'Payments to confirm'), pending.length, CreditCard]] as const).map(([label, count, StatIcon]) => (
                        <div key={label} className={`${card} flex items-center gap-3.5 p-4`}>
                            <span className="grid size-11 place-items-center rounded-xl bg-blue-50 text-blue-600 dark:bg-blue-950 dark:text-blue-300"><StatIcon size={20} /></span>
                            <div><b className="block text-2xl leading-none">{count}</b><span className="text-sm text-slate-500">{label}</span></div>
                        </div>
                    ))}
                </div>

                {pending.length > 0 && (
                    <section className={`${card} mb-5 p-5`}>
                        <h2 className="text-base font-bold">{text('طلبات دفع بانتظار التأكيد', 'Payments awaiting confirmation')}</h2>
                        <ul className="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                            {pending.map(item => (
                                <li key={item.id} className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                                    <span><strong>{item.organization}</strong> · {item.tool} · {item.plan_key}{item.cycle && ` (${item.cycle})`} · {((item.amount_minor ?? 0) / 100).toFixed(2)} {item.currency}{item.method && ` · ${item.method === 'card' ? text('بطاقة', 'Card') : text('تحويل', 'Transfer')}`}{item.reference && ` · ${item.reference}`}{item.notes && <em className="block text-xs text-slate-500">{item.notes}</em>}</span>
                                    <span className="flex gap-2">
                                        <button type="button" disabled={busy} className={primary} onClick={() => void run(() => post(`/admin/marketplace/installations/${item.id}/confirm`), text('تم تأكيد الدفع', 'Payment confirmed'))}>{text('تأكيد الدفع', 'Confirm payment')}</button>
                                        <button type="button" disabled={busy} className={secondary} onClick={() => void run(() => post(`/admin/marketplace/installations/${item.id}/reject`), text('تم الرفض', 'Rejected'))}>{text('رفض', 'Reject')}</button>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <div className="mb-3 flex flex-wrap gap-3">
                    <label className="relative min-w-60 max-w-md flex-1">
                        <Search size={16} className="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-slate-400" />
                        <input value={query} onChange={event => setQuery(event.target.value)} placeholder={text('ابحث باسم الأداة…', 'Search by tool name…')} className={`${input} ps-9`} />
                    </label>
                    <Select className={`${input} !w-48`} value={system} onChange={event => setSystem(event.target.value)} aria-label={text('النظام', 'System')}>
                        <option value="all">{text('كل الأنظمة', 'All systems')}</option>
                        {options.systems.map(code => <option key={code} value={code}>{code.toUpperCase()}</option>)}
                    </Select>
                </div>

                <section className={`${card} overflow-x-auto p-1.5`}>
                    {visible.length === 0 ? <p className="p-9 text-center text-sm text-slate-500">{tools.length === 0 ? text('لا توجد أدوات بعد. ارفع أول حزمة.', 'No tools yet. Upload your first package.') : text('لا توجد أدوات مطابقة.', 'No matching tools.')}</p> : (
                        <table className="w-full border-collapse text-sm">
                            <thead><tr>{[text('الأداة', 'Tool'), text('الحالة', 'Status'), text('الأنظمة', 'Systems'), text('الظهور', 'Visibility'), text('التثبيتات', 'Installs'), ''].map((heading, index) => <th key={index} className="whitespace-nowrap border-b border-slate-200 px-3 py-2.5 text-start text-xs font-semibold text-slate-500 dark:border-slate-700">{heading}</th>)}</tr></thead>
                            <tbody>
                                {visible.map(item => {
                                    const hue = hueOf(item.slug);

                                    return (
                                        <tr key={item.id} className="border-b border-slate-100 last:border-0 dark:border-slate-800">
                                            <td className="px-3 py-3"><div className="flex items-center gap-3"><span className="inline-grid size-10 flex-none place-items-center rounded-[28%] font-bold" style={{ background: `hsl(${hue} 80% 50% / .16)`, color: `hsl(${hue} 75% 34%)` }}>{(item.name_en || item.slug).slice(0, 1).toUpperCase()}</span><div><b>{ar ? item.name_ar || item.name_en : item.name_en}</b><div dir="ltr" className="text-start text-xs text-slate-500">{item.slug}</div></div></div></td>
                                            <td className="px-3 py-3"><span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${item.live_release_id ? STATUS_TONES.live : STATUS_TONES.draft}`}>{item.live_release_id ? text('منشورة', 'Live') : text('مسودة', 'Draft')}</span></td>
                                            <td className="px-3 py-3 text-xs text-slate-600 dark:text-slate-300">{item.systems.map(code => code.toUpperCase()).join(' · ') || '—'}</td>
                                            <td className="px-3 py-3 text-xs">{item.visibility === 'public' ? text('عامة', 'Public') : text('خاصة', 'Private')} · {item.access === 'selected' ? text('مساحات محددة', 'Selected') : text('الجميع', 'Everyone')}</td>
                                            <td className="px-3 py-3 font-semibold">{item.installs_count}</td>
                                            <td className="px-3 py-3"><div className="flex gap-2"><Link href={`/admin/marketplace/tools/${item.id}?tab=releases`} className={`${secondary} !min-h-9 !px-3`}>{text('مراجعة', 'Review')}</Link><Link href={`/admin/marketplace/tools/${item.id}`} className={`${primary} !min-h-9 !px-3`}>{text('تعديل', 'Edit')}</Link></div></td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    )}
                </section>
            </AdminShell>
        </>
    );
}
