import { GuideButton } from '@/components/navigation/GuidePanel';
import { adminGuide } from '@/features/guide/content/admin';
import { confirmBeforeNavigationOrDraftRestore } from '@/lib/confirmation';
import { Link, router, usePage } from '@inertiajs/react';
import { ExternalLink, Globe2 } from 'lucide-react';
import { useEffect, type PropsWithChildren } from 'react';

import { AdminHeaderControls } from '@/components/navigation/AdminHeaderControls';
import { AdminNotificationBell } from '@/components/navigation/AdminNotificationBell';
import { AdminSidebar } from '@/components/navigation/AdminSidebar';
import { useLocale } from '@/lib/i18n';
import { usePlatformCounts } from '@/lib/platformCounts';
import {
    applyProfilePreferences,
    cachedProfilePreferences,
    defaultProfilePreferences,
} from '@/lib/profilePreferences';

/**
 * Warn before leaving a page whose forms hold unsaved typing.
 */
function useUnsavedFormsGuard(url: string): void {
    useEffect(() => {
        const dirtyForms = new Set<HTMLFormElement>();
        const ar = document.documentElement.lang === 'ar';

        const formOf = (event: Event): HTMLFormElement | null => {
            const target = event.target;

            if (! (target instanceof HTMLElement)) {
                return null;
            }

            const form = target.closest('form');

            return form && form.dataset.acUnsavedGuard !== 'off' ? form : null;
        };

        const markDirty = (event: Event): void => {
            const form = formOf(event);

            if (form) {
                dirtyForms.add(form);
            }
        };

        const clearForm = (event: Event): void => {
            const form = formOf(event);

            if (form) {
                dirtyForms.delete(form);
            }
        };

        const beforeUnload = (event: BeforeUnloadEvent): void => {
            if (dirtyForms.size > 0) {
                event.preventDefault();
                event.returnValue = '';
            }
        };

        const removeBefore = router.on('before', event => {
            if (
                dirtyForms.size > 0
                && ! confirmBeforeNavigationOrDraftRestore(
                    ar
                        ? 'لديك تغييرات غير محفوظة. هل تريد المغادرة بدون حفظ؟'
                        : 'You have unsaved changes. Leave without saving?',
                )
            ) {
                event.preventDefault();
            }
        });

        document.addEventListener('input', markDirty, true);
        document.addEventListener('change', markDirty, true);
        document.addEventListener('submit', clearForm, true);
        document.addEventListener('reset', clearForm, true);
        window.addEventListener('beforeunload', beforeUnload);

        return () => {
            document.removeEventListener('input', markDirty, true);
            document.removeEventListener('change', markDirty, true);
            document.removeEventListener('submit', clearForm, true);
            document.removeEventListener('reset', clearForm, true);
            window.removeEventListener('beforeunload', beforeUnload);
            removeBefore();
        };
    }, [url]);
}

/**
 * Shared frame for every platform-admin page: navigation sidebar with live
 * counters, a top bar with the notification bell, and the same theme,
 * language and unsaved-changes behaviour as the customer application.
 */
export function AdminShell({
    active,
    adminEmail,
    children,
}: PropsWithChildren<{ active: string; adminEmail?: string }>) {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const page = usePage();
    const counts = usePlatformCounts();

    useUnsavedFormsGuard(page.url.split('?')[0]);

    useEffect(() => {
        applyProfilePreferences(
            cachedProfilePreferences() ?? defaultProfilePreferences(),
        );
    }, []);

    return (
        <div dir={ar ? 'rtl' : 'ltr'} className="min-h-screen bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
            <div className="grid min-h-screen lg:grid-cols-[260px_1fr]">
                <AdminSidebar
                    active={active}
                    adminEmail={adminEmail}
                    badges={{
                        'manual-payments': counts.manual_payments,
                        contacts: counts.contacts,
                        notifications: counts.notifications,
                    }}
                />

                <div className="min-w-0">
                    <div className="sticky top-0 z-30 flex items-center justify-end gap-2 border-b border-slate-200 bg-slate-50/90 px-4 py-2.5 backdrop-blur dark:border-slate-800 dark:bg-slate-950/90 sm:px-6 lg:px-8">
                        <a
                            href="/"
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 text-xs font-bold shadow-sm dark:border-slate-700 dark:bg-slate-900"
                        >
                            <Globe2 size={14} /> {text('فتح الموقع', 'Open website')}
                        </a>
                        <Link
                            href="/app"
                            className="inline-flex h-10 items-center gap-2 rounded-xl bg-sky-500 px-3 text-xs font-bold text-white shadow-sm"
                        >
                            <ExternalLink size={14} /> {text('فتح التطبيق', 'Open app')}
                        </Link>
                        <GuideButton standalone entry={adminGuide(active)} />
                        <AdminHeaderControls />
                        <AdminNotificationBell counts={counts} />
                    </div>

                    <main className="min-w-0 p-4 sm:p-6 lg:p-8">{children}</main>
                </div>
            </div>
        </div>
    );
}
