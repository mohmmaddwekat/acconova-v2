import { requestConfirmation } from '@/lib/confirmation';
import { AdminShell } from '@/layouts/AdminShell';
import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Head } from '@inertiajs/react';
import { Plus, Rocket, Trash2 } from 'lucide-react';
import { useState } from 'react';

type Release = {
    id: number; title_ar: string; title_en: string; body_ar: string | null; body_en: string | null; link_url: string | null; feature_path: string | null;
    status: 'coming_soon' | 'released'; delivery: 'notification' | 'banner' | 'both'; audience_type: 'all' | 'plans'; plan_keys: string[];
    release_at: string | null; released_at: string | null; new_days: number; banner_days: number; new_until: string | null; banner_until: string | null; notified_count: number;
};

type Form = {
    title_ar: string; title_en: string; body_ar: string; body_en: string; link_url: string; feature_path: string; status: Release['status']; delivery: Release['delivery'];
    audience_type: Release['audience_type']; plan_keys: string[]; release_at: string; new_days: string; banner_days: string;
};

const card = 'rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900';
const input = 'mt-1.5 min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm outline-none focus:border-sky-500 dark:border-slate-700 dark:bg-slate-950';
const primary = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-xl bg-sky-500 px-4 text-sm font-bold text-white shadow-sm hover:bg-sky-600 disabled:opacity-50';
const secondary = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-xl border border-slate-200 px-4 text-sm font-bold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800';
const emptyForm: Form = { title_ar: '', title_en: '', body_ar: '', body_en: '', link_url: '', feature_path: '', status: 'coming_soon', delivery: 'notification', audience_type: 'all', plan_keys: [], release_at: '', new_days: '30', banner_days: '7' };

