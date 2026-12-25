import { requestConfirmation } from '@/lib/confirmation';
import { ModalPortal } from '@/components/feedback/ModalPortal';
import { AdminShell } from '@/layouts/AdminShell';
import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Head, router } from '@inertiajs/react';
import { Briefcase, Copy, Link2, Pencil, Plus, Printer, Trash2, UserPlus } from 'lucide-react';
import { useState } from 'react';

type Staff = {
    id: number;
    name: string;
    email: string | null;
    department: string;
    job_title: string | null;
    base_salary_minor: number;
    currency: string;
    starts_on: string | null;
    status: 'active' | 'inactive';
    referral_code: string;
    referral_url: string;
    commission_type: 'percent' | 'fixed';
    commission_rate_bp: number;
    commission_fixed_minor: number;
    commission_months: number | null;
    notes: string | null;
    organizations_count: number;
};

type Assignment = {
    organization_id: number;
    organization: string;
    staff_id: number;
    staff: string;
    source: 'manual' | 'referral';
    assigned_at: string;
};

type Commission = {
    id: number;
    staff_id: number;
    staff: string;
    organization: string;
    base_amount_minor: number;
    commission_minor: number;
    currency: string;
    status: 'approved' | 'paid' | 'void';
    earned_at: string;
};

type PayrollRow = {
    staff_id: number;
    name: string;
    department: string;
    status: string;
    currency: string;
    base_minor: number;
    commissions_minor: number;
    adjustments_minor: number;
    total_minor: number;
    commission_count: number;
    foreign_currency_count: number;
    paid_at: string | null;
    adjustments: { id: number; label: string; amount_minor: number }[];
};

type Props = {
    adminEmail: string;
    month: string;
    staff: Staff[];
    assignments: Assignment[];
    organizations: { id: number; name: string }[];
    commissions: Commission[];
    payroll: PayrollRow[];
    defaults: { commission_rate: string; commission_months: string; currency: string };
};

type Tab = 'team' | 'assignments' | 'commissions' | 'payroll';

type StaffForm = {
    name: string;
    email: string;
    department: string;
    job_title: string;
    base_salary: string;
    currency: string;
    starts_on: string;
    status: string;
    commission_type: string;
    commission_rate: string;
    commission_fixed: string;
    commission_months: string;
    notes: string;
};

const card = 'rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900';
const input = 'min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-900 outline-none transition focus:border-sky-500 focus:ring-2 focus:ring-sky-500/10 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100';
const primary = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-xl bg-sky-500 px-4 text-sm font-bold text-white shadow-sm transition hover:bg-sky-600 disabled:cursor-not-allowed disabled:opacity-50';
const secondary = 'inline-flex min-h-9 items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-3 text-xs font-bold transition hover:border-sky-400 hover:bg-sky-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800';
const th = 'px-4 py-3 text-start text-xs font-bold text-slate-500 dark:text-slate-400';
const td = 'px-4 py-3 align-middle';

const departments: Record<string, [string, string]> = {
    marketing: ['التسويق', 'Marketing'],
    support: ['الدعم', 'Support'],
    finance: ['المالية', 'Finance'],
    other: ['أخرى', 'Other'],
};

const emptyForm: StaffForm = {
    name: '',
    email: '',
    department: 'marketing',
    job_title: '',
    base_salary: '0',
    currency: 'USD',
    starts_on: '',
    status: 'active',
    commission_type: 'percent',
    commission_rate: '10',
    commission_fixed: '0',
    commission_months: '12',
    notes: '',
};

function money(minor: number, currency: string, locale: string): string {
    try {
        return '⁦' + new Intl.NumberFormat(locale, { style: 'currency', currency }).format(minor / 100) + '⁩';
    } catch {
        return `${(minor / 100).toFixed(2)} ${currency}`;
    }
}

function day(value: string | null, locale: string): string {
    return value ? new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(new Date(value)) : '—';
}

