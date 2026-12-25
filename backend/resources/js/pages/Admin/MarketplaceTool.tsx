import { requestConfirmation } from '@/lib/confirmation';
import { AdminShell } from '@/layouts/AdminShell';
import { createPortal } from 'react-dom';
import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Select } from '@/components/ui/Select';
import { CHECK_LABELS, STATUS_LABELS, STATUS_TONES, card, input, isPreset, newPlan, presetFor, primary, secondary, type Options, type Pending, type Plan, type Release, type Tool } from '@/features/marketplace/adminShared';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, CircleDashed, Plus, Trash2, Upload, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

export default function MarketplaceTool({ adminEmail, tools: initialTools, toolId, options }: { adminEmail: string; tools: Tool[]; toolId: number; options: Options }) {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [tools, setTools] = useState(initialTools);
    const [tab, setTab] = useState<'details' | 'releases'>(new URLSearchParams(window.location.search).get('tab') === 'releases' ? 'releases' : 'details');
    const openId = toolId;
    const [draft, setDraft] = useState<Tool | null>(null);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    const [orgResults, setOrgResults] = useState<{ id: number; name: string }[]>([]);
    const [preview, setPreview] = useState<{ release: Release; plan: string; url: string } | null>(null);
    const previewFrame = useRef<HTMLIFrameElement>(null);
    const versionFile = useRef<HTMLInputElement>(null);

    const tool = tools.find(item => item.id === openId) ?? null;

    useEffect(() => {
        if (! preview) return undefined;

        const listener = (event: MessageEvent<{ type?: string; id?: string; capability?: string; params?: Record<string, unknown> }>): void => {
            if (event.source !== previewFrame.current?.contentWindow || event.data?.type !== 'acconova:request' || ! event.data.id) return;

            const id = event.data.id;
            const reply = (body: Record<string, unknown>): void => previewFrame.current?.contentWindow?.postMessage({ type: 'acconova:response', id, ...body }, '*');

            apiRequest<{ data: unknown }>(`/admin/marketplace/releases/${preview.release.id}/preview-gateway`, { method: 'POST', body: JSON.stringify({ capability: event.data.capability, plan: preview.plan, params: event.data.params ?? {} }) })
                .then(response => reply({ ok: true, data: response.data }))
                .catch(failure => reply({ ok: false, error: failure instanceof Error ? failure.message : 'error' }));
        };

        window.addEventListener('message', listener);

        return () => window.removeEventListener('message', listener);
    }, [preview]);

    async function openPreview(release: Release, plan: string): Promise<void> {
        const response = await apiRequest<{ url: string; tools: Tool[] }>(`/admin/marketplace/releases/${release.id}/preview`, { method: 'POST' }).catch(() => null);

        if (response) {
            setTools(response.tools);
            setPreview({ release, plan, url: response.url });
        }
    }
    const editing = draft && draft.id === tool?.id ? draft : tool;

    async function run<T extends { tools?: Tool[]; pending?: Pending[]; tool_id?: number }>(action: () => Promise<T>, done: string): Promise<void> {
        setBusy(true);
        setMessage('');

        try {
            const response = await action();
            if (response.tools) { setTools(response.tools); setDraft(null); }
            setMessage(done);
        } catch (failure) {
            setMessage(failure instanceof ApiError ? Object.values(failure.errors).flat().join(' ') || failure.message : text('تعذر تنفيذ العملية', 'Could not complete the action'));
        } finally {
            setBusy(false);
        }
    }

    type Result = { tools?: Tool[]; pending?: Pending[]; tool_id?: number };
    const post = <T extends Result = Result,>(url: string, body?: unknown): Promise<T> => apiRequest<T>(url, { method: 'POST', body: body === undefined ? undefined : JSON.stringify(body) });

    function upload(file: File | undefined, url: string): void {
        if (! file) return;
        const form = new FormData();
        form.append('package', file);
        void run(() => apiRequest<{ tools: Tool[]; tool_id: number }>(url, { method: 'POST', body: form }), text('تم رفع الحزمة وتشغيل الفحوصات الآلية', 'Package uploaded and automated checks ran'));
    }

    async function searchOrganizations(term: string): Promise<void> {
        const response = await apiRequest<{ data: { id: number; name: string }[] }>(`/admin/marketplace/organizations?q=${encodeURIComponent(term)}`).catch(() => null);
        setOrgResults(response?.data ?? []);
    }

    function patchDraft(change: Partial<Tool>): void {
        if (editing) setDraft({ ...editing, ...change });
    }

    function patchPlan(index: number, change: Partial<Plan>): void {
        if (! editing) return;
        patchDraft({ plans: editing.plans.map((plan, position) => position === index ? { ...plan, ...change } : plan) });
    }

    function save(): Promise<void> {
        if (! editing) return Promise.resolve();

        return run(() => apiRequest<{ tools: Tool[] }>(`/admin/marketplace/tools/${editing.id}`, { method: 'PUT', body: JSON.stringify({ ...editing, organization_ids: editing.organizations.map(item => item.id) }) }), text('تم حفظ الأداة', 'Tool saved'));
    }

    function publish(release: Release): void {
        const written = (ar ? release.changelog?.ar || release.changelog?.en : release.changelog?.en || release.changelog?.ar) || '';
        const notes = window.prompt(text('ملاحظات الإصدار (10 أحرف على الأقل). مأخوذة من الأداة، عدّلها إن أردت:', 'Release notes (at least 10 characters). Taken from the tool, edit if you like:'), written || `${tool?.name_en ?? ''} v${release.version}`.trim());
        if (notes) void run(() => post(`/admin/marketplace/releases/${release.id}/publish`, { notes }), text('تم النشر', 'Published'));
    }

    return (
        <>
            <Head title={`${text('متجر الأدوات', 'Tools marketplace')} | AccoNova Admin`} />
            <AdminShell active="tools" adminEmail={adminEmail}>
                <header className="mb-6">
                    <Link href="/admin/marketplace" className="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-blue-600"><ArrowLeft size={15} className="rtl:rotate-180" />{text('مكتبة الأدوات', 'Tools library')}</Link>
                    {tool && (
                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
                            <div className="flex items-center gap-3">
                                <h1 className="text-3xl font-bold tracking-tight">{ar ? tool.name_ar || tool.name_en : tool.name_en}</h1>
                                <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${tool.live_release_id ? STATUS_TONES.live : STATUS_TONES.draft}`}>{tool.live_release_id ? text('منشورة', 'Live') : text('مسودة', 'Draft')}</span>
                            </div>
                            <span dir="ltr" className="text-sm text-slate-500">{tool.slug} · {tool.installs_count} {text('تثبيت', 'installs')}</span>
                        </div>
                    )}
                </header>

                {message && <p role="status" className="mb-4 rounded-[10px] bg-blue-50 px-4 py-2.5 text-sm font-semibold text-blue-800 dark:bg-blue-950 dark:text-blue-200">{message}</p>}

                <div>

                    {editing && tool && (
                        <div className="space-y-5">
                            <div className="flex gap-1 border-b border-slate-200 dark:border-slate-700" role="tablist">
                                {([['details', text('التفاصيل والتسعير', 'Details & pricing')], ['releases', text('الإصدارات والفحوصات', 'Releases & checks')]] as const).map(([key, label]) => <button key={key} type="button" role="tab" aria-selected={tab === key} onClick={() => setTab(key)} className={`-mb-px min-h-11 whitespace-nowrap border-b-2 px-4 text-sm font-semibold ${tab === key ? 'border-blue-600 text-blue-600' : 'border-transparent text-slate-500'}`}>{label}</button>)}
                            </div>
                            {tab === 'details' && <section className={`${card} p-5`}>
                                <h2 className="text-base font-bold">{text('تفاصيل الأداة والتسعير', 'Details & pricing')}</h2>
                                <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                    <label className="text-xs font-bold">{text('الاسم (EN)', 'Name (EN)')}<input className={`${input} mt-1`} value={editing.name_en} onChange={event => patchDraft({ name_en: event.target.value })} /></label>
                                    <label className="text-xs font-bold">{text('الاسم (AR)', 'Name (AR)')}<input className={`${input} mt-1`} value={editing.name_ar ?? ''} onChange={event => patchDraft({ name_ar: event.target.value })} /></label>
                                    <label className="text-xs font-bold">{text('الوصف (EN)', 'Description (EN)')}<input className={`${input} mt-1`} value={editing.description_en ?? ''} onChange={event => patchDraft({ description_en: event.target.value })} /></label>
                                    <label className="text-xs font-bold">{text('الوصف (AR)', 'Description (AR)')}<input className={`${input} mt-1`} value={editing.description_ar ?? ''} onChange={event => patchDraft({ description_ar: event.target.value })} /></label>
                                    <label className="text-xs font-bold">{text('العملة', 'Currency')}<Select className={`${input} mt-1`} value={editing.currency} onChange={event => patchDraft({ currency: event.target.value })}>{options.currencies.map(code => <option key={code}>{code}</option>)}</Select></label>
                                    <label className="text-xs font-bold">{text('نطاق الترخيص', 'License scope')}<Select className={`${input} mt-1`} value={editing.license_scope} onChange={event => patchDraft({ license_scope: event.target.value as Tool['license_scope'] })}><option value="workspace">{text('لكل مساحة عمل', 'Per workspace')}</option><option value="user">{text('لكل مستخدم', 'Per user')}</option></Select></label>
                                    <label className="text-xs font-bold">{text('الظهور', 'Visibility')}<Select className={`${input} mt-1`} value={editing.visibility} onChange={event => patchDraft({ visibility: event.target.value as Tool['visibility'] })}><option value="private">{text('خاصة', 'Private')}</option><option value="public">{text('عامة في المتجر', 'Public in store')}</option></Select></label>
                                    <label className="text-xs font-bold">{text('من يقدر يحمّلها ويشتريها', 'Who can install & buy')}<Select className={`${input} mt-1`} value={editing.access} onChange={event => { patchDraft({ access: event.target.value as Tool['access'] }); if (event.target.value === 'selected') void searchOrganizations(''); }}><option value="everyone">{text('الجميع', 'Everyone')}</option><option value="selected">{text('مساحات عمل محددة فقط (تظهر للجميع لكن مقفلة)', 'Selected workspaces only (visible to all, locked for others)')}</option><option value="plans">{text('حسب خطة اشتراك AccoNova (تظهر للجميع لكن مقفلة لغير المشمولين)', 'By AccoNova subscription plan (visible to all, locked for others)')}</option></Select></label>
                                </div>
                                {editing.access === 'plans' && (
                                    <div className="mt-3 rounded-[10px] border border-slate-200 p-3 dark:border-slate-700">
                                        <p className="text-xs font-bold">{text('الخطط المسموح لها', 'Allowed subscription plans')}</p>
                                        <div className="mt-2 flex flex-wrap gap-2">{options.accountPlans.map(plan => (
                                            <label key={plan.key} className="flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-bold dark:border-slate-700"><input type="checkbox" checked={editing.allowed_account_plans.includes(plan.key)} onChange={event => patchDraft({ allowed_account_plans: event.target.checked ? [...editing.allowed_account_plans, plan.key] : editing.allowed_account_plans.filter(item => item !== plan.key) })} />{plan.name}</label>
                                        ))}</div>
                                        {editing.allowed_account_plans.length === 0 && <p className="mt-2 text-xs text-slate-500">{text('اختر خطة واحدة على الأقل، وإلا لن يقدر أحد على الشراء.', 'Pick at least one plan, otherwise nobody can buy it.')}</p>}
                                    </div>
                                )}
                                {editing.access === 'selected' && (
                                    <div className="mt-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                                        <p className="text-xs font-bold">{text('مساحات العمل المسموح لها', 'Allowed workspaces')}</p>
                                        <div className="mt-2 flex flex-wrap gap-2">
                                            {editing.organizations.length === 0 && <span className="text-xs text-slate-500">{text('لم تختر أحداً بعد، لن يقدر أحد على الشراء.', 'None chosen yet, nobody can buy it.')}</span>}
                                            {editing.organizations.map(item => (
                                                <button key={item.id} type="button" className="rounded-lg bg-blue-100 px-2.5 py-1 text-xs font-bold text-blue-800 dark:bg-blue-950 dark:text-blue-200" onClick={() => patchDraft({ organizations: editing.organizations.filter(other => other.id !== item.id) })}>{item.name} ✕</button>
                                            ))}
                                        </div>
                                        <input className={`${input} mt-2`} placeholder={text('ابحث عن مساحة عمل…', 'Search workspaces…')} onChange={event => void searchOrganizations(event.target.value)} />
                                        <div className="mt-2 flex flex-wrap gap-2">
                                            {orgResults.filter(item => ! editing.organizations.some(other => other.id === item.id)).map(item => (
                                                <button key={item.id} type="button" className={secondary} onClick={() => patchDraft({ organizations: [...editing.organizations, item] })}>+ {item.name}</button>
                                            ))}
                                        </div>
                                    </div>
                                )}
                                <div className="mt-5 border-t border-slate-200 pt-4 dark:border-slate-700">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <h3 className="text-sm font-bold">{text('أماكن ظهور الأداة داخل النظام', 'Where the tool appears in the system')}</h3>
                                        <a href="/admin/marketplace/guide#placements" className="text-xs font-semibold text-blue-600 hover:underline">{text('كيف تعمل الأماكن؟', 'How placements work')}</a>
                                    </div>
                                    <p className="mt-1 text-xs text-slate-500">{text('أنت من يقرر. الأداة تظهر دائماً في صفحتها بالمتجر، وهنا تختار أي صفحة تظهر فيها وبأي شكل: أعلى الصفحة، أسفلها، أو كزر في أعلى الصفحة يفتح الأداة. إلغاء التفعيل يزيلها من الموقع فوراً. لا يراها إلا العميل الذي ثبّتها وخطته تشملها.', 'You decide. The tool always has its own page in the store; here you pick which pages show it and how: above the page, below it, or as a button that opens it. Unticking removes it from the site at once. Only customers who installed it and whose plan includes it see it.')}</p>
                                    {editing.declared_placements.length > 0 && <p className="mt-1 text-xs text-slate-500">{text('الأداة تقترح: ', 'The tool suggests: ')}{editing.declared_placements.map(slot => options.placements[slot] ? text(options.placements[slot][1], options.placements[slot][0]) : slot).join('، ')}</p>}
                                    <div className="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                        {Object.entries(options.placements).map(([slot, info]) => {
                                            const rule = editing.enabled_placements.find(item => item.slot === slot);
                                            const change = (next: { slot: string; position: string }[]): void => patchDraft({ enabled_placements: next });

                                            return (
                                                <div key={slot} className={`rounded-[10px] border p-3 text-sm ${rule ? 'border-blue-300 bg-blue-50/40 dark:border-blue-500/50 dark:bg-blue-500/5' : 'border-slate-200 dark:border-slate-700'}`}>
                                                    <label className="flex cursor-pointer items-center gap-2 font-semibold"><input type="checkbox" checked={Boolean(rule)} onChange={event => change(event.target.checked ? [...editing.enabled_placements, { slot, position: slot.startsWith('form.') ? 'inline' : 'bottom' }] : editing.enabled_placements.filter(item => item.slot !== slot))} />{text(info[1], info[0])}</label>
                                                    <span className="mt-1 block text-xs text-slate-500">{text(info[5], info[4])}</span>
                                                    {slot.startsWith('form.') ? <p className="mt-2 text-xs font-semibold text-slate-600 dark:text-slate-300">{text('داخل النموذج، بجانب الحقل', 'Inside the form, next to the field')}</p> : <Select className={`${input} mt-2 ${rule ? '' : 'opacity-50'}`} value={rule?.position ?? 'bottom'} disabled={! rule} aria-label={text('الموضع', 'Position')} onChange={event => change(editing.enabled_placements.map(item => item.slot === slot ? { ...item, position: event.target.value } : item))}>
                                                        {options.positions.filter(position => position !== 'inline').map(position => <option key={position} value={position}>{position === 'top' ? text('أعلى الصفحة', 'Top of page') : position === 'bottom' ? text('أسفل الصفحة', 'Bottom of page') : text('زر في أعلى الصفحة يفتح الأداة', 'Button that opens the tool')}</option>)}
                                                    </Select>}
                                                    <a href={info[3] ?? '/app'} target="_blank" rel="noreferrer" className="mt-2 inline-block text-xs font-semibold text-blue-600 hover:underline">{text('شاهد الصفحة', 'Open page')}</a>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>
                                <div className="mt-5 border-t border-slate-200 pt-4 dark:border-slate-700"><h3 className="text-sm font-bold">{text('التصنيف والصلاحيات', 'Classification & permissions')}</h3></div>
                                <fieldset className="mt-3"><legend className="text-xs font-bold">{text('الأنظمة', 'Systems')}</legend>
                                    <div className="mt-1.5 flex flex-wrap gap-2">{options.systems.map(code => (
                                        <label key={code} className="flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-bold dark:border-slate-700"><input type="checkbox" checked={editing.systems.includes(code)} onChange={event => patchDraft({ systems: event.target.checked ? [...editing.systems, code] : editing.systems.filter(item => item !== code) })} />{code.toUpperCase()}</label>
                                    ))}</div>
                                </fieldset>
                                <p className="mt-3 text-xs text-slate-500">{text('الصلاحيات المطلوبة', 'Requested permissions')}: {tool.permissions.join(', ') || '—'}</p>

                                <h3 className="mt-5 border-t border-slate-200 pt-4 text-sm font-bold dark:border-slate-700">{text('الخطط والميزات', 'Plans & features')}</h3>
                                <div className="mt-2 space-y-3">
                                    {editing.plans.map((plan, index) => (
                                        <div key={index} className="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                                            <div className="grid gap-2 sm:grid-cols-4">
                                                <label className="text-xs font-bold">{text('المفتاح', 'Key')}<input dir="ltr" className={`${input} mt-1`} value={plan.key} onChange={event => patchPlan(index, { key: event.target.value.toLowerCase() })} /></label>
                                                <label className="text-xs font-bold">{text('الاسم (EN)', 'Name (EN)')}<input className={`${input} mt-1`} value={plan.name_en} onChange={event => patchPlan(index, { name_en: event.target.value })} /></label>
                                                <label className="text-xs font-bold">{text('الاسم (AR)', 'Name (AR)')}<input className={`${input} mt-1`} value={plan.name_ar ?? ''} onChange={event => patchPlan(index, { name_ar: event.target.value })} /></label>
                                                <label className="text-xs font-bold">{text('نوع الفوترة', 'Billing type')}<Select className={`${input} mt-1`} value={plan.billing_type} onChange={event => { const type = event.target.value as Plan['billing_type']; patchPlan(index, { billing_type: type, ...(! plan.name_en || isPreset(plan) ? presetFor(type, editing.plans.filter((_, position) => position !== index).map(item => item.key)) : {}) }); }}><option value="free">{text('مجاني', 'Free')}</option><option value="once">{text('مرة واحدة', 'One-time')}</option><option value="subscription">{text('اشتراك', 'Subscription')}</option></Select></label>
                                                {plan.billing_type === 'subscription' && <>
                                                    <label className="text-xs font-bold">{text('شهري', 'Monthly')}<input type="number" min={0} step="0.01" className={`${input} mt-1`} value={plan.monthly} onChange={event => patchPlan(index, { monthly: Number(event.target.value) })} /></label>
                                                    <label className="text-xs font-bold">{text('سنوي', 'Yearly')}<input type="number" min={0} step="0.01" className={`${input} mt-1`} value={plan.yearly} onChange={event => patchPlan(index, { yearly: Number(event.target.value) })} /></label>
                                                    <label className="text-xs font-bold">{text('أيام التجربة', 'Trial days')}<input type="number" min={0} max={90} className={`${input} mt-1`} value={plan.trial_days} onChange={event => patchPlan(index, { trial_days: Number(event.target.value) })} /></label>
                                                </>}
                                                {plan.billing_type === 'once' && <label className="text-xs font-bold">{text('السعر', 'Price')}<input type="number" min={0} step="0.01" className={`${input} mt-1`} value={plan.once} onChange={event => patchPlan(index, { once: Number(event.target.value) })} /></label>}
                                            </div>
                                            <div className="mt-2 flex flex-wrap items-center gap-2">
                                                {editing.features.map(feature => (
                                                    <label key={feature.key} className="flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-xs dark:border-slate-700"><input type="checkbox" checked={plan.feature_keys.includes(feature.key)} onChange={event => patchPlan(index, { feature_keys: event.target.checked ? [...plan.feature_keys, feature.key] : plan.feature_keys.filter(item => item !== feature.key) })} />{ar ? feature.name_ar || feature.name_en : feature.name_en}</label>
                                                ))}
                                                <button type="button" aria-label={text('حذف الخطة', 'Remove plan')} className={`${secondary} ms-auto !min-h-8 !px-2`} onClick={() => patchDraft({ plans: editing.plans.filter((_, position) => position !== index) })}><Trash2 size={14} /></button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                                <div className="mt-4 flex gap-2">
                                    <button type="button" className={secondary} onClick={() => patchDraft({ plans: [...editing.plans, newPlan(editing.plans.map(item => item.key))] })}><Plus size={15} /> {text('خطة', 'Plan')}</button>
                                    <button type="button" disabled={busy || ! draft} className={primary} onClick={() => void save()}>{text('حفظ', 'Save')}</button>
                                </div>
                            </section>}

                            {tab === 'releases' && <section className={`${card} p-5`}>
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h2 className="text-base font-bold">{text('الإصدارات والفحوصات', 'Releases & checks')}</h2>
                                    <span className="flex gap-2">
                                        <input ref={versionFile} type="file" accept=".zip" className="hidden" onChange={event => { upload(event.target.files?.[0], `/admin/marketplace/tools/${tool.id}/upload`); event.target.value = ''; }} />
                                        <button type="button" disabled={busy} className={secondary} onClick={() => versionFile.current?.click()}><Upload size={15} /> {text('رفع إصدار جديد', 'Upload new version')}</button>
                                        <button type="button" disabled={busy || tool.releases.filter(item => item.status === 'previous').length === 0} className={secondary} onClick={async () => { if ((await requestConfirmation(text('الرجوع للإصدار السابق؟', 'Roll back to the previous version?')))) void run(() => post(`/admin/marketplace/tools/${tool.id}/rollback`), text('تم الرجوع للإصدار السابق', 'Rolled back')); }}>{text('تراجع', 'Roll back')}</button>
                                    </span>
                                </div>
                                <div className="mt-3 space-y-3">
                                    {tool.releases.map(release => (
                                        <div key={release.id} className="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <strong>v{release.version} <span className={`ms-2 rounded-full px-2.5 py-0.5 text-xs font-semibold ${STATUS_TONES[release.status] ?? STATUS_TONES.draft}`}>{STATUS_LABELS[release.status] ? text(STATUS_LABELS[release.status][0], STATUS_LABELS[release.status][1]) : release.status}</span></strong>
                                                <span className="flex flex-wrap gap-2">
                                                    <button type="button" disabled={busy} className={secondary} onClick={() => router.visit(`/admin/marketplace/releases/${release.id}/editor`)}>{text('تعديل الملفات', 'Edit files')}</button>
                                                    <button type="button" disabled={busy || tool.plans.length === 0} className={secondary} onClick={() => void openPreview(release, tool.plans[0].key)}>{text('معاينة تجريبية', 'Test preview')}</button>
                                                    <button type="button" disabled={busy} className={secondary} onClick={() => void run(() => post(`/admin/marketplace/releases/${release.id}/check`), text('أُعيد تشغيل الفحوصات', 'Checks re-run'))}>{text('إعادة الفحص', 'Re-run checks')}</button>
                                                    {['draft', 'awaiting', 'failed', 'ready'].includes(release.status) && <>
                                                        <button type="button" disabled={busy || release.checks.perm?.status === 'passed'} className={secondary} onClick={() => void run(() => post(`/admin/marketplace/releases/${release.id}/approve-permissions`), text('تم اعتماد الصلاحيات', 'Permissions approved'))}>{text('اعتماد الصلاحيات', 'Approve permissions')}</button>
                                                        <button type="button" disabled={busy || ! release.previewed || release.checks.func?.status === 'passed'} title={release.previewed ? undefined : text('جرّب المعاينة أولاً', 'Try the preview first')} className={secondary} onClick={() => void run(() => post(`/admin/marketplace/releases/${release.id}/approve-functional`), text('تم اعتماد الوظائف', 'Functional sign-off recorded'))}>{text('اعتماد الوظائف', 'Sign off functional')}</button>
                                                        <button type="button" disabled={busy || release.status !== 'ready'} className={primary} onClick={() => publish(release)}>{text('نشر', 'Publish')}</button>
                                                    </>}
                                                </span>
                                            </div>
                                            <ul className="mt-3 grid gap-2 text-xs sm:grid-cols-2">
                                                {Object.keys(CHECK_LABELS).map(key => {
                                                    const check = release.checks[key];
                                                    const state = check?.status ?? 'pending';
                                                    const tone = state === 'passed' ? 'bg-emerald-50 text-emerald-700' : state === 'failed' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700';

                                                    return (
                                                        <li key={key} className="flex items-start gap-2 rounded-[10px] border border-slate-200 p-2.5 dark:border-slate-700">
                                                            <span className={`grid size-5 flex-none place-items-center rounded-full ${tone}`}>{state === 'passed' ? <Check size={12} /> : state === 'failed' ? <X size={12} /> : <CircleDashed size={12} />}</span>
                                                            <span className="min-w-0"><b className="block font-semibold">{text(CHECK_LABELS[key][0], CHECK_LABELS[key][1])}</b>{check?.detail && <span className="block break-words text-slate-500">{check.detail}</span>}</span>
                                                        </li>
                                                    );
                                                })}
                                            </ul>
                                            {release.notes && <p className="mt-2 text-xs text-slate-500">{release.notes}</p>}
                                        </div>
                                    ))}
                                </div>
                            </section>}
                        </div>
                    )}
                </div>
            {preview && tool && createPortal(
                    <div className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/70 p-4" role="dialog" aria-modal="true">
                        <div className="flex h-[88vh] w-full max-w-5xl flex-col rounded-2xl bg-white p-4 text-slate-900 dark:bg-slate-900 dark:text-slate-100">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <strong>{text('معاينة تجريبية', 'Test preview')} · v{preview.release.version} <span className="text-xs font-normal text-slate-500">{text('بيانات وهمية فقط', 'Demo data only')}</span></strong>
                                <span className="flex items-center gap-2">
                                    <Select className={input} value={preview.plan} onChange={event => setPreview({ ...preview, plan: event.target.value })}>{tool.plans.map(plan => <option key={plan.key} value={plan.key}>{plan.name_en}</option>)}</Select>
                                    <button type="button" className={secondary} onClick={() => setPreview(null)}>{text('إغلاق', 'Close')}</button>
                                </span>
                            </div>
                            <iframe key={preview.plan} ref={previewFrame} title="preview" src={preview.url} sandbox="allow-scripts" referrerPolicy="no-referrer" className="mt-3 w-full flex-1 rounded-xl border border-slate-200 bg-white" />
                        </div>
                    </div>,
                    document.body,
                )}
            </AdminShell>
        </>
    );
}
