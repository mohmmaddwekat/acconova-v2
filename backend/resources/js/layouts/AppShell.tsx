import { confirmBeforeNavigationOrDraftRestore, requestConfirmation } from '@/lib/confirmation';
import {
    useCallback,
    useEffect,
    useState,
    type PropsWithChildren,
} from 'react';
import {
    router,
    usePage,
} from '@inertiajs/react';

import { GoogleImportSourceBar } from '@/components/imports/GoogleImportSourceBar';
import { MarketplaceProvider, MarketplaceZone } from '@/components/marketplace/MarketplaceSlot';
import { CommandRail } from '@/components/navigation/CommandRail';
import { PlatformAnnouncementBar } from '@/components/navigation/PlatformAnnouncementBar';
import { ContextBar } from '@/components/navigation/ContextBar';
import { useLocale } from '@/lib/i18n';
import { apiRequest } from '@/lib/http';
import { applyPendingRemount, useLivePending, useLiveWatcher } from '@/lib/live';
import {
    applyProfilePreferences,
    bindSystemTheme,
    cachedProfilePreferences,
    defaultProfilePreferences,
    type ProfilePreferences,
} from '@/lib/profilePreferences';

/**
 * Provide AccoNova's responsive authenticated application shell.
 *
 * Desktop and tablet screens use a collapsible command rail while phones use
 * a slide-in navigation drawer. The application content follows the rail
 * width smoothly instead of jumping between layouts.
 */