function formFromStaff(staff: Staff): StaffForm {
    return {
        name: staff.name,
        email: staff.email ?? '',
        department: staff.department,
        job_title: staff.job_title ?? '',
        base_salary: String(staff.base_salary_minor / 100),
        currency: staff.currency,
        starts_on: staff.starts_on ?? '',
        status: staff.status,
        commission_type: staff.commission_type,
        commission_rate: String(staff.commission_rate_bp / 100),
        commission_fixed: String(staff.commission_fixed_minor / 100),
        commission_months: staff.commission_months ? String(staff.commission_months) : '',
        notes: staff.notes ?? '',
    };
}

export default function Team(props: Props) {
    const locale = useLocale();
    const ar = locale === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [tab, setTab] = useState<Tab>('team');
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [editing, setEditing] = useState<{ id: number | null; form: StaffForm } | null>(null);
    const [assignOrg, setAssignOrg] = useState('');
    const [assignStaff, setAssignStaff] = useState('');
    const [adjustment, setAdjustment] = useState({ staff: '', label: '', amount: '' });

    const departmentLabel = (key: string): string => text(...(departments[key] ?? departments.other));

    async function run(url: string, method: 'POST' | 'PUT' | 'DELETE', body: unknown, success: string): Promise<boolean> {
        setBusy(true);
        setError('');
        setMessage('');

        try {
            await apiRequest(url, { method, body: body === null ? undefined : JSON.stringify(body) });
            setMessage(success);
            router.reload();

            return true;
        } catch (failure) {
            const details = failure instanceof ApiError ? Object.values(failure.errors).flat().join(' ') : '';
            setError([failure instanceof Error ? failure.message : '', details].filter(Boolean).join(' ') || text('تعذر تنفيذ العملية.', 'The action failed.'));

            return false;
        } finally {
            setBusy(false);
        }
    }

    async function saveStaff(): Promise<void> {
        if (! editing) {
            return;
        }

        const form = editing.form;
        const payload = {
            ...form,
            email: form.email || null,
            job_title: form.job_title || null,
            starts_on: form.starts_on || null,
            commission_months: form.commission_months ? Number(form.commission_months) : null,
            notes: form.notes || null,
        };
        const saved = editing.id === null
            ? await run('/admin/team/staff', 'POST', payload, text('تمت إضافة الموظف.', 'Staff member added.'))
            : await run(`/admin/team/staff/${editing.id}`, 'PUT', payload, text('تم حفظ التعديلات.', 'Changes saved.'));

        if (saved) {
            setEditing(null);
        }
    }

    function setMonth(month: string): void {
        if (/^\d{4}-\d{2}$/.test(month)) {
            router.get('/admin/team', { month }, { preserveState: true, preserveScroll: true });
        }
    }

    const tabs: [Tab, string][] = [
        ['team', text('الفريق', 'Team')],
        ['assignments', text('الإسنادات', 'Assignments')],
        ['commissions', text('العمولات', 'Commissions')],
        ['payroll', text('كشف الرواتب', 'Payroll')],
    ];
    const activeStaff = props.staff.filter(item => item.status === 'active');
    const unassigned = props.organizations.filter(org => ! props.assignments.some(item => item.organization_id === org.id));

    return (
        <>
            <Head title={`${text('فريق الشركة', 'Company team')} | AccoNova Admin`} />
            {editing && (
                <ModalPortal>
                    <div className="fixed inset-0 z-50 flex overflow-y-auto bg-slate-950/60 p-4" role="dialog" aria-modal="true">
                        <form
                            dir={ar ? 'rtl' : 'ltr'}
                            onSubmit={event => { event.preventDefault(); void saveStaff(); }}
                            className="m-auto w-full max-w-2xl rounded-2xl bg-white p-5 shadow-2xl dark:bg-slate-900"
                        >
                            <h2 className="text-lg font-black">{editing.id === null ? text('إضافة موظف', 'Add staff member') : text('تعديل الموظف', 'Edit staff member')}</h2>
                            <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                {([
                                    ['name', text('الاسم', 'Name'), 'text'],
                                    ['email', text('البريد', 'Email'), 'email'],
                                    ['job_title', text('المسمى الوظيفي', 'Job title'), 'text'],
                                    ['starts_on', text('تاريخ البداية', 'Start date'), 'date'],
                                    ['base_salary', text('الراتب الأساسي', 'Base salary'), 'number'],
                                    ['currency', text('العملة', 'Currency'), 'text'],
                                ] as [keyof StaffForm, string, string][]).map(([key, label, type]) => (
                                    <label key={key} className="text-xs font-bold">
                                        {label}
                                        <input
                                            type={type}
                                            step={type === 'number' ? '0.01' : undefined}
                                            required={key === 'name'}
                                            maxLength={key === 'currency' ? 3 : undefined}
                                            value={editing.form[key]}
                                            onChange={event => setEditing({ ...editing, form: { ...editing.form, [key]: event.target.value } })}
                                            className={`${input} mt-1.5`}
                                        />
                                    </label>
                                ))}
                                <label className="text-xs font-bold">
                                    {text('القسم', 'Department')}
                                    <select value={editing.form.department} onChange={event => setEditing({ ...editing, form: { ...editing.form, department: event.target.value } })} className={`${input} mt-1.5`}>
                                        {Object.keys(departments).map(key => <option key={key} value={key}>{departmentLabel(key)}</option>)}
                                    </select>
                                </label>
                                <label className="text-xs font-bold">
                                    {text('الحالة', 'Status')}
                                    <select value={editing.form.status} onChange={event => setEditing({ ...editing, form: { ...editing.form, status: event.target.value } })} className={`${input} mt-1.5`}>
                                        <option value="active">{text('فعّال', 'Active')}</option>
                                        <option value="inactive">{text('موقوف', 'Inactive')}</option>
                                    </select>
                                </label>
                            </div>

                            <div className="mt-4 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                                <p className="text-xs font-black text-sky-600 dark:text-sky-400">{text('قاعدة العمولة', 'Commission rule')}</p>
                                <div className="mt-3 grid gap-3 sm:grid-cols-3">
                                    <label className="text-xs font-bold">
                                        {text('النوع', 'Type')}
                                        <select value={editing.form.commission_type} onChange={event => setEditing({ ...editing, form: { ...editing.form, commission_type: event.target.value } })} className={`${input} mt-1.5`}>
                                            <option value="percent">{text('نسبة من كل دفعة', 'Percent of each payment')}</option>
                                            <option value="fixed">{text('مبلغ ثابت لكل دفعة', 'Fixed per payment')}</option>
                                        </select>
                                    </label>
                                    {editing.form.commission_type === 'percent'
                                        ? (
                                            <label className="text-xs font-bold">
                                                {text('النسبة %', 'Rate %')}
                                                <input type="number" step="0.01" min="0" max="100" value={editing.form.commission_rate} onChange={event => setEditing({ ...editing, form: { ...editing.form, commission_rate: event.target.value } })} className={`${input} mt-1.5`} />
                                            </label>
                                        )
                                        : (
                                            <label className="text-xs font-bold">
                                                {text('المبلغ', 'Amount')}
                                                <input type="number" step="0.01" min="0" value={editing.form.commission_fixed} onChange={event => setEditing({ ...editing, form: { ...editing.form, commission_fixed: event.target.value } })} className={`${input} mt-1.5`} />
                                            </label>
                                        )}
                                    <label className="text-xs font-bold">
                                        {text('عدد الأشهر (فارغ = بدون حد)', 'Months (empty = unlimited)')}
                                        <input type="number" min="1" max="120" value={editing.form.commission_months} onChange={event => setEditing({ ...editing, form: { ...editing.form, commission_months: event.target.value } })} className={`${input} mt-1.5`} />
                                    </label>
                                </div>
                            </div>

                            <label className="mt-4 block text-xs font-bold">
                                {text('ملاحظات', 'Notes')}
                                <textarea rows={2} value={editing.form.notes} onChange={event => setEditing({ ...editing, form: { ...editing.form, notes: event.target.value } })} className={`${input} mt-1.5 py-2`} />
                            </label>

                            <div className="mt-5 flex justify-end gap-2">
                                <button type="button" onClick={() => setEditing(null)} className={secondary}>{text('إلغاء', 'Cancel')}</button>
                                <button type="submit" disabled={busy} className={primary}>{text('حفظ', 'Save')}</button>
                            </div>
                        </form>
                    </div>
                </ModalPortal>
            )}

            <AdminShell active="team" adminEmail={props.adminEmail}>
                <header className="mb-6 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-[0.18em] text-sky-600 dark:text-sky-400">AccoNova Control Center</p>
                        <h1 className="mt-2 flex items-center gap-3 text-2xl font-black tracking-tight sm:text-3xl"><Briefcase size={26} /> {text('فريق الشركة', 'Company team')}</h1>
                        <p className="mt-2 max-w-3xl text-sm leading-6 text-slate-500 dark:text-slate-400">
                            {text('سجّل موظفي الشركة، وانسب العملاء لهم يدوياً أو بكود إحالة، واحسب عمولاتهم وكشف الراتب الشهري.', 'Record company staff, attribute customers to them manually or by referral code, and run commissions and monthly payroll.')}
                        </p>
                    </div>
                    {tab === 'team' && (
                        <button type="button" className={primary} onClick={() => setEditing({ id: null, form: { ...emptyForm, commission_rate: props.defaults.commission_rate, commission_months: props.defaults.commission_months, currency: props.defaults.currency } })}>
                            <Plus size={16} /> {text('إضافة موظف', 'Add staff member')}
                        </button>
                    )}
                </header>

                {error && <div role="alert" className="mb-4 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700 dark:border-red-900 dark:bg-red-950/30 dark:text-red-300">{error}</div>}
                {message && <div role="status" className="mb-4 rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300">{message}</div>}

                <div className="mb-5 flex flex-wrap gap-2" role="tablist">
                    {tabs.map(([key, label]) => (
                        <button
                            key={key}
                            type="button"
                            role="tab"
                            aria-selected={tab === key}
                            onClick={() => setTab(key)}
                            className={`rounded-xl px-4 py-2 text-sm font-bold transition ${tab === key ? 'bg-sky-500 text-white shadow-sm' : 'border border-slate-200 bg-white hover:bg-sky-50 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800'}`}
                        >
                            {label}
                        </button>
                    ))}
                </div>

                {tab === 'team' && (
                    <section className={`${card} overflow-x-auto`}>
                        {props.staff.length === 0
                            ? <p className="p-10 text-center text-sm text-slate-500">{text('لا يوجد موظفون بعد. أضف أول موظف.', 'No staff yet. Add the first member.')}</p>
                            : (
                                <table className="w-full min-w-[820px] text-sm">
                                    <thead className="border-b border-slate-100 dark:border-slate-800"><tr>
                                        <th className={th}>{text('الموظف', 'Staff')}</th>
                                        <th className={th}>{text('الراتب', 'Salary')}</th>
                                        <th className={th}>{text('العمولة', 'Commission')}</th>
                                        <th className={th}>{text('العملاء', 'Customers')}</th>
                                        <th className={th}>{text('رابط الإحالة', 'Referral link')}</th>
                                        <th className={th} />
                                    </tr></thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {props.staff.map(item => (
                                            <tr key={item.id} className={item.status === 'inactive' ? 'opacity-60' : ''}>
                                                <td className={td}>
                                                    <strong>{item.name}</strong>
                                                    <p className="text-xs text-slate-500">{departmentLabel(item.department)}{item.job_title ? ` · ${item.job_title}` : ''}{item.status === 'inactive' ? ` · ${text('موقوف', 'Inactive')}` : ''}</p>
                                                </td>
                                                <td className={td}>{money(item.base_salary_minor, item.currency, locale)}</td>
                                                <td className={td}>
                                                    {item.commission_type === 'percent' ? `${item.commission_rate_bp / 100}%` : money(item.commission_fixed_minor, item.currency, locale)}
                                                    <p className="text-xs text-slate-500">{item.commission_months ? text(`${item.commission_months} شهر`, `${item.commission_months} months`) : text('بدون حد', 'Unlimited')}</p>
                                                </td>
                                                <td className={td}>{item.organizations_count}</td>
                                                <td className={td}>
                                                    <button type="button" className={secondary} onClick={() => void navigator.clipboard.writeText(item.referral_url).then(() => setMessage(text('تم نسخ الرابط.', 'Link copied.')))}>
                                                        <Copy size={13} /> <bdi dir="ltr">{item.referral_code}</bdi>
                                                    </button>
                                                </td>
                                                <td className={td}>
                                                    <button type="button" className={secondary} onClick={() => setEditing({ id: item.id, form: formFromStaff(item) })}><Pencil size={13} /> {text('تعديل', 'Edit')}</button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                    </section>
                )}

                {tab === 'assignments' && (
                    <div className="space-y-4">
                        <section className={`${card} p-4`}>
                            <h2 className="flex items-center gap-2 font-extrabold"><Link2 size={17} /> {text('إسناد عميل لموظف', 'Assign a customer to staff')}</h2>
                            <p className="mt-1 text-xs text-slate-500">{text('العمولة تُحتسب من كل دفعة مؤكدة يدفعها العميل بعد الإسناد. الإسناد بكود الإحالة يتم تلقائياً عند التسجيل.', 'Commission is earned on each confirmed payment the customer makes after assignment. Referral-code assignment happens automatically at signup.')}</p>
                            <div className="mt-3 grid gap-3 md:grid-cols-[1fr_1fr_auto]">
                                <select value={assignOrg} onChange={event => setAssignOrg(event.target.value)} className={input} aria-label={text('المنظمة', 'Organization')}>
                                    <option value="">{text('اختر المنظمة…', 'Choose organization…')}</option>
                                    {props.organizations.map(org => <option key={org.id} value={org.id}>{org.name}{unassigned.includes(org) ? '' : ` (${text('مُسنَد', 'assigned')})`}</option>)}
                                </select>
                                <select value={assignStaff} onChange={event => setAssignStaff(event.target.value)} className={input} aria-label={text('الموظف', 'Staff')}>
                                    <option value="">{text('اختر الموظف…', 'Choose staff…')}</option>
                                    {activeStaff.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}
                                </select>
                                <button type="button" className={primary} disabled={busy || ! assignOrg || ! assignStaff} onClick={() => void run('/admin/team/assignments', 'POST', { organization_id: Number(assignOrg), platform_staff_id: Number(assignStaff) }, text('تم الإسناد.', 'Assigned.')).then(done => { if (done) { setAssignOrg(''); } })}>
                                    <UserPlus size={16} /> {text('إسناد', 'Assign')}
                                </button>
                            </div>
                        </section>
                        <section className={`${card} overflow-x-auto`}>
                            <table className="w-full min-w-[640px] text-sm">
                                <thead className="border-b border-slate-100 dark:border-slate-800"><tr>
                                    <th className={th}>{text('المنظمة', 'Organization')}</th><th className={th}>{text('الموظف', 'Staff')}</th><th className={th}>{text('المصدر', 'Source')}</th><th className={th}>{text('التاريخ', 'Date')}</th><th className={th} />
                                </tr></thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {props.assignments.length === 0 && <tr><td colSpan={5} className="p-8 text-center text-slate-500">{text('لا توجد إسنادات.', 'No assignments yet.')}</td></tr>}
                                    {props.assignments.map(item => (
                                        <tr key={item.organization_id}>
                                            <td className={td}><strong>{item.organization}</strong></td>
                                            <td className={td}>{item.staff}</td>
                                            <td className={td}><span className="rounded-full bg-sky-100 px-2.5 py-1 text-[10px] font-black text-sky-700 dark:bg-sky-950 dark:text-sky-300">{item.source === 'referral' ? text('كود إحالة', 'Referral') : text('يدوي', 'Manual')}</span></td>
                                            <td className={td}>{day(item.assigned_at, locale)}</td>
                                            <td className={td}><button type="button" className={`${secondary} hover:!border-red-400 hover:!text-red-500`} disabled={busy} onClick={async () => { if ((await requestConfirmation(text('إزالة الإسناد؟ لن تُحتسب عمولات جديدة لهذا العميل.', 'Remove this assignment? No new commissions will be earned.')))) { void run(`/admin/team/assignments/${item.organization_id}`, 'DELETE', null, text('تمت إزالة الإسناد.', 'Assignment removed.')); } }}><Trash2 size={13} /> {text('إزالة', 'Remove')}</button></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </section>
                    </div>
                )}

                {tab === 'commissions' && (
                    <section className={`${card} overflow-x-auto`}>
                        <table className="w-full min-w-[780px] text-sm">
                            <thead className="border-b border-slate-100 dark:border-slate-800"><tr>
                                <th className={th}>{text('التاريخ', 'Date')}</th><th className={th}>{text('الموظف', 'Staff')}</th><th className={th}>{text('العميل', 'Customer')}</th><th className={th}>{text('قيمة الدفعة', 'Payment')}</th><th className={th}>{text('العمولة', 'Commission')}</th><th className={th}>{text('الحالة', 'Status')}</th><th className={th} />
                            </tr></thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {props.commissions.length === 0 && <tr><td colSpan={7} className="p-8 text-center text-slate-500">{text('لا توجد عمولات بعد.', 'No commissions yet.')}</td></tr>}
                                {props.commissions.map(item => (
                                    <tr key={item.id} className={item.status === 'void' ? 'opacity-50' : ''}>
                                        <td className={td}>{day(item.earned_at, locale)}</td>
                                        <td className={td}>{item.staff}</td>
                                        <td className={td}>{item.organization}</td>
                                        <td className={td}>{money(item.base_amount_minor, item.currency, locale)}</td>
                                        <td className={td}><strong>{money(item.commission_minor, item.currency, locale)}</strong></td>
                                        <td className={td}>{item.status === 'paid' ? text('مدفوعة', 'Paid') : item.status === 'void' ? text('ملغاة', 'Void') : text('معتمدة', 'Approved')}</td>
                                        <td className={td}>{item.status === 'approved' && <button type="button" className={`${secondary} hover:!border-red-400 hover:!text-red-500`} disabled={busy} onClick={async () => { if ((await requestConfirmation(text('إلغاء هذه العمولة؟ مثلاً عند استرجاع الدفعة.', 'Void this commission, e.g. after a refund?')))) { void run(`/admin/team/commissions/${item.id}/void`, 'POST', null, text('تم إلغاء العمولة.', 'Commission voided.')); } }}>{text('إلغاء', 'Void')}</button>}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </section>
                )}

                {tab === 'payroll' && (
                    <div className="space-y-4">
                        <section className={`${card} flex flex-wrap items-end gap-3 p-4 print:hidden`}>
                            <label className="text-xs font-bold">
                                {text('الشهر', 'Month')}
                                <input type="month" value={props.month} onChange={event => setMonth(event.target.value)} className={`${input} mt-1.5 w-48`} />
                            </label>
                            <button type="button" className={secondary} onClick={() => window.print()}><Printer size={14} /> {text('طباعة الكشف', 'Print sheet')}</button>
                            <div className="grid flex-1 gap-2 md:grid-cols-[1fr_1fr_8rem_auto]">
                                <select value={adjustment.staff} onChange={event => setAdjustment({ ...adjustment, staff: event.target.value })} className={input} aria-label={text('الموظف', 'Staff')}>
                                    <option value="">{text('تعديل لموظف…', 'Adjustment for…')}</option>
                                    {props.payroll.filter(row => ! row.paid_at).map(row => <option key={row.staff_id} value={row.staff_id}>{row.name}</option>)}
                                </select>
                                <input value={adjustment.label} onChange={event => setAdjustment({ ...adjustment, label: event.target.value })} placeholder={text('مكافأة / خصم…', 'Bonus / deduction…')} className={input} />
                                <input type="number" step="0.01" value={adjustment.amount} onChange={event => setAdjustment({ ...adjustment, amount: event.target.value })} placeholder={text('± المبلغ', '± Amount')} className={input} />
                                <button type="button" className={primary} disabled={busy || ! adjustment.staff || ! adjustment.label || ! adjustment.amount} onClick={() => void run('/admin/team/adjustments', 'POST', { platform_staff_id: Number(adjustment.staff), month: props.month, label: adjustment.label, amount: Number(adjustment.amount) }, text('تمت إضافة التعديل.', 'Adjustment added.')).then(done => { if (done) { setAdjustment({ staff: '', label: '', amount: '' }); } })}>
                                    <Plus size={15} /> {text('إضافة', 'Add')}
                                </button>
                            </div>
                        </section>

                        <section className={`${card} overflow-x-auto`}>
                            <table className="w-full min-w-[820px] text-sm">
                                <thead className="border-b border-slate-100 dark:border-slate-800"><tr>
                                    <th className={th}>{text('الموظف', 'Staff')}</th><th className={th}>{text('الأساسي', 'Base')}</th><th className={th}>{text('العمولات', 'Commissions')}</th><th className={th}>{text('التعديلات', 'Adjustments')}</th><th className={th}>{text('الإجمالي', 'Total')}</th><th className={`${th} print:hidden`} />
                                </tr></thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {props.payroll.length === 0 && <tr><td colSpan={6} className="p-8 text-center text-slate-500">{text('أضف موظفين لعرض الكشف.', 'Add staff to see the sheet.')}</td></tr>}
                                    {props.payroll.map(row => (
                                        <tr key={row.staff_id}>
                                            <td className={td}><strong>{row.name}</strong><p className="text-xs text-slate-500">{departmentLabel(row.department)}</p></td>
                                            <td className={td}>{money(row.base_minor, row.currency, locale)}</td>
                                            <td className={td}>
                                                {money(row.commissions_minor, row.currency, locale)}
                                                <p className="text-xs text-slate-500">{row.commission_count} {text('عملية', 'payments')}</p>
                                                {row.foreign_currency_count > 0 && <p className="text-xs font-bold text-amber-600">{text(`${row.foreign_currency_count} عمولة بعملة مختلفة غير محسوبة`, `${row.foreign_currency_count} commissions in another currency not counted`)}</p>}
                                            </td>
                                            <td className={td}>
                                                {money(row.adjustments_minor, row.currency, locale)}
                                                {row.adjustments.map(item => (
                                                    <p key={item.id} className="flex items-center gap-1 text-xs text-slate-500">
                                                        {item.label}: <bdi>{money(item.amount_minor, row.currency, locale)}</bdi>
                                                        {! row.paid_at && <button type="button" aria-label={text('حذف التعديل', 'Delete adjustment')} className="text-red-500 print:hidden" onClick={() => void run(`/admin/team/adjustments/${item.id}`, 'DELETE', null, text('تم حذف التعديل.', 'Adjustment deleted.'))}><Trash2 size={12} /></button>}
                                                    </p>
                                                ))}
                                            </td>
                                            <td className={td}><strong className="text-base">{money(row.total_minor, row.currency, locale)}</strong></td>
                                            <td className={`${td} print:hidden`}>
                                                {row.paid_at
                                                    ? <span className="rounded-full bg-emerald-100 px-2.5 py-1 text-[10px] font-black text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{text('مدفوع', 'Paid')} · {day(row.paid_at, locale)}</span>
                                                    : <button type="button" className={primary} disabled={busy || row.total_minor <= 0 || props.month > new Date().toISOString().slice(0, 7)} onClick={async () => { if ((await requestConfirmation(text(`تأكيد دفع ${money(row.total_minor, row.currency, locale)} إلى ${row.name} عن ${props.month}؟ لا يمكن التراجع.`, `Confirm paying ${money(row.total_minor, row.currency, locale)} to ${row.name} for ${props.month}? This cannot be undone.`)))) { void run(`/admin/team/payroll/${row.staff_id}/pay`, 'POST', { month: props.month }, text('تم تسجيل الدفع.', 'Payment recorded.')); } }}>{text('تم الدفع', 'Mark paid')}</button>}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </section>
                    </div>
                )}
            </AdminShell>
        </>
    );
}
