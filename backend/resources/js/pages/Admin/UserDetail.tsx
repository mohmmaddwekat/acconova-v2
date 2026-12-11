import { AdminShell } from '@/layouts/AdminShell';
import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, Ban, LogOut, MailCheck, ShieldAlert, ShieldCheck } from 'lucide-react';
import { useState } from 'react';

type Location = { country_code: string | null; country: string | null; city: string | null; isp: string | null } | null;
type Login = { ip: string | null; location: Location; user_agent: string | null; channel?: string; at: string; last_activity?: string };
type Props = {
    adminEmail: string;
    subject: { id: number; name: string; email: string; phone: string | null; platform_role: string; verified: boolean; banned_at: string | null; ban_reason: string | null; created_at: string | null; last_login_at: string | null; must_change_password: boolean; can_be_banned: boolean };
    organizations: { id: number; name: string; role: string | null; plan: string | null; status: string | null; billing_source: string | null; access_ends_at: string | null; amount_minor: number | null; currency: string | null; interval: string | null }[];
    payments: { id: number; organization_id: number; receipt_number: string; plan_key: string; method: string; status: string; amount_minor: number; currency: string; at: string | null }[];
    invoices: { id: number; organization_id: number; number: string | null; status: string; amount_paid_minor: number; amount_due_minor: number; currency: string; at: string | null; url: string | null }[];
    first_login: Login | null;
    logins: Login[];
    sessions: (Omit<Login, 'at'> & { last_activity: string })[];
};

const card = 'rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900';
const btn = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-xl border border-slate-200 px-4 text-sm font-bold hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:hover:bg-slate-800';

function flag(code: string | null): string {
    return code && code.length === 2 ? String.fromCodePoint(...code.toUpperCase().split('').map(char => 127397 + char.charCodeAt(0))) : '🌐';
}

function device(agent: string | null): string {
    if (! agent) return '—';
    const browser = /Edg\//.test(agent) ? 'Edge' : /OPR\//.test(agent) ? 'Opera' : /Chrome\//.test(agent) ? 'Chrome' : /Firefox\//.test(agent) ? 'Firefox' : /Safari\//.test(agent) ? 'Safari' : /okhttp|Expo|ReactNative/i.test(agent) ? 'Mobile app' : 'Other';
    const system = /Windows/.test(agent) ? 'Windows' : /Android/.test(agent) ? 'Android' : /iPhone|iPad|iOS/.test(agent) ? 'iOS' : /Mac OS/.test(agent) ? 'macOS' : /Linux/.test(agent) ? 'Linux' : '';

    return [browser, system].filter(Boolean).join(' · ');
}