export function AppShell({ children }: PropsWithChildren) {
    const [railExpanded, setRailExpanded] = useState(false);
    const [mobileNavigationOpen, setMobileNavigationOpen] = useState(false);
    const page = usePage();
    const aiSlotRef = useCallback((element: HTMLDivElement | null) => {
        if (element) window.dispatchEvent(new CustomEvent('acconova:ai-slot', { detail: element }));
    }, []);

    useLiveWatcher();
    const livePending = useLivePending();
    const liveAr = useLocale() === 'ar';

    /* A visit's target is applied to the shell at once, so the rail switches before the page arrives. */
    const [pendingPath, setPendingPath] = useState<string | null>(null);

    useEffect(() => {
        const offStart = router.on('start', event => setPendingPath(event.detail.visit.method === 'get' ? event.detail.visit.url.pathname : null));
        const offFinish = router.on('finish', () => setPendingPath(null));

        return () => {
            offStart();
            offFinish();
        };
    }, []);

    const currentPath = page.url.split('?')[0];
    const organizationRole = (page.props as { workspace?: { activeOrganization?: { role?: string } | null } }).workspace?.activeOrganization?.role ?? '';
    const settingsMode = (pendingPath ?? currentPath).startsWith('/app/settings') && ['owner', 'admin'].includes(organizationRole);
    const showsTools = currentPath.startsWith('/app') && ! currentPath.startsWith('/app/marketplace');
    const supportsGoogleImportSource = currentPath.endsWith('/import')
        || currentPath === '/app/finance/bank-reconciliation';

    /*
     * Global fallback form guard.
     *
     * Feature-rich editors use their own precise dirty-state hooks. This
     * delegated guard covers every other authenticated HTML form so smaller
     * modules cannot silently discard typed values. Auto-save Settings is
     * intentionally excluded.
     */
    useEffect(() => {
        if (page.url.split('?')[0] === '/app/settings') {
            return;
        }

        const dirtyForms = new Set<HTMLFormElement>();

        const resolveForm = (event: Event): HTMLFormElement | null => {
            const target = event.target;

            if (! (target instanceof HTMLElement)) {
                return null;
            }

            const form = target.closest('form');

            if (
                ! form
                || form.dataset.acManagedDirty === 'true'
                || form.dataset.acUnsavedGuard === 'off'
                || form.closest('[data-ai-sidekick]')
            ) {
                return null;
            }

            return form;
        };

        const markDirty = (event: Event): void => {
            const form = resolveForm(event);

            if (form) {
                dirtyForms.add(form);
            }
        };

        const clearForm = (event: Event): void => {
            const form = event.target instanceof HTMLFormElement
                ? event.target
                : resolveForm(event);

            if (form) {
                dirtyForms.delete(form);
            }
        };

        const beforeUnload = (event: BeforeUnloadEvent): void => {
            if (dirtyForms.size === 0) {
                return;
            }

            event.preventDefault();
            event.returnValue = '';
        };

        const removeBefore = router.on('before', event => {
            if (dirtyForms.size === 0) {
                return;
            }

            if (! confirmBeforeNavigationOrDraftRestore(
                document.documentElement.lang === 'ar'
                    ? 'لديك تغييرات غير محفوظة. هل تريد المغادرة بدون حفظ؟'
                    : 'You have unsaved changes. Leave without saving?',
            )) {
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
    }, [page.url]);

    useEffect(() => {
        const cached = cachedProfilePreferences()
            ?? defaultProfilePreferences();

        applyProfilePreferences(cached);

        let unbindSystemTheme = bindSystemTheme(cached);
        const controller = new AbortController();

        apiRequest<{
            settings: Partial<ProfilePreferences> | null;
        }>('/api/profile/preferences', {
            signal: controller.signal,
        })
            .then(response => {
                const preferences = {
                    ...defaultProfilePreferences(),
                    ...response.settings,
                };

                applyProfilePreferences(preferences);
            })
            .catch(() => undefined);

        const handlePreferences = (event: Event): void => {
            const preferences = (
                event as CustomEvent<ProfilePreferences>
            ).detail;

            if (! preferences) {
                return;
            }

            unbindSystemTheme();
            unbindSystemTheme = bindSystemTheme(preferences);
        };

        window.addEventListener(
            'acconova:profile-preferences',
            handlePreferences,
        );

        return () => {
            controller.abort();
            unbindSystemTheme();
            window.removeEventListener(
                'acconova:profile-preferences',
                handlePreferences,
            );
        };
    }, []);

    return (
        <div className="ac-app-shell relative min-h-dvh min-w-0 overflow-x-clip bg-[var(--ac-bg)] text-[var(--ac-text)] md:bg-[#15181d]">
            {livePending && (
                <div
                    role="status"
                    className="fixed inset-x-0 bottom-4 z-[80] mx-auto flex w-max max-w-[92vw] items-center gap-3 rounded-[14px] bg-[#0e2347] px-4 py-2.5 text-sm text-white shadow-lg"
                >
                    <span>
                        {liveAr
                            ? 'تغيّرت بيانات من مكان آخر. لم أحدّث الصفحة حتى لا تضيع كتابتك.'
                            : 'Data changed elsewhere. The page was not refreshed so your typing is kept.'}
                    </span>
                    <button
                        type="button"
                        className="rounded-[10px] bg-white px-3 py-1 text-xs font-bold text-[#0e2347]"
                        onClick={async () => {
                            if ((await requestConfirmation(liveAr ? 'سيتم تحديث الصفحة وتضيع الكتابة غير المحفوظة. متابعة؟' : 'The page will refresh and unsaved typing will be lost. Continue?'))) {
                                applyPendingRemount();
                            }
                        }}
                    >
                        {liveAr ? 'حدّث الآن' : 'Refresh now'}
                    </button>
                </div>
            )}
            <div
                aria-hidden="true"
                className="pointer-events-none fixed inset-0 -z-10 overflow-hidden"
            >
                <div className="absolute -start-24 top-16 size-80 rounded-full bg-[var(--ac-accent)]/[0.055] blur-[100px] motion-safe:animate-pulse" />
                <div className="absolute end-[-10rem] top-[30%] size-[28rem] rounded-full bg-[var(--ac-info)]/[0.035] blur-[120px]" />
            </div>

            <CommandRail
                expanded={railExpanded}
                settingsMode={settingsMode}
                mobileOpen={mobileNavigationOpen}
                onExpandedChange={setRailExpanded}
                onMobileOpenChange={setMobileNavigationOpen}
            />

            <div
                className={[
                    'min-h-dvh min-w-0 transition-[padding] duration-300 ease-out md:flex md:h-dvh md:gap-2 md:overflow-hidden md:py-1.5 md:pe-1.5',
                    settingsMode
                        ? 'md:ps-[280px]'
                        : railExpanded
                            ? 'md:ps-[232px]'
                            : 'md:ps-[64px]',
                ].join(' ')}
            >
                <div scroll-region="" className="min-h-dvh min-w-0 bg-[var(--ac-bg)] md:flex-1 md:h-[calc(100dvh-12px)] md:min-h-0 md:overflow-y-auto md:overflow-x-clip md:rounded-[16px]">
                    <PlatformAnnouncementBar />

                    <ContextBar
                        onOpenNavigation={() => setMobileNavigationOpen(true)}
                    />

                    <div className="min-w-0">
                        {supportsGoogleImportSource && <GoogleImportSourceBar />}
                        {showsTools ? <MarketplaceProvider><MarketplaceZone position="top" />{children}<MarketplaceZone position="bottom" /></MarketplaceProvider> : children}
                    </div>
                </div>

                <div id="ai-slot" data-ai-sidekick="" ref={aiSlotRef} className="md:contents" />
            </div>
        </div>
    );
}
