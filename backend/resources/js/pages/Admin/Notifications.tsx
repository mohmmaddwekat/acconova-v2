import { AdminShell } from '@/layouts/AdminShell';
import { describeAdminEvent, relativeTime, type AdminEvent } from '@/lib/adminEvents';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Head, Link, router } from '@inertiajs/react';
import { Bell, CheckCheck, History } from 'lucide-react';
import { useState } from 'react';

type AuditRow = { id: number; action: string; subject: string | null; user: string | null; ip: string | null; at: string };

const card = 'rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900';

const actionLabels: Record<string, [string, string]> = {
    'admin.added': ['إضافة مسؤول', 'Admin added'],
    'admin.removed': ['إزالة مسؤول', 'Admin removed'],
    'user.temporary_password': ['إصدار كلمة مؤقتة لمستخدم', 'Temporary password issued'],
    'organization.restored': ['استعادة مساحة عمل', 'Workspace restored'],
    'staff.created': ['إضافة موظف', 'Staff added'],
    'staff.updated': ['تعديل موظف', 'Staff updated'],
    'staff.assigned': ['إسناد عميل لموظف', 'Customer assigned to staff'],
    'staff.unassigned': ['إزالة إسناد عميل', 'Customer unassigned'],
    'commission.voided': ['إلغاء عمولة', 'Commission voided'],
    'payroll.paid': ['دفع راتب شهري', 'Payroll paid'],
    'announcement.published': ['نشر إعلان للمستخدمين', 'Announcement published'],
    'announcement.disabled': ['إيقاف الإعلان', 'Announcement turned off'],
    'subscription.days_gifted': ['منح أيام هدية', 'Free days gifted'],
    'user.banned': ['حظر مستخدم', 'User banned'],
    'user.unbanned': ['رفع حظر مستخدم', 'User unbanned'],
    'user.signed_out': ['إنهاء جلسات مستخدم', 'User signed out'],
    'user.email_verified': ['تفعيل بريد يدوياً', 'Email verified manually'],
    'release.created': ['إعلان ميزة جديد', 'Release announced'],
    'release.updated': ['تعديل إعلان ميزة', 'Release updated'],
    'release.published': ['إطلاق ميزة', 'Release published'],
    'release.deleted': ['حذف إعلان ميزة', 'Release deleted'],
    'promotion.created': ['إنشاء عرض', 'Offer created'],
    'promotion.updated': ['تعديل عرض', 'Offer updated'],
    'promotion.disabled': ['إيقاف عرض', 'Offer turned off'],
    'promotion.deleted': ['حذف عرض', 'Offer deleted'],
    'admin.access_changed': ['تغيير صلاحيات أدمن', 'Admin access changed'],
    'team_defaults.updated': ['تعديل افتراضات الفريق', 'Team defaults updated'],
};

export default function Notifications({ adminEmail, events, seenAt, audit }: { adminEmail: string; events: AdminEvent[]; seenAt: string | null; audit: AuditRow[] }) {
    const locale = useLocale();
    const ar = locale === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [tab, setTab] = useState<'activity' | 'audit'>('activity');

    async function markAllRead(): Promise<void> {
        await apiRequest('/admin/notifications/read', { method: 'POST' }).catch(() => undefined);
        router.reload();
    }

    return (
        <>
            <Head title={`${text('الإشعارات والنشاط', 'Notifications & activity')} | AccoNova Admin`} />
            <AdminShell active="notifications" adminEmail={adminEmail}>
                <header className="mb-6 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-[0.18em] text-sky-600 dark:text-sky-400">AccoNova Control Center</p>
                        <h1 className="mt-2 flex items-center gap-3 text-2xl font-black tracking-tight sm:text-3xl"><Bell size={26} /> {text('الإشعارات والنشاط', 'Notifications & activity')}</h1>
                        <p className="mt-2 max-w-3xl text-sm leading-6 text-slate-500 dark:text-slate-400">{text('كل ما يحدث بالمنصة: تسجيلات جديدة، دفعات، رسائل، مشاكل دفع وعمولات، وسجل بما قام به المسؤولون.', 'Everything happening on the platform: signups, payments, messages, payment problems and commissions, plus a log of what admins did.')}</p>
                    </div>
                    {tab === 'activity' && <button type="button" onClick={() => void markAllRead()} className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-sm font-bold shadow-sm hover:bg-sky-50 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"><CheckCheck size={16} /> {text('تعليم الكل كمقروء', 'Mark all read')}</button>}
                </header>

                <div className="mb-5 flex gap-2" role="tablist">
                    {([['activity', text('النشاط', 'Activity'), Bell], ['audit', text('سجل العمليات', 'Audit log'), History]] as const).map(([key, label, Icon]) => (
                        <button key={key} type="button" role="tab" aria-selected={tab === key} onClick={() => setTab(key)} className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-bold transition ${tab === key ? 'bg-sky-500 text-white shadow-sm' : 'border border-slate-200 bg-white hover:bg-sky-50 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800'}`}><Icon size={15} /> {label}</button>
                    ))}
                </div>

                {tab === 'activity' && (
                    <section className={`${card} divide-y divide-slate-100 dark:divide-slate-800`}>
                        {events.length === 0 && <p className="p-10 text-center text-sm text-slate-500">{text('لا يوجد نشاط بعد.', 'No activity yet.')}</p>}
                        {events.map(event => {
                            const { title, line } = describeAdminEvent(event, ar, locale);
                            const isNew = seenAt === null || event.at > seenAt;

                            return (
                                <Link key={event.id} href={event.href} className="flex items-start gap-3 p-4 transition hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <span className={`mt-2 size-2.5 shrink-0 rounded-full ${isNew ? 'bg-sky-500' : 'bg-slate-200 dark:bg-slate-700'}`} />
                                    <span className="min-w-0 flex-1">
                                        <strong className="block text-sm">{title}</strong>
                                        {line && <span className="block truncate text-sm text-slate-500 dark:text-slate-400">{line}</span>}
                                    </span>
                                    <time dateTime={event.at} title={new Date(event.at).toLocaleString(locale)} className="shrink-0 text-xs text-slate-400">{relativeTime(event.at, locale)}</time>
                                </Link>
                            );
                        })}
                    </section>
                )}

                {tab === 'audit' && (
                    <section className={`${card} overflow-x-auto`}>
                        <table className="w-full min-w-[640px] text-sm">
                            <thead className="border-b border-slate-100 dark:border-slate-800"><tr>
                                {[text('الوقت', 'When'), text('المسؤول', 'Admin'), text('العملية', 'Action'), text('الهدف', 'Subject'), 'IP'].map(label => <th key={label} className="px-4 py-3 text-start text-xs font-bold text-slate-500 dark:text-slate-400">{label}</th>)}
                            </tr></thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {audit.length === 0 && <tr><td colSpan={5} className="p-10 text-center text-slate-500">{text('لا توجد عمليات مسجّلة بعد.', 'No recorded actions yet.')}</td></tr>}
                                {audit.map(row => (
                                    <tr key={row.id}>
                                        <td className="whitespace-nowrap px-4 py-3">{new Date(row.at).toLocaleString(locale)}</td>
                                        <td className="px-4 py-3">{row.user ?? '—'}</td>
                                        <td className="px-4 py-3 font-semibold">{(actionLabels[row.action] ? text(...actionLabels[row.action]) : row.action)}</td>
                                        <td className="px-4 py-3">{row.subject ?? '—'}</td>
                                        <td className="px-4 py-3 text-xs text-slate-500"><bdi dir="ltr">{row.ip ?? '—'}</bdi></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </section>
                )}
            </AdminShell>
        </>
    );
}
