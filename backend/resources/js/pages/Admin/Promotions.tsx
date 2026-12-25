import { requestConfirmation } from '@/lib/confirmation';
import { AdminShell } from '@/layouts/AdminShell';
import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Head } from '@inertiajs/react';
import { Plus, Tag, Trash2 } from 'lucide-react';
import { useState } from 'react';

type Promotion = {
    id: number;
    code: string;
    name: string;
    type: 'percent' | 'fixed';
    value: number;
    currency: string | null;
    plan_keys: string[];
    billing_interval: string | null;
    starts_at: string | null;
    ends_at: string | null;
    max_redemptions: number | null;
    active: boolean;
    notes: string | null;
    used_count: number;
};

type Form = {
    code: string; name: string; type: 'percent' | 'fixed'; value: string; currency: string; plan_keys: string[];
    billing_interval: string; starts_at: string; ends_at: string; max_redemptions: string; active: boolean; notes: string;
};

const card = 'rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900';
const input = 'min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm outline-none transition focus:border-sky-500 focus:ring-2 focus:ring-sky-500/10 dark:border-slate-700 dark:bg-slate-950';
const primary = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-xl bg-sky-500 px-4 text-sm font-bold text-white shadow-sm hover:bg-sky-600 disabled:opacity-50';
const secondary = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-xl border border-slate-200 px-4 text-sm font-bold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800';

const emptyForm: Form = { code: '', name: '', type: 'percent', value: '10', currency: 'USD', plan_keys: [], billing_interval: '', starts_at: '', ends_at: '', max_redemptions: '', active: true, notes: '' };