function toLocal(value: string | null): string {
    if (! value) return '';
    const date = new Date(value);
    const pad = (number: number): string => String(number).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

export default function Releases({ adminEmail, releases: initial, plans }: { adminEmail: string; releases: Release[]; plans: { key: string; name: string }[] }) {
    const locale = useLocale();
    const ar = locale === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [releases, setReleases] = useState(initial);
    const [editing, setEditing] = useState<{ id: number | null; form: Form } | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const date = (value: string | null): string => value ? new Date(value).toLocaleDateString(locale) : '—';
    const set = <K extends keyof Form>(key: K, value: Form[K]): void => setEditing(current => current && { ...current, form: { ...current.form, [key]: value } });
    const fail = (failure: unknown): void => {
        const details = failure instanceof ApiError ? Object.values(failure.errors).flat().join(' ') : '';
        setError(details || (failure instanceof Error ? failure.message : text('تعذر التنفيذ.', 'Could not complete.')));
    };

    function open(release?: Release): void {
        setError('');
        setEditing(release ? { id: release.id, form: {
            title_ar: release.title_ar, title_en: release.title_en, body_ar: release.body_ar ?? '', body_en: release.body_en ?? '', link_url: release.link_url ?? '', feature_path: release.feature_path ?? '',
            status: release.status, delivery: release.delivery, audience_type: release.audience_type, plan_keys: release.plan_keys, release_at: toLocal(release.release_at), new_days: String(release.new_days), banner_days: String(release.banner_days),
        } } : { id: null, form: emptyForm });
    }

    async function save(): Promise<void> {
        if (! editing) return;
        setBusy(true);
        setError('');
        const { form } = editing;

        try {
            const response = await apiRequest<{ release: Release }>(editing.id ? `/admin/releases/${editing.id}` : '/admin/releases', {
                method: editing.id ? 'PUT' : 'POST',
                body: JSON.stringify({ ...form, link_url: form.link_url || null, feature_path: form.feature_path || null, release_at: form.release_at ? new Date(form.release_at).toISOString() : null, new_days: Number(form.new_days), banner_days: Number(form.banner_days) }),
            });
            setReleases(current => editing.id ? current.map(item => item.id === editing.id ? response.release : item) : [response.release, ...current]);
            setEditing(null);
        } catch (failure) {
            fail(failure);
        } finally {
            setBusy(false);
        }
    }

    async function publish(release: Release): Promise<void> {
        if (! (await requestConfirmation(text(`نشر "${release.title_ar}" الآن وإرسال الإشعار للجمهور المحدد؟`, `Publish "${release.title_en}" now and notify the audience?`)))) return;

        try {
            const response = await apiRequest<{ release: Release }>(`/admin/releases/${release.id}/publish`, { method: 'POST' });
            setReleases(current => current.map(item => item.id === release.id ? response.release : item));
        } catch (failure) {
            fail(failure);
        }
    }

    async function remove(release: Release): Promise<void> {
        if (! (await requestConfirmation(text(`حذف "${release.title_ar}"؟ الإشعارات المرسلة تبقى عند المستخدمين.`, `Delete "${release.title_en}"? Sent notifications stay with users.`)))) return;

        await apiRequest(`/admin/releases/${release.id}`, { method: 'DELETE' }).then(() => setReleases(current => current.filter(item => item.id !== release.id))).catch(fail);
    }

    const deliveryLabel = { notification: text('إشعار', 'Notification'), banner: text('شريط', 'Banner'), both: text('إشعار + شريط', 'Notification + banner') };

    return (
        <>
            <Head title={`${text('الإصدارات والإعلانات', 'Releases & announcements')} | AccoNova Admin`} />
            <AdminShell active="releases" adminEmail={adminEmail}>
                <header className="mb-6 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-[0.18em] text-sky-600 dark:text-sky-400">AccoNova Control Center</p>
                        <h1 className="mt-2 flex items-center gap-3 text-2xl font-black tracking-tight sm:text-3xl"><Rocket size={26} /> {text('الإصدارات والإعلانات', 'Releases & announcements')}</h1>
                        <p className="mt-2 max-w-3xl text-sm leading-6 text-slate-500 dark:text-slate-400">{text('أعلن عن ميزة قادمة أو أطلقها: يوصل إشعار تلقائي للجمهور المحدد (الكل أو باقات معيّنة)، مع شريط أعلى التطبيق اختيارياً، وشارة "جديد" بجانب الميزة لمدة تحددها (شهر افتراضياً).', 'Announce an upcoming feature or launch it: an automatic notification reaches the chosen audience (everyone or specific plans), with an optional banner, and a "New" badge next to the feature for as long as you set (a month by default).')}</p>
                    </div>
                    <button type="button" className={primary} onClick={() => open()}><Plus size={16} /> {text('إعلان جديد', 'New announcement')}</button>
                </header>
                {error && ! editing && <p role="alert" className="mb-3 text-sm font-semibold text-red-600">{error}</p>}

                <section className={`${card} overflow-x-auto`}>
                    <table className="w-full min-w-[820px] text-sm">
                        <thead className="border-b border-slate-100 dark:border-slate-800"><tr>{[text('الميزة', 'Feature'), text('الحالة', 'Status'), text('الجمهور', 'Audience'), text('طريقة الإيصال', 'Delivery'), text('وصل إلى', 'Reached'), text('شارة جديد حتى', 'New badge until'), ''].map((label, index) => <th key={index} className="px-4 py-3 text-start text-xs font-bold text-slate-500">{label}</th>)}</tr></thead>
                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                            {releases.length === 0 && <tr><td colSpan={7} className="p-10 text-center text-slate-500">{text('لا توجد إعلانات بعد.', 'No announcements yet.')}</td></tr>}
                            {releases.map(release => (
                                <tr key={release.id}>
                                    <td className="px-4 py-3"><strong>{ar ? release.title_ar : release.title_en}</strong>{release.feature_path && <span className="block font-mono text-[11px] text-slate-400" dir="ltr">{release.feature_path}</span>}</td>
                                    <td className="px-4 py-3"><span className={`rounded-full px-2.5 py-1 text-[11px] font-black ${release.status === 'released' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300'}`}>{release.status === 'released' ? text('أُطلقت', 'Released') : text('قريباً', 'Coming soon')}</span>{release.release_at && release.status !== 'released' && <span className="block text-[11px] text-slate-400">{date(release.release_at)}</span>}</td>
                                    <td className="px-4 py-3 text-xs">{release.audience_type === 'all' ? text('كل المشتركين', 'Everyone') : release.plan_keys.join('، ')}</td>
                                    <td className="px-4 py-3 text-xs">{deliveryLabel[release.delivery]}</td>
                                    <td className="px-4 py-3">{release.notified_count}</td>
                                    <td className="px-4 py-3 text-xs">{release.status === 'released' ? date(release.new_until) : '—'}</td>
                                    <td className="px-4 py-3"><div className="flex gap-2">
                                        {release.status === 'coming_soon' && <button type="button" className={primary} onClick={() => void publish(release)}>{text('نشر الآن', 'Publish now')}</button>}
                                        <button type="button" className={secondary} onClick={() => open(release)}>{text('تعديل', 'Edit')}</button>
                                        <button type="button" aria-label={text('حذف', 'Delete')} className={`${secondary} hover:!border-red-400 hover:!text-red-500`} onClick={() => void remove(release)}><Trash2 size={15} /></button>
                                    </div></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>

                {editing && (
                    <div className="fixed inset-0 z-50 flex overflow-y-auto bg-slate-950/60 p-4" role="dialog" aria-modal="true">
                        <form className="m-auto w-full max-w-2xl rounded-2xl bg-white p-5 shadow-2xl dark:bg-slate-900" onSubmit={event => { event.preventDefault(); void save(); }}>
                            <h2 className="text-lg font-black">{editing.id ? text('تعديل الإعلان', 'Edit announcement') : text('إعلان جديد', 'New announcement')}</h2>
                            <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                <label className="text-xs font-bold">{text('العنوان بالعربية', 'Arabic title')}<input required maxLength={140} value={editing.form.title_ar} onChange={event => set('title_ar', event.target.value)} className={input} /></label>
                                <label className="text-xs font-bold">{text('العنوان بالإنجليزية', 'English title')}<input required dir="ltr" maxLength={140} value={editing.form.title_en} onChange={event => set('title_en', event.target.value)} className={input} /></label>
                                <label className="text-xs font-bold">{text('الوصف بالعربية', 'Arabic description')}<textarea rows={2} maxLength={1000} value={editing.form.body_ar} onChange={event => set('body_ar', event.target.value)} className={`${input} py-2`} /></label>
                                <label className="text-xs font-bold">{text('الوصف بالإنجليزية', 'English description')}<textarea rows={2} dir="ltr" maxLength={1000} value={editing.form.body_en} onChange={event => set('body_en', event.target.value)} className={`${input} py-2`} /></label>
                                <label className="text-xs font-bold">{text('رابط الميزة (يفتح عند الضغط)', 'Feature link (opens on click)')}<input dir="ltr" placeholder="/app/marketplace" value={editing.form.link_url} onChange={event => set('link_url', event.target.value)} className={input} /></label>
                                <label className="text-xs font-bold">{text('مسار القائمة لشارة "جديد"', 'Menu path for the "New" badge')}<input dir="ltr" placeholder="/app/marketplace" value={editing.form.feature_path} onChange={event => set('feature_path', event.target.value)} className={input} /></label>
                                <label className="text-xs font-bold">{text('الحالة', 'Status')}<select value={editing.form.status} onChange={event => set('status', event.target.value as Form['status'])} className={input}><option value="coming_soon">{text('قريباً (تمهيد)', 'Coming soon (teaser)')}</option><option value="released">{text('أُطلقت الآن', 'Released now')}</option></select></label>
                                <label className="text-xs font-bold">{text('تاريخ الإطلاق المتوقع', 'Expected launch date')}<input type="datetime-local" value={editing.form.release_at} onChange={event => set('release_at', event.target.value)} className={input} /></label>
                                <label className="text-xs font-bold">{text('طريقة الإيصال', 'Delivery')}<select value={editing.form.delivery} onChange={event => set('delivery', event.target.value as Form['delivery'])} className={input}><option value="notification">{text('إشعار فقط', 'Notification only')}</option><option value="banner">{text('شريط فقط', 'Banner only')}</option><option value="both">{text('إشعار + شريط', 'Notification + banner')}</option></select></label>
                                <label className="text-xs font-bold">{text('الجمهور', 'Audience')}<select value={editing.form.audience_type} onChange={event => set('audience_type', event.target.value as Form['audience_type'])} className={input}><option value="all">{text('كل المشتركين', 'Everyone')}</option><option value="plans">{text('باقات معيّنة فقط', 'Selected plans only')}</option></select></label>
                                <label className="text-xs font-bold">{text('مدة شارة "جديد" (أيام)', '"New" badge duration (days)')}<input type="number" min={1} max={365} required value={editing.form.new_days} onChange={event => set('new_days', event.target.value)} className={input} /></label>
                                <label className="text-xs font-bold">{text('مدة ظهور الشريط (أيام)', 'Banner duration (days)')}<input type="number" min={1} max={90} required value={editing.form.banner_days} onChange={event => set('banner_days', event.target.value)} className={input} /></label>
                            </div>
                            {editing.form.audience_type === 'plans' && (
                                <fieldset className="mt-3"><legend className="text-xs font-bold">{text('الباقات المستهدفة (اشتراك فعّال أو تجريبي)', 'Target plans (active or trialing subscriptions)')}</legend>
                                    <div className="mt-1.5 flex flex-wrap gap-2">{plans.map(plan => <label key={plan.key} className="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-700"><input type="checkbox" className="size-4" checked={editing.form.plan_keys.includes(plan.key)} onChange={event => set('plan_keys', event.target.checked ? [...editing.form.plan_keys, plan.key] : editing.form.plan_keys.filter(key => key !== plan.key))} />{plan.name}</label>)}</div>
                                </fieldset>
                            )}
                            <p className="mt-3 rounded-xl bg-sky-50 p-3 text-xs text-sky-800 dark:bg-sky-950/30 dark:text-sky-200">{text('الإشعار يُرسل مرة واحدة عند الحفظ لكل مرحلة (قريباً ثم أُطلقت). تعديل النص لاحقاً لا يعيد الإرسال.', 'The notification is sent once per stage (coming soon, then released). Editing text later does not resend it.')}</p>
                            {error && <p role="alert" className="mt-3 text-sm font-semibold text-red-600">{error}</p>}
                            <div className="mt-5 flex gap-2"><button type="submit" disabled={busy} className={primary}>{editing.id ? text('حفظ', 'Save') : text('حفظ وإرسال', 'Save & send')}</button><button type="button" className={secondary} onClick={() => setEditing(null)}>{text('إلغاء', 'Cancel')}</button></div>
                        </form>
                    </div>
                )}
            </AdminShell>
        </>
    );
}
