import { Link } from '@inertiajs/react';
import { Banknote, Bell, CheckCheck, Mail } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { describeAdminEvent, relativeTime, type AdminEvent } from '@/lib/adminEvents';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import type { PlatformCounts } from '@/lib/platformCounts';

/**
 * Bell for the platform-admin shell: unread platform activity plus the work
 * that is waiting for an admin (pending payments, new enquiries).
 */
export function AdminNotificationBell({ counts }: { counts: PlatformCounts }) {
    const locale = useLocale();
    const ar = locale === 'ar';
    const [open, setOpen] = useState(false);
    const [events, setEvents] = useState<AdminEvent[]>([]);
    const [seenAt, setSeenAt] = useState<string | null>(null);
    const [cleared, setCleared] = useState(false);
    const rootRef = useRef<HTMLDivElement>(null);
    const unread = cleared ? 0 : counts.notifications;
    const waiting = counts.manual_payments + counts.contacts;

    useEffect(() => {
        setCleared(false);
    }, [counts.notifications]);

    useEffect(() => {
        if (! open) {
            return;
        }

        apiRequest<{ events: AdminEvent[]; seen_at: string | null }>('/admin/notifications/recent')
            .then(response => {
                setEvents(response.events);
                setSeenAt(response.seen_at);
            })
            .catch(() => undefined);

        const handleOutside = (event: MouseEvent): void => {
            if (rootRef.current && ! rootRef.current.contains(event.target as Node)) {
                setOpen(false);
            }
        };
        const handleEscape = (event: KeyboardEvent): void => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', handleOutside);
        window.addEventListener('keydown', handleEscape);

        return () => {
            document.removeEventListener('mousedown', handleOutside);
            window.removeEventListener('keydown', handleEscape);
        };
    }, [open]);

    async function markAllRead(): Promise<void> {
        setCleared(true);
        setSeenAt(new Date().toISOString());
        await apiRequest('/admin/notifications/read', { method: 'POST' }).catch(() => undefined);
    }

    const attention = [
        { href: '/admin/manual-payments', icon: Banknote, count: counts.manual_payments, label: ar ? 'طلبات دفع يدوي بانتظار المراجعة' : 'Manual payment requests awaiting review' },
        { href: '/admin/contacts', icon: Mail, count: counts.contacts, label: ar ? 'رسائل تواصل جديدة' : 'New contact messages' },
    ].filter(row => row.count > 0);

    return (
        <div ref={rootRef} className="relative">
            <button
                type="button"
                aria-haspopup="true"
                aria-expanded={open}
                aria-label={ar ? 'الإشعارات' : 'Notifications'}
                onClick={() => setOpen(value => ! value)}
                className="relative grid size-10 place-items-center rounded-xl border border-slate-200 bg-white text-slate-600 shadow-sm transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800"
            >
                <Bell size={17} />
                {(unread > 0 || waiting > 0) && (
                    <span className={`absolute -end-1 -top-1 grid min-w-5 place-items-center rounded-full px-1 text-[10px] font-black leading-5 text-white ${unread > 0 ? 'bg-rose-500' : 'bg-amber-500'}`}>
                        {(unread > 0 ? unread : waiting) > 99 ? '99+' : (unread > 0 ? unread : waiting)}
                    </span>
                )}
            </button>

            {open && (
                <div className="absolute end-0 z-50 mt-2 w-[22rem] max-w-[92vw] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-900">
                    <div className="flex items-center justify-between border-b border-slate-100 px-4 py-3 dark:border-slate-800">
                        <p className="text-sm font-extrabold">{ar ? 'الإشعارات' : 'Notifications'}</p>
                        <button type="button" onClick={() => void markAllRead()} disabled={unread === 0} className="inline-flex items-center gap-1 text-xs font-bold text-sky-600 disabled:opacity-40 dark:text-sky-400">
                            <CheckCheck size={14} /> {ar ? 'تعليم الكل كمقروء' : 'Mark all read'}
                        </button>
                    </div>

                    {attention.length > 0 && (
                        <div className="border-b border-slate-100 p-2 dark:border-slate-800">
                            <p className="px-2 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">{ar ? 'بانتظار انتباهك' : 'Needs attention'}</p>
                            {attention.map(({ href, icon: Icon, count, label }) => (
                                <Link key={href} href={href} onClick={() => setOpen(false)} className="flex items-center gap-3 rounded-xl p-2 text-sm transition hover:bg-slate-50 dark:hover:bg-slate-800">
                                    <span className="grid size-8 place-items-center rounded-lg bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300"><Icon size={15} /></span>
                                    <span className="min-w-0 flex-1 font-semibold">{label}</span>
                                    <strong className="rounded-full bg-amber-500 px-2 py-0.5 text-xs text-white">{count}</strong>
                                </Link>
                            ))}
                        </div>
                    )}

                    <div className="max-h-80 overflow-y-auto p-2">
                        {events.length === 0
                            ? <p className="p-8 text-center text-xs font-semibold text-slate-500">{ar ? 'لا يوجد نشاط بعد' : 'No activity yet'}</p>
                            : events.map(event => {
                                const { title, line } = describeAdminEvent(event, ar, locale);
                                const isNew = seenAt === null || event.at > seenAt;

                                return (
                                    <Link key={event.id} href={event.href} onClick={() => setOpen(false)} className="flex items-start gap-3 rounded-xl p-2 transition hover:bg-slate-50 dark:hover:bg-slate-800">
                                        <span className={`mt-2 size-2 shrink-0 rounded-full ${isNew ? 'bg-sky-500' : 'bg-transparent'}`} />
                                        <span className="min-w-0 flex-1">
                                            <strong className="block text-xs">{title}</strong>
                                            {line && <span className="block truncate text-xs text-slate-500 dark:text-slate-400">{line}</span>}
                                            <time dateTime={event.at} className="block text-[10px] text-slate-400">{relativeTime(event.at, locale)}</time>
                                        </span>
                                    </Link>
                                );
                            })}
                    </div>

                    <Link href="/admin/notifications" onClick={() => setOpen(false)} className="block border-t border-slate-100 bg-slate-50 p-3 text-center text-xs font-bold text-sky-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-sky-400">
                        {ar ? 'عرض كل النشاط وسجل العمليات' : 'View all activity & audit log'}
                    </Link>
                </div>
            )}
        </div>
    );
}