function toLocal(value: string | null): string {
    if (! value) return '';
    const date = new Date(value);
    const pad = (number: number): string => String(number).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

export default function Promotions({ adminEmail, promotions: initial, plans }: { adminEmail: string; promotions: Promotion[]; plans: { key: string; name: string }[] }) {
    const locale = useLocale();
    const ar = locale === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [promotions, setPromotions] = useState(initial);
    const [editing, setEditing] = useState<{ id: number | null; form: Form } | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    function status(promotion: Promotion): { label: string; tone: string } {
        const now = Date.now();

        if (! promotion.active) return { label: text('موقوف', 'Off'), tone: 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-300' };
        if (promotion.ends_at && new Date(promotion.ends_at).getTime() < now) return { label: text('منتهي', 'Expired'), tone: 'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300' };
        if (promotion.starts_at && new Date(promotion.starts_at).getTime() > now) return { label: text('مجدول', 'Scheduled'), tone: 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300' };
        if (promotion.max_redemptions !== null && promotion.used_count >= promotion.max_redemptions) return { label: text('استُنفد', 'Used up'), tone: 'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300' };

        return { label: text('فعّال', 'Live'), tone: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' };
    }

    function open(promotion?: Promotion): void {
        setError('');
        setEditing(promotion
            ? { id: promotion.id, form: {
                code: promotion.code, name: promotion.name, type: promotion.type, value: String(promotion.value), currency: promotion.currency ?? 'USD',
                plan_keys: promotion.plan_keys, billing_interval: promotion.billing_interval ?? '', starts_at: toLocal(promotion.starts_at), ends_at: toLocal(promotion.ends_at),
                max_redemptions: promotion.max_redemptions ? String(promotion.max_redemptions) : '', active: promotion.active, notes: promotion.notes ?? '',
            } }
            : { id: null, form: emptyForm });
    }

    async function save(): Promise<void> {
        if (! editing) return;
        setBusy(true);
        setError('');
        const { form } = editing;
        const body = {
            ...form,
            value: Number(form.value),
            currency: form.type === 'fixed' ? form.currency : null,
            billing_interval: form.billing_interval || null,
            starts_at: form.starts_at ? new Date(form.starts_at).toISOString() : null,
            ends_at: form.ends_at ? new Date(form.ends_at).toISOString() : null,
            max_redemptions: form.max_redemptions ? Number(form.max_redemptions) : null,
        };

        try {
            const response = await apiRequest<{ promotion: Promotion }>(editing.id ? `/admin/promotions/${editing.id}` : '/admin/promotions', { method: editing.id ? 'PUT' : 'POST', body: JSON.stringify(body) });
            setPromotions(current => editing.id ? current.map(item => item.id === editing.id ? response.promotion : item) : [response.promotion, ...current]);
            setEditing(null);
        } catch (failure) {
            const details = failure instanceof ApiError ? Object.values(failure.errors).flat().join(' ') : '';
            setError([failure instanceof Error ? failure.message : '', details].filter(Boolean).join(' '));
        } finally {
            setBusy(false);
        }
    }

    async function remove(promotion: Promotion): Promise<void> {
        const message = promotion.used_count > 0 || promotion.active
            ? text(`حذف ${promotion.code}؟ إذا استُخدم سابقاً سيتم إيقافه فقط.`, `Delete ${promotion.code}? If it was ever used it will only be turned off.`)
            : text(`حذف ${promotion.code}؟`, `Delete ${promotion.code}?`);

        if (! (await requestConfirmation(message))) return;

        const response = await apiRequest<{ deleted: boolean }>(`/admin/promotions/${promotion.id}`, { method: 'DELETE' }).catch(() => null);

        if (response) {
            setPromotions(current => response.deleted ? current.filter(item => item.id !== promotion.id) : current.map(item => item.id === promotion.id ? { ...item, active: false } : item));
        }
    }

    const set = <K extends keyof Form>(key: K, value: Form[K]): void => setEditing(current => current && { ...current, form: { ...current.form, [key]: value } });

    return (
        <>
            <Head title={`${text('العروض وأكواد الخصم', 'Offers & promo codes')} | AccoNova Admin`} />
            <AdminShell active="promotions" adminEmail={adminEmail}>
                <header className="mb-6 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-[0.18em] text-sky-600 dark:text-sky-400">AccoNova Control Center</p>
                        <h1 className="mt-2 flex items-center gap-3 text-2xl font-black tracking-tight sm:text-3xl"><Tag size={26} /> {text('العروض وأكواد الخصم', 'Offers & promo codes')}</h1>
                        <p className="mt-2 max-w-3xl text-sm leading-6 text-slate-500 dark:text-slate-400">{text('أنشئ كود خصم (نسبة أو مبلغ ثابت) لباقات معيّنة، بمدة وعدد استخدامات. العميل يكتب الكود عند طلب الدفع اليدوي، والمبلغ المخفّض هو اللي بتراجعه وتؤكده.', 'Create a code (percentage or fixed amount) for chosen plans, with dates and a usage limit. Customers enter it when requesting a manual payment, and the discounted amount is what you review and confirm.')}</p>
                    </div>
                    <button type="button" className={primary} onClick={() => open()}><Plus size={16} /> {text('عرض جديد', 'New offer')}</button>
                </header>

                <section className={`${card} overflow-x-auto`}>
                    <table className="w-full min-w-[760px] text-sm">
                        <thead className="border-b border-slate-100 dark:border-slate-800"><tr>
                            {[text('الكود', 'Code'), text('الخصم', 'Discount'), text('ينطبق على', 'Applies to'), text('الفترة', 'Period'), text('الاستخدام', 'Used'), text('الحالة', 'Status'), ''].map((label, index) => <th key={index} className="px-4 py-3 text-start text-xs font-bold text-slate-500 dark:text-slate-400">{label}</th>)}
                        </tr></thead>
                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                            {promotions.length === 0 && <tr><td colSpan={7} className="p-10 text-center text-slate-500">{text('لا توجد عروض بعد.', 'No offers yet.')}</td></tr>}
                            {promotions.map(promotion => {
                                const state = status(promotion);

                                return (
                                    <tr key={promotion.id}>
                                        <td className="px-4 py-3"><strong className="font-mono tracking-wider" dir="ltr">{promotion.code}</strong><span className="block text-xs text-slate-500">{promotion.name}</span></td>
                                        <td className="px-4 py-3 font-bold">{promotion.type === 'percent' ? `${promotion.value}%` : `${(promotion.value / 100).toFixed(2)} ${promotion.currency}`}</td>
                                        <td className="px-4 py-3 text-xs">{promotion.plan_keys.length ? promotion.plan_keys.join('، ') : text('كل الباقات', 'All plans')}{promotion.billing_interval && ` · ${promotion.billing_interval === 'year' ? text('سنوي', 'Yearly') : text('شهري', 'Monthly')}`}</td>
                                        <td className="px-4 py-3 text-xs">{promotion.starts_at || promotion.ends_at ? `${promotion.starts_at ? new Date(promotion.starts_at).toLocaleDateString(locale) : '…'} → ${promotion.ends_at ? new Date(promotion.ends_at).toLocaleDateString(locale) : '…'}` : text('مفتوحة', 'Open')}</td>
                                        <td className="px-4 py-3">{promotion.used_count}{promotion.max_redemptions !== null && ` / ${promotion.max_redemptions}`}</td>
                                        <td className="px-4 py-3"><span className={`rounded-full px-2.5 py-1 text-[11px] font-black ${state.tone}`}>{state.label}</span></td>
                                        <td className="px-4 py-3"><div className="flex gap-2">
                                            <button type="button" className={secondary} onClick={() => open(promotion)}>{text('تعديل', 'Edit')}</button>
                                            <button type="button" aria-label={text('حذف', 'Delete')} className={`${secondary} hover:!border-red-400 hover:!text-red-500`} onClick={() => void remove(promotion)}><Trash2 size={15} /></button>
                                        </div></td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </section>

                {editing && (
                    <div className="fixed inset-0 z-50 flex overflow-y-auto bg-slate-950/60 p-4" role="dialog" aria-modal="true">
                        <form className="m-auto w-full max-w-2xl rounded-2xl bg-white p-5 shadow-2xl dark:bg-slate-900" onSubmit={event => { event.preventDefault(); void save(); }}>
                            <h2 className="text-lg font-black">{editing.id ? text('تعديل العرض', 'Edit offer') : text('عرض جديد', 'New offer')}</h2>
                            <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                <label className="text-xs font-bold">{text('الكود', 'Code')}<input required dir="ltr" maxLength={40} value={editing.form.code} onChange={event => set('code', event.target.value.toUpperCase())} className={`${input} mt-1.5 font-mono`} placeholder="RAMADAN25" /></label>
                                <label className="text-xs font-bold">{text('اسم العرض', 'Offer name')}<input required maxLength={120} value={editing.form.name} onChange={event => set('name', event.target.value)} className={`${input} mt-1.5`} /></label>
                                <label className="text-xs font-bold">{text('نوع الخصم', 'Discount type')}<select value={editing.form.type} onChange={event => set('type', event.target.value as Form['type'])} className={`${input} mt-1.5`}><option value="percent">{text('نسبة %', 'Percentage')}</option><option value="fixed">{text('مبلغ ثابت', 'Fixed amount')}</option></select></label>
                                <label className="text-xs font-bold">{editing.form.type === 'percent' ? text('النسبة %', 'Percent') : text('المبلغ (بأصغر وحدة، مثلاً 500 = 5.00)', 'Amount (minor units, e.g. 500 = 5.00)')}<input required type="number" min={1} max={editing.form.type === 'percent' ? 100 : undefined} value={editing.form.value} onChange={event => set('value', event.target.value)} className={`${input} mt-1.5`} /></label>
                                {editing.form.type === 'fixed' && <label className="text-xs font-bold">{text('العملة', 'Currency')}<input required maxLength={3} value={editing.form.currency} onChange={event => set('currency', event.target.value.toUpperCase())} className={`${input} mt-1.5`} /></label>}
                                <label className="text-xs font-bold">{text('فترة الفوترة', 'Billing period')}<select value={editing.form.billing_interval} onChange={event => set('billing_interval', event.target.value)} className={`${input} mt-1.5`}><option value="">{text('شهري وسنوي', 'Monthly & yearly')}</option><option value="month">{text('شهري فقط', 'Monthly only')}</option><option value="year">{text('سنوي فقط', 'Yearly only')}</option></select></label>
                                <label className="text-xs font-bold">{text('يبدأ (اختياري)', 'Starts (optional)')}<input type="datetime-local" value={editing.form.starts_at} onChange={event => set('starts_at', event.target.value)} className={`${input} mt-1.5`} /></label>
                                <label className="text-xs font-bold">{text('ينتهي (اختياري)', 'Ends (optional)')}<input type="datetime-local" value={editing.form.ends_at} onChange={event => set('ends_at', event.target.value)} className={`${input} mt-1.5`} /></label>
                                <label className="text-xs font-bold">{text('أقصى عدد استخدامات (اختياري)', 'Max uses (optional)')}<input type="number" min={1} value={editing.form.max_redemptions} onChange={event => set('max_redemptions', event.target.value)} className={`${input} mt-1.5`} /></label>
                                <label className="flex items-center gap-2 pt-6 text-sm font-bold"><input type="checkbox" className="size-4" checked={editing.form.active} onChange={event => set('active', event.target.checked)} /> {text('العرض فعّال', 'Offer is active')}</label>
                            </div>
                            <fieldset className="mt-3"><legend className="text-xs font-bold">{text('الباقات (بدون اختيار = كلها)', 'Plans (none selected = all)')}</legend>
                                <div className="mt-1.5 flex flex-wrap gap-2">{plans.map(plan => (
                                    <label key={plan.key} className="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-700"><input type="checkbox" className="size-4" checked={editing.form.plan_keys.includes(plan.key)} onChange={event => set('plan_keys', event.target.checked ? [...editing.form.plan_keys, plan.key] : editing.form.plan_keys.filter(key => key !== plan.key))} />{plan.name}</label>
                                ))}</div>
                            </fieldset>
                            <label className="mt-3 block text-xs font-bold">{text('ملاحظات داخلية', 'Internal notes')}<textarea rows={2} maxLength={1000} value={editing.form.notes} onChange={event => set('notes', event.target.value)} className={`${input} mt-1.5 py-2`} /></label>
                            {error && <p role="alert" className="mt-3 text-sm font-semibold text-red-600">{error}</p>}
                            <div className="mt-5 flex gap-2"><button type="submit" disabled={busy} className={primary}>{text('حفظ', 'Save')}</button><button type="button" className={secondary} onClick={() => setEditing(null)}>{text('إلغاء', 'Cancel')}</button></div>
                        </form>
                    </div>
                )}
            </AdminShell>
        </>
    );
}