export default function UserDetail({ adminEmail, subject, organizations, payments, invoices, first_login, logins, sessions }: Props) {
    const locale = useLocale();
    const ar = locale === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [banning, setBanning] = useState(false);
    const [reason, setReason] = useState('');
    const money = (minor: number, currency: string): string => new Intl.NumberFormat(locale, { style: 'currency', currency }).format(minor / 100);
    const date = (value: string | null, time = false): string => value ? new Date(value).toLocaleString(locale, time ? undefined : { dateStyle: 'medium' }) : '—';
    const place = (location: Location, ip: string | null): string => location ? [location.city, location.country].filter(Boolean).join('، ') || (ip ?? '—') : text('غير معروف', 'Unknown');

    async function run(path: string, body?: unknown): Promise<void> {
        setBusy(true);
        setError('');

        try {
            await apiRequest(`/admin/users/${subject.id}/${path}`, { method: 'POST', body: body ? JSON.stringify(body) : undefined });
            setBanning(false);
            setReason('');
            router.reload();
        } catch (failure) {
            const details = failure instanceof ApiError ? Object.values(failure.errors).flat().join(' ') : '';
            setError(details || (failure instanceof Error ? failure.message : text('تعذر التنفيذ.', 'Could not complete.')));
        } finally {
            setBusy(false);
        }
    }

    const LoginTable = ({ rows, withChannel }: { rows: Login[]; withChannel?: boolean }) => (
        <div className="overflow-x-auto"><table className="w-full min-w-[640px] text-sm">
            <thead className="border-b border-slate-100 dark:border-slate-800"><tr>{[text('الوقت', 'When'), 'IP', text('الموقع', 'Location'), text('الجهاز', 'Device'), withChannel ? text('القناة', 'Channel') : ''].map((label, index) => <th key={index} className="px-4 py-3 text-start text-xs font-bold text-slate-500">{label}</th>)}</tr></thead>
            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                {rows.length === 0 && <tr><td colSpan={5} className="p-8 text-center text-slate-500">{text('لا توجد بيانات بعد.', 'No data yet.')}</td></tr>}
                {rows.map((row, index) => (
                    <tr key={index}>
                        <td className="whitespace-nowrap px-4 py-3">{date(row.at ?? row.last_activity ?? null, true)}</td>
                        <td className="px-4 py-3"><bdi dir="ltr" className="font-mono text-xs">{row.ip ?? '—'}</bdi></td>
                        <td className="px-4 py-3">{flag(row.location?.country_code ?? null)} {place(row.location, row.ip)}{row.location?.isp && <span className="block text-[11px] text-slate-400">{row.location.isp}</span>}</td>
                        <td className="px-4 py-3 text-xs">{device(row.user_agent)}</td>
                        {withChannel && <td className="px-4 py-3 text-xs">{row.channel === 'mobile' ? text('تطبيق', 'App') : text('ويب', 'Web')}</td>}
                    </tr>
                ))}
            </tbody>
        </table></div>
    );

    return (
        <>
            <Head title={`${subject.name} | AccoNova Admin`} />
            <AdminShell active="users" adminEmail={adminEmail}>
                <Link href="/admin/users" className="mb-4 inline-flex items-center gap-1 text-sm font-bold text-sky-600 dark:text-sky-400"><ArrowRight size={15} className="rtl:rotate-0 ltr:rotate-180" /> {text('كل المستخدمين', 'All users')}</Link>

                <header className={`${card} mb-5 p-5`}>
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="text-2xl font-black">{subject.name}</h1>
                                {subject.banned_at && <span className="rounded-full bg-rose-100 px-2.5 py-1 text-[11px] font-black text-rose-700 dark:bg-rose-950 dark:text-rose-300">{text('محظور', 'Banned')}</span>}
                                {subject.platform_role !== 'user' && <span className="rounded-full bg-sky-100 px-2.5 py-1 text-[11px] font-black text-sky-700 dark:bg-sky-950 dark:text-sky-300">{subject.platform_role}</span>}
                            </div>
                            <p className="mt-1 text-sm text-slate-500">{subject.email}{subject.phone && ` · ${subject.phone}`}</p>
                            <p className="mt-2 text-xs text-slate-500">
                                {subject.verified ? <span className="text-emerald-600">✓ {text('البريد مفعّل', 'Email verified')}</span> : <span className="text-amber-600">{text('البريد غير مفعّل', 'Email not verified')}</span>}
                                <span className="mx-2">•</span>{text('سجّل:', 'Joined:')} {date(subject.created_at)}
                                <span className="mx-2">•</span>{text('آخر دخول:', 'Last login:')} {date(subject.last_login_at, true)}
                            </p>
                            {first_login && <p className="mt-1 text-xs text-slate-500">{text('أول IP مسجّل:', 'First recorded IP:')} <bdi dir="ltr" className="font-mono">{first_login.ip}</bdi> — {flag(first_login.location?.country_code ?? null)} {place(first_login.location, first_login.ip)}</p>}
                            {subject.banned_at && <p className="mt-2 rounded-xl bg-rose-50 p-3 text-sm text-rose-800 dark:bg-rose-950/30 dark:text-rose-200">{text('سبب الحظر:', 'Ban reason:')} {subject.ban_reason} — {date(subject.banned_at, true)}</p>}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {! subject.verified && <button type="button" disabled={busy} className={btn} onClick={() => void run('verify-email')}><MailCheck size={15} /> {text('تفعيل البريد يدوياً', 'Mark email verified')}</button>}
                            <button type="button" disabled={busy} className={btn} onClick={() => void run('sign-out')}><LogOut size={15} /> {text('إنهاء كل الجلسات', 'Sign out everywhere')}</button>
                            {subject.banned_at
                                ? <button type="button" disabled={busy} className={btn} onClick={() => void run('unban')}><ShieldCheck size={15} /> {text('رفع الحظر', 'Lift ban')}</button>
                                : subject.can_be_banned && <button type="button" disabled={busy} className={`${btn} hover:!border-red-400 hover:!text-red-600`} onClick={() => setBanning(value => ! value)}><Ban size={15} /> {text('حظر المستخدم', 'Ban user')}</button>}
                        </div>
                    </div>
                    {banning && (
                        <form className="mt-4 flex flex-wrap items-end gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 dark:border-rose-900 dark:bg-rose-950/20" onSubmit={event => { event.preventDefault(); void run('ban', { reason }); }}>
                            <label className="min-w-64 flex-1 text-xs font-bold">{text('سبب الحظر (يُسجَّل)', 'Ban reason (recorded)')}<input required minLength={3} maxLength={300} value={reason} onChange={event => setReason(event.target.value)} className="mt-1.5 min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950" /></label>
                            <button type="submit" disabled={busy} className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-rose-600 px-4 text-sm font-bold text-white disabled:opacity-50"><ShieldAlert size={15} /> {text('تأكيد الحظر وإنهاء جلساته', 'Ban and end sessions')}</button>
                        </form>
                    )}
                    {error && <p role="alert" className="mt-3 text-sm font-semibold text-red-600">{error}</p>}
                </header>

                <section className="mb-5">
                    <h2 className="mb-3 font-extrabold">{text('المؤسسات والاشتراكات', 'Workspaces & subscriptions')}</h2>
                    <div className="grid gap-4 lg:grid-cols-2">
                        {organizations.length === 0 && <p className={`${card} p-6 text-sm text-slate-500`}>{text('لا ينتمي لأي مؤسسة.', 'Not a member of any workspace.')}</p>}
                        {organizations.map(organization => (
                            <div key={organization.id} className={`${card} p-4`}>
                                <div className="flex items-start justify-between gap-3"><div><strong>{organization.name}</strong><span className="block text-xs text-slate-500">{organization.role ?? '—'}</span></div><span className="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-black dark:bg-slate-800">{organization.status ?? text('بدون اشتراك', 'No subscription')}</span></div>
                                <dl className="mt-3 grid grid-cols-2 gap-2 text-xs">
                                    <div><dt className="text-slate-500">{text('الباقة', 'Plan')}</dt><dd className="font-bold">{organization.plan ?? '—'}</dd></div>
                                    <div><dt className="text-slate-500">{text('المصدر', 'Source')}</dt><dd className="font-bold">{organization.billing_source ?? '—'}</dd></div>
                                    <div><dt className="text-slate-500">{text('ينتهي الوصول', 'Access ends')}</dt><dd className="font-bold">{date(organization.access_ends_at)}</dd></div>
                                    <div><dt className="text-slate-500">{text('السعر', 'Price')}</dt><dd className="font-bold">{organization.amount_minor && organization.currency ? `${money(organization.amount_minor, organization.currency)}${organization.interval ? ` / ${organization.interval}` : ''}` : '—'}</dd></div>
                                </dl>
                            </div>
                        ))}
                    </div>
                </section>

                <section className="mb-5 grid gap-4 xl:grid-cols-2">
                    <div className={`${card} overflow-x-auto`}>
                        <h2 className="border-b border-slate-100 p-4 font-extrabold dark:border-slate-800">{text('الدفعات اليدوية', 'Manual payments')}</h2>
                        <table className="w-full min-w-[520px] text-sm"><tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                            {payments.length === 0 && <tr><td className="p-6 text-center text-slate-500">{text('لا دفعات.', 'No payments.')}</td></tr>}
                            {payments.map(payment => <tr key={payment.id}><td className="px-4 py-3 font-mono text-xs">{payment.receipt_number}</td><td className="px-4 py-3">{payment.plan_key}</td><td className="px-4 py-3 font-bold">{money(payment.amount_minor, payment.currency)}</td><td className="px-4 py-3 text-xs">{payment.status}</td><td className="px-4 py-3 text-xs text-slate-500">{date(payment.at)}</td></tr>)}
                        </tbody></table>
                    </div>
                    <div className={`${card} overflow-x-auto`}>
                        <h2 className="border-b border-slate-100 p-4 font-extrabold dark:border-slate-800">{text('فواتير البطاقة', 'Card invoices')}</h2>
                        <table className="w-full min-w-[520px] text-sm"><tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                            {invoices.length === 0 && <tr><td className="p-6 text-center text-slate-500">{text('لا فواتير.', 'No invoices.')}</td></tr>}
                            {invoices.map(invoice => <tr key={invoice.id}><td className="px-4 py-3 font-mono text-xs">{invoice.url ? <a href={invoice.url} target="_blank" rel="noreferrer" className="text-sky-600 underline">{invoice.number ?? `#${invoice.id}`}</a> : (invoice.number ?? `#${invoice.id}`)}</td><td className="px-4 py-3 font-bold">{money(invoice.amount_paid_minor || invoice.amount_due_minor, invoice.currency)}</td><td className="px-4 py-3 text-xs">{invoice.status}</td><td className="px-4 py-3 text-xs text-slate-500">{date(invoice.at)}</td></tr>)}
                        </tbody></table>
                    </div>
                </section>

                <section className={`${card} mb-5`}>
                    <h2 className="border-b border-slate-100 p-4 font-extrabold dark:border-slate-800">{text('الجلسات النشطة الآن', 'Active sessions')}</h2>
                    <LoginTable rows={sessions.map(session => ({ ...session, at: session.last_activity }))} />
                </section>

                <section className={card}>
                    <h2 className="border-b border-slate-100 p-4 font-extrabold dark:border-slate-800">{text('سجل الدخول', 'Sign-in history')}</h2>
                    <LoginTable rows={logins} withChannel />
                    <p className="border-t border-slate-100 p-3 text-[11px] text-slate-400 dark:border-slate-800">{text('الموقع تقريبي من عنوان الـ IP ولا يدل على مكان المستخدم بدقة (VPN وشبكات الجوال).', 'Location is approximate from the IP address and may be inaccurate (VPNs, mobile networks).')}</p>
                </section>
            </AdminShell>
        </>
    );
}
