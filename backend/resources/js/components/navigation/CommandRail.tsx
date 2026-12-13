import {
    t,
    useLocale,
} from '@/lib/i18n';
import type {
    AppPageProps,
} from '@/types/app';
import {
    useWorkspaceRecords,
} from '@/lib/workspaceRecords';
import {
    Link,
    router,
    usePage,
} from '@inertiajs/react';
import {
    useEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import { createPortal } from 'react-dom';
import { RailToolsSection } from './RailTools';
import {
    SETTINGS_ACTIVE_EVENT,
    SETTINGS_GOTO_EVENT,
    settingsSectionList,
} from '@/lib/settingsSections';
import {
    Boxes,
    ChartColumn,
    ArrowLeft,
    ArrowRight,
    ChevronLeft,
    ChevronRight,
    Search,
    ContactRound,
    Factory,
    Gauge,
    ListTodo,
    PanelLeftClose,
    PanelLeftOpen,
    ReceiptText,
    Settings,
    Store,
    Sparkles,
    Star,
    Users,
    Warehouse,
    X,
    Zap,
    type LucideIcon,
} from 'lucide-react';

type NavigationItem = {
    label: string;

    description: string;

    href?: string;

    icon: LucideIcon;

    disabled?: boolean;

    badge?: number;
};

/** Small red counter on a nav icon, like the notification bell: tells the user something needs attention. */
function NavigationBadge({ count, href }: { count?: number; href?: string }) {
    const newPaths = usePage<{ platformReleases?: { newPaths?: string[] } }>().props.platformReleases?.newPaths ?? [];
    const ar = useLocale() === 'ar';

    if ((! count || count < 1) && href && newPaths.includes(href)) {
        return (
            <span className="absolute -end-2 -top-2 rounded-full bg-emerald-500 px-1.5 text-[9px] font-black leading-[16px] text-white ring-2 ring-[var(--ac-surface)]">
                {ar ? 'جديد' : 'NEW'}
            </span>
        );
    }

    if (! count || count < 1) return null;

    return (
        <span aria-label={String(count)} className="absolute -end-1.5 -top-1.5 grid min-w-[18px] place-items-center rounded-full bg-red-500 px-1 text-[10px] font-bold leading-[18px] text-white ring-2 ring-[var(--ac-surface)]">
            {count > 9 ? '9+' : count}
        </span>
    );
}

type CommandRailProps = {
    expanded: boolean;

    mobileOpen: boolean;

    onExpandedChange: (
        expanded: boolean,
    ) => void;

    onMobileOpenChange: (
        open: boolean,
    ) => void;

    /** Decided by the shell so the rail can switch before the page has loaded. */
    settingsMode?: boolean;
};

/**
 * Determine whether a navigation destination matches the current Inertia URL.
 *
 * Inventory itself remains exact so its nested Production surface receives the
 * active state independently.
 */
function destinationIsActive(
    currentUrl: string,
    href: string | undefined,
): boolean {
    if (! href) {
        return false;
    }

    if (
        href ===
        '/app'
    ) {
        return currentUrl ===
            '/app';
    }

    if (
        [
            '/app/invoices',
            '/app/invoices/purchases',
            '/app/receipts',
            '/app/payments',
            '/app/finance/taxes',
        ].includes(
            href,
        )
    ) {
        return currentUrl.startsWith(
            '/app/finance',
        )
            || currentUrl.startsWith(
                '/app/invoices',
            )
            || currentUrl.startsWith(
                '/app/payments',
            )
            || currentUrl.startsWith(
                '/app/receipts',
            )
            || currentUrl.startsWith(
                '/app/purchases',
            );
    }

    if (
        href ===
        '/app/inventory'
    ) {
        return currentUrl ===
            '/app/inventory'
            || currentUrl.startsWith(
                '/app/inventory/transfers',
            )
            || currentUrl.startsWith(
                '/app/inventory/intelligence',
            );
    }

    if (href === '/app/settings') {
        return currentUrl.startsWith('/app/settings')
            || currentUrl.startsWith('/app/roles')
            || currentUrl.startsWith('/app/mcp');
    }

    return currentUrl.startsWith(
        href,
    );
}

/**
 * Render AccoNova's adaptive primary command navigation.
 */
export function CommandRail({
    expanded: expandedPreference,
    mobileOpen,
    onExpandedChange,
    onMobileOpenChange,
    settingsMode,
}: CommandRailProps) {
    const locale =
        useLocale();

    const page =
        usePage<AppPageProps>();

    const activeOrganization =
        page.props
            .workspace
            .activeOrganization;

    const {
        favorites,
    } = useWorkspaceRecords(
        activeOrganization?.id
        ?? null,
    );

    const customPermissions =
        activeOrganization
            ?.permissions;

    /*
     * Keep Task Management as one primary rail destination. Custom roles land
     * on the first task surface they are actually allowed to open.
     */
    // The task permissions have their own list: the general feature list never contains them.
    const taskPermissions =
        activeOrganization
            ?.task_permissions;

    const taskManagementHref =
        ! taskPermissions
            ? '/app/task-management'
            : taskPermissions.includes('tasks.dashboard')
                ? '/app/task-management'
                : taskPermissions.includes('tasks.view')
                    ? '/app/task-management/tasks'
                    : taskPermissions.includes('tasks.projects.view')
                        ? '/app/task-management/projects'
                        : taskPermissions.includes('tasks.team')
                            ? '/app/task-management/team'
                            : null;

    const canAdminMcp = customPermissions
        ? customPermissions.includes('ai.admin.configure')
        : ['owner', 'admin'].includes(activeOrganization?.role ?? '');

    const navigationItems:
        NavigationItem[] = [
        {
            label:
                t(
                    'ui.command',
                ),

            description:
                t(
                    'ui.business_pulse',
                ),

            href:
                '/app',

            icon:
                Gauge,
        },

        {
            label: locale === 'ar' ? 'الإدخال السريع' : 'Quick entry',
            description: locale === 'ar'
                ? 'فواتير ونثريات وإنتاج وموظفين بسرعة'
                : 'Invoices, petty, production & staff fast',
            href: '/app/quick-entry',
            icon: Zap,
        },

        ...(taskManagementHref
            ? [
                  {
                      label:
                          locale ===
                          'ar'
                              ? 'إدارة المهام'
                              : 'Task Management',

                      description:
                          locale ===
                          'ar'
                              ? 'المهام والمشاريع وعبء العمل'
                              : 'Tasks, projects & workload',

                      href:
                          taskManagementHref,

                      icon:
                          ListTodo,
                  },
              ]
            : []),

        {
            label:
                t(
                    'ui.parties',
                ),

            description:
                t(
                    'ui.relationships',
                ),

            href:
                '/app/parties',

            icon:
                ContactRound,
        },

        {
            label:
                t(
                    'ui.products',
                ),

            description:
                t(
                    'ui.catalog',
                ),

            href:
                '/app/products',

            icon:
                Boxes,
        },

        {
            label:
                t(
                    'inventory.nav',
                ),

            description:
                t(
                    'inventory.navDescription',
                ),

            href:
                '/app/inventory',

            icon:
                Warehouse,
        },

        {
            label:
                locale ===
                'ar'
                    ? 'الإنتاج'
                    : 'Production',

            description:
                locale ===
                'ar'
                    ? 'الإنتاج والاستهلاك الفعلي'
                    : 'Production & actual usage',

            href:
                '/app/inventory/production',

            icon:
                Factory,
        },
    ];

    const builtinFinanceAccess =
        [
            'owner',
            'admin',
            'manager',
            'accountant',
        ].includes(
            activeOrganization
                ?.role
            ?? '',
        );

    const canViewSalesInvoices =
        customPermissions
            ? customPermissions.includes(
                  'finance.sales.view',
              )
            : builtinFinanceAccess;

    const canViewPurchaseInvoices =
        customPermissions
            ? customPermissions.includes(
                  'finance.purchases.view',
              )
            : builtinFinanceAccess;

    const canViewCash =
        customPermissions
            ? customPermissions.includes(
                  'finance.cash.view',
              )
            : builtinFinanceAccess;

    const canViewTaxes =
        customPermissions
            ? customPermissions.includes(
                  'finance.taxes.view',
              )
            : builtinFinanceAccess;

    const canReviewFinanceApprovals =
        customPermissions
            ? customPermissions.includes(
                  'finance.approvals.review',
              )
            : [
                'owner',
                'admin',
                'manager',
            ].includes(
                activeOrganization?.role
                ?? '',
            );

    const canViewFinance =
        canViewSalesInvoices
        || canViewPurchaseInvoices
        || canViewCash
        || canViewTaxes
        || canReviewFinanceApprovals;

    const financeHref =
        '/app/finance';

    if (canViewFinance) {
        navigationItems.push({
            label:
                locale ===
                'ar'
                    ? 'المالية'
                    : 'Finance',

            description:
                canReviewFinanceApprovals
                && ! canViewSalesInvoices
                && ! canViewPurchaseInvoices
                && ! canViewCash
                && ! canViewTaxes
                    ? (
                        locale === 'ar'
                            ? 'الموافقات المالية'
                            : 'Finance approvals'
                    )
                    : (
                        locale === 'ar'
                            ? 'الفواتير والقبض والدفع والضرائب'
                            : 'Invoices, cash & taxes'
                    ),

            href:
                financeHref,

            icon:
                ReceiptText,
        });
    }

    if (
        canViewSalesInvoices
        || canViewPurchaseInvoices
    ) {
        navigationItems.push({
            label:
                locale === 'ar'
                    ? 'التقارير'
                    : 'Reports',

            description:
                locale === 'ar'
                    ? 'أعمار الذمم والتحليلات المالية'
                    : 'Aging & financial reports',

            href:
                '/app/reports',

            icon:
                ChartColumn,
        });
    }

    navigationItems.push({
        label:
            t(
                'staff.title',
            ),

        description:
            t(
                'staff.subtitle',
            ),

        href:
            '/app/staff',

        icon:
            Users,
    });

    if (
        activeOrganization?.role === 'owner'
        || activeOrganization?.role === 'admin'
    ) {
        navigationItems.push({
            label: locale === 'ar' ? 'متجر الأدوات' : 'Tools marketplace',

            description: locale === 'ar'
                ? 'أدوات إضافية لنظامك'
                : 'Extra tools for your system',

            href: '/app/marketplace',

            icon: Store,

            badge: Number(page.props.marketplaceBadge ?? 0),
        });

        navigationItems.push({
            label:
                t(
                    'settings.title',
                ),

            description:
                t(
                    'settings.subtitle',
                ),

            href:
                '/app/settings',

            icon:
                Settings,
        });
    }

    /*
     * Custom workspace roles receive only destinations their explicit
     * permissions allow. Production follows Inventory visibility.
     */
    const permissionByDestination:
        Record<
            string,
            string
        > = {
        '/app/ai':
            'ai.assistant.use',

        '/app/mcp':
            'ai.admin.configure',

        '/app/products':
            'products.view',

        '/app/parties':
            'parties.view',

        '/app/inventory':
            'inventory.view',

        '/app/inventory/production':
            'inventory.view',

        /*
         * Finance and Reports are already conditionally added above using the
         * union of the relevant permissions. Do not force them back through a
         * single sales permission here, otherwise approval-only reviewers and
         * purchase-only users lose destinations they are explicitly allowed
         * to open.
         */
        '/app/finance/taxes':
            'finance.taxes.view',
    };

    const visibleItems =
        customPermissions
            ? navigationItems.filter(
                  (
                      item,
                  ) => {
                      if (! item.href) {
                          return true;
                      }

                      const permission =
                          permissionByDestination[
                              item.href
                          ];

                      if (
                          item.href === '/app/finance'
                      ) {
                          return canViewFinance;
                      }

                      if (
                          item.href === '/app/reports'
                      ) {
                          return canViewSalesInvoices
                              || canViewPurchaseInvoices;
                      }

                      return ! permission
                          ||
                          customPermissions.includes(
                              permission,
                          );
                  },
              )
            : navigationItems;

    const sectionOf = (href: string | undefined): string => {
        if (! href) {
            return 'main';
        }

        if (
            href === '/app'
            || href === '/app/quick-entry'
            || href.startsWith('/app/task-management')
        ) {
            return 'main';
        }

        if (
            href.startsWith('/app/finance')
            || href === '/app/reports'
            || ['/app/invoices', '/app/payments', '/app/receipts', '/app/purchases'].includes(href)
        ) {
            return 'money';
        }

        if (href === '/app/marketplace') {
            return 'tools';
        }

        if (href === '/app/staff') {
            return 'team';
        }

        return 'ops';
    };

    const navigationSections = [
        { key: 'main', label: '' },
        { key: 'ops', label: locale === 'ar' ? 'العمليات' : 'Operations' },
        { key: 'money', label: locale === 'ar' ? 'المالية والتقارير' : 'Finance & reports' },
        { key: 'team', label: locale === 'ar' ? 'الفريق والأدوات' : 'Team & tools' },
    ].map((section) => ({
        ...section,
        items: visibleItems.filter(
            (item) => item.href !== '/app/settings' && sectionOf(item.href) === section.key,
        ),
    }));

    const [palette, setPalette] = useState<string | null>(null);

    const inSettings = settingsMode ?? (page.url.startsWith('/app/settings') && ['owner', 'admin'].includes(activeOrganization?.role ?? ''));
    const expanded = expandedPreference && ! inSettings;
    const onSettingsPage = page.url.split('?')[0] === '/app/settings';
    const sectionList = settingsSectionList(locale === 'ar');

    const [settingsActive, setSettingsActive] = useState<string>(() => {
        if (typeof window === 'undefined') {
            return 'general';
        }

        return new URLSearchParams(window.location.search).get('section') ?? 'general';
    });
    const [settingsQuery, setSettingsQuery] = useState('');

    useEffect(() => {
        const onActive = (event: Event) => {
            setSettingsActive((event as CustomEvent<string>).detail);
        };

        window.addEventListener(SETTINGS_ACTIVE_EVENT, onActive);

        return () => window.removeEventListener(SETTINGS_ACTIVE_EVENT, onActive);
    }, []);

    const openSettingsSection = (key: string): void => {
        setSettingsActive(key);

        if (onSettingsPage) {
            window.dispatchEvent(new CustomEvent(SETTINGS_GOTO_EVENT, { detail: key }));
        } else {
            router.visit('/app/settings?section=' + key);
        }
    };

    return (
        <>
            <NavigationPalette
                open={palette !== null}
                sectionKey={palette}
                sections={navigationSections}
                onClose={() => setPalette(null)}
                locale={locale}
            />

            <aside
                className={[
                    'ac-app-nav ac-rail-dark fixed inset-y-0 start-0 z-50 hidden shadow-none transition-[width] duration-300 ease-out md:flex',
                    inSettings
                        ? 'w-[280px]'
                        : expanded
                            ? 'w-[232px]'
                            : 'w-[64px]',
                ].join(
                    ' ',
                )}
            >
                <div className={['flex h-full shrink-0 flex-col', expanded ? 'w-[232px]' : 'w-[64px]'].join(' ')}>
                <div
                    className={[
                        'flex h-14 shrink-0 items-center transition-[padding] duration-300',
                        expanded
                            ? 'justify-start px-4'
                            : 'justify-center px-2',
                    ].join(
                        ' ',
                    )}
                >
                    <Link
                        href="/app"
                        aria-label={t(
                            'ui.acconova_home',
                        )}
                        className="group flex min-w-0 items-center gap-3"
                    >
                        <div className="relative flex size-9 shrink-0 items-center justify-center rounded-[11px] bg-[var(--ac-accent)] text-[11px] font-bold tracking-[-0.02em] text-white transition duration-300 group-hover:brightness-110">
                            AN

                            {inSettings && (
                                <span
                                    title={locale === 'ar' ? 'رجوع' : 'Back'}
                                    className="absolute inset-0 hidden items-center justify-center rounded-[11px] bg-white text-[#15181d] group-hover:flex"
                                >
                                    {locale === 'ar' ? <ArrowRight size={17} /> : <ArrowLeft size={17} />}
                                </span>
                            )}

                            <span className="absolute -end-1 -top-1 size-2.5 rounded-full border-2 border-[#15181d] bg-emerald-400 motion-safe:animate-pulse" />
                        </div>

                        <div
                            className={[
                                'min-w-0 overflow-hidden transition-all duration-300',
                                expanded
                                    ? 'max-w-[150px] opacity-100'
                                    : 'max-w-0 opacity-0',
                            ].join(
                                ' ',
                            )}
                        >
                            <p className="whitespace-nowrap text-sm font-semibold tracking-[-0.03em] text-[var(--ac-text)]">
                                AccoNova
                            </p>

                            <p className="mt-0.5 whitespace-nowrap text-[8px] font-semibold uppercase tracking-[0.18em] text-[var(--ac-text-muted)]">
                                {t(
                                    'ui.operating_system',
                                )}
                            </p>
                        </div>
                    </Link>
                </div>

                <nav className="flex flex-1 flex-col gap-0.5 overflow-y-auto px-2 pb-3 pt-1">
                    {navigationSections.map((section, index) => (
                        <div key={section.key} className={section.items.length ? '' : 'hidden'}>
                            {section.label ? (
                                expanded ? (
                                    <button
                                        type="button"
                                        onClick={() => setPalette(section.key)}
                                        className="mb-0.5 mt-3 flex w-full items-center gap-1 rounded-[8px] px-2.5 py-1 text-[11px] font-semibold text-[var(--ac-text-muted)] transition hover:bg-[var(--ac-button-hover-bg)] hover:text-[var(--ac-text)]"
                                    >
                                        {section.label}
                                        {locale === 'ar' ? <ChevronLeft size={12} /> : <ChevronRight size={12} />}
                                    </button>
                                ) : (
                                    <div className="mx-2 my-2 border-t border-[var(--ac-line)]" />
                                )
                            ) : index > 0 ? null : null}

                            <div className="flex flex-col gap-0.5">
                                {section.items.map((item) => (
                                    <DesktopNavigationItem
                                        key={item.label}
                                        item={item}
                                        active={destinationIsActive(page.url, item.href)}
                                        expanded={expanded}
                                    />
                                ))}
                            </div>
                        </div>
                    ))}

                    <RailToolsSection
                        enabled={visibleItems.some((item) => item.href === '/app/marketplace')}
                        expanded={expanded}
                        ar={locale === 'ar'}
                        badge={Number(page.props.marketplaceBadge ?? 0)}
                        currentUrl={page.url}
                    />
                </nav>



                {visibleItems
                    .filter((item) => item.href === '/app/settings')
                    .map((item) => (
                        <div
                            key={item.label}
                            className="shrink-0 px-2 pb-1"
                        >
                            <DesktopNavigationItem
                                item={item}
                                active={destinationIsActive(page.url, item.href)}
                                expanded={expanded}
                            />
                        </div>
                    ))}


                {favorites.length > 0 && (
                    <div className="border-t border-[var(--ac-line)] px-2 py-3">
                        {expanded && (
                            <p className="mb-2 flex items-center gap-2 px-2 text-[9px] font-bold uppercase tracking-[0.14em] text-[var(--ac-text-muted)]">
                                <Star size={11} />
                                {locale === 'ar' ? 'المفضلة' : 'Favorites'}
                            </p>
                        )}

                        <div className="space-y-1">
                            {favorites.slice(0, expanded ? 5 : 3).map((favorite) => (
                                <Link
                                    key={favorite.key}
                                    href={favorite.href}
                                    title={expanded ? undefined : favorite.label}
                                    className={[
                                        'flex min-h-10 items-center rounded-[13px] text-[var(--ac-text-soft)] transition hover:bg-[var(--ac-button-hover-bg)]',
                                        expanded
                                            ? 'gap-2 px-2'
                                            : 'justify-center px-1',
                                    ].join(' ')}
                                >
                                    <span className="flex size-8 shrink-0 items-center justify-center rounded-[10px] bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]">
                                        <Star size={12} fill="currentColor" />
                                    </span>

                                    {expanded && (
                                        <span className="min-w-0 flex-1 truncate text-[10px] font-semibold">
                                            {favorite.label}
                                        </span>
                                    )}
                                </Link>
                            ))}
                        </div>
                    </div>
                )}

                <div className="p-2">
                    <button
                        type="button"
                        aria-label={
                            expanded
                                ? t(
                                      'ui.collapse_navigation',
                                  )
                                : t(
                                      'ui.expand_navigation',
                                  )
                        }
                        onClick={() =>
                            onExpandedChange(
                                ! expanded,
                            )
                        }
                        className={[
                            'flex h-11 w-full items-center rounded-[14px] text-[var(--ac-text-muted)] transition hover:bg-[var(--ac-bg-soft)] hover:text-[var(--ac-text)]',
                            expanded
                                ? 'justify-start gap-3 px-3'
                                : 'justify-center px-2',
                        ].join(
                            ' ',
                        )}
                    >
                        {expanded ? (
                            <PanelLeftClose
                                size={
                                    17
                                }
                            />
                        ) : (
                            <PanelLeftOpen
                                size={
                                    17
                                }
                            />
                        )}

                        {expanded && (
                            <span className="text-xs font-semibold">
                                {t(
                                    'ui.collapse',
                                )}
                            </span>
                        )}
                    </button>
                </div>
                </div>

                {inSettings && (
                    <div className="ac-settings-panel flex h-full w-[216px] shrink-0 flex-col border-s border-white/[0.07]">
                        <Link
                            href="/app"
                            prefetch="hover"
                            data-flip="idle"
                            onMouseEnter={(event) => { event.currentTarget.dataset.flip = 'in'; }}
                            onMouseLeave={(event) => { event.currentTarget.dataset.flip = 'out'; }}
                            className="ac-flip flex h-14 shrink-0 items-center gap-2 px-4 text-[var(--ac-text)]"
                        >
                            {locale === 'ar' ? <ArrowRight size={16} /> : <ArrowLeft size={16} />}
                            <span className="ac-settings-label relative block h-5 overflow-hidden text-sm font-semibold leading-5">
                                <span className="ac-flip-a block">{locale === 'ar' ? 'الإعدادات' : 'Settings'}</span>
                                <span className="ac-flip-b absolute inset-x-0 top-0 block">{locale === 'ar' ? 'رجوع' : 'Back'}</span>
                            </span>
                        </Link>

                        <label className="relative mx-3 mb-2 block">
                            <Search size={13} className="pointer-events-none absolute start-2.5 top-1/2 -translate-y-1/2 text-[var(--ac-text-muted)]" />
                            <input
                                value={settingsQuery}
                                onChange={(event) => setSettingsQuery(event.target.value)}
                                placeholder={locale === 'ar' ? 'ابحث في الإعدادات' : 'Search settings'}
                                className="h-8 w-full rounded-[9px] border border-white/10 bg-white/[0.06] ps-8 pe-2 text-xs text-[var(--ac-text)] outline-none placeholder:text-[var(--ac-text-muted)] focus:border-white/25"
                            />
                        </label>

                        <nav className="flex flex-1 flex-col gap-0.5 overflow-y-auto px-2 pb-3">
                            {sectionList
                                .filter((entry) => settingsQuery.trim() === '' || entry.label.toLowerCase().includes(settingsQuery.trim().toLowerCase()))
                                .map((entry) => {
                                    const Icon = entry.icon;
                                    const active = settingsActive === entry.key;

                                    return (
                                        <button
                                            key={entry.key}
                                            type="button"
                                            onClick={() => openSettingsSection(entry.key)}
                                            className={[
                                                'flex h-8 items-center gap-2.5 rounded-[9px] px-2.5 text-start transition',
                                                active
                                                    ? 'bg-white/[0.12] font-semibold text-white'
                                                    : 'text-[var(--ac-text-soft)] hover:bg-white/[0.07] hover:text-white',
                                            ].join(' ')}
                                        >
                                            <Icon size={16} strokeWidth={active ? 2.1 : 1.75} className="shrink-0" />
                                            <span className="truncate text-[13px] font-medium">{entry.label}</span>
                                        </button>
                                    );
                                })}
                        </nav>
                    </div>
                )}
            </aside>

            <div
                aria-hidden={
                    ! mobileOpen
                }
                onClick={() =>
                    onMobileOpenChange(
                        false,
                    )
                }
                className={[
                    'fixed inset-0 z-[70] bg-[var(--ac-text)]/22 backdrop-blur-[3px] transition-opacity duration-300 md:hidden',
                    mobileOpen
                        ? 'pointer-events-auto opacity-100'
                        : 'pointer-events-none opacity-0',
                ].join(
                    ' ',
                )}
            />

            <aside
                className={[
                    'ac-app-nav fixed inset-y-0 start-0 z-[80] flex w-[min(84vw,310px)] flex-col border-e border-[var(--ac-line)] bg-[var(--ac-chrome)] shadow-none transition-transform duration-300 ease-out md:hidden',
                    mobileOpen
                        ? 'translate-x-0'
                        : '-translate-x-full rtl:translate-x-full',
                ].join(
                    ' ',
                )}
                style={{
                    paddingTop:
                        'env(safe-area-inset-top)',

                    paddingBottom:
                        'env(safe-area-inset-bottom)',
                }}
            >
                <div className="flex h-[68px] items-center justify-between border-b border-[var(--ac-line)] px-4">
                    <Link
                        href="/app"
                        onClick={() =>
                            onMobileOpenChange(
                                false,
                            )
                        }
                        className="flex items-center gap-3"
                    >
                        <div className="relative flex size-10 items-center justify-center rounded-[14px] bg-[var(--ac-text)] text-[10px] font-bold text-white">
                            AN

                            <span className="absolute -end-1 -top-1 size-2.5 rounded-full border-2 border-white bg-[var(--ac-accent)] motion-safe:animate-pulse" />
                        </div>

                        <div>
                            <p className="text-sm font-semibold tracking-[-0.03em]">
                                AccoNova
                            </p>

                            <p className="text-[8px] font-semibold uppercase tracking-[0.17em] text-[var(--ac-text-muted)]">
                                {t(
                                    'ui.business_operating_system',
                                )}
                            </p>
                        </div>
                    </Link>

                    <button
                        type="button"
                        aria-label={t(
                            'ui.close_navigation',
                        )}
                        onClick={() =>
                            onMobileOpenChange(
                                false,
                            )
                        }
                        className="flex size-10 items-center justify-center rounded-[14px] bg-[var(--ac-bg-soft)] text-[var(--ac-text-soft)]"
                    >
                        <X
                            size={
                                18
                            }
                        />
                    </button>
                </div>

                <div className="flex min-h-0 flex-1 flex-col overflow-y-auto overscroll-contain">
                <nav className="flex shrink-0 flex-col gap-1.5 px-3 py-4">
                    {visibleItems.map(
                        (
                            item,
                        ) => (
                            <MobileNavigationItem
                                key={
                                    item.label
                                }
                                item={
                                    item
                                }
                                active={destinationIsActive(
                                    page.url,
                                    item.href,
                                )}
                                onNavigate={() =>
                                    onMobileOpenChange(
                                        false,
                                    )
                                }
                            />
                        ),
                    )}
                </nav>

                {favorites.length > 0 && (
                    <div className="mx-3 mt-3 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-3">
                        <p className="mb-2 flex items-center gap-2 text-[9px] font-bold uppercase tracking-[0.14em] text-[var(--ac-text-muted)]">
                            <Star size={11} />
                            {locale === 'ar' ? 'المفضلة' : 'Favorites'}
                        </p>

                        <div className="space-y-1">
                            {favorites.slice(0, 5).map((favorite) => (
                                <Link
                                    key={favorite.key}
                                    href={favorite.href}
                                    onClick={() => onMobileOpenChange(false)}
                                    className="flex items-center gap-2 rounded-[12px] px-2 py-2 text-xs text-[var(--ac-text-soft)] transition hover:bg-[var(--ac-surface-soft)]"
                                >
                                    <Star size={12} className="shrink-0 text-[var(--ac-accent)]" fill="currentColor" />
                                    <span className="min-w-0 flex-1 truncate">
                                        {favorite.label}
                                    </span>
                                </Link>
                            ))}
                        </div>
                    </div>
                )}

                <div className="m-3 shrink-0 rounded-[18px] bg-[var(--ac-accent-soft)] p-4">
                    <div className="flex items-center gap-2 text-[var(--ac-accent-strong)]">
                        <Sparkles
                            size={
                                15
                            }
                        />

                        <span className="text-[10px] font-semibold uppercase tracking-[0.16em]">
                            {t(
                                'ui.business_signal',
                            )}
                        </span>
                    </div>

                    <p className="mt-2 text-xs leading-5 text-[var(--ac-text-soft)]">
                        {t(
                            'ui.keep_the_business_moving_from_one_operating_surface',
                        )}
                    </p>
                </div>
                </div>
            </aside>
        </>
    );
}

type DesktopNavigationItemProps = {
    item: NavigationItem;

    active: boolean;

    expanded: boolean;
};

/**
 * Render one desktop command-rail destination.
 */
function DesktopNavigationItem({
    item,
    active,
    expanded,
}: DesktopNavigationItemProps) {
    const Icon = item.icon;

    const content = (
        <>
            <span className="relative flex size-5 shrink-0 items-center justify-center">
                <Icon size={16} strokeWidth={active ? 2.1 : 1.75} />

                <NavigationBadge count={item.badge} href={item.href} />
            </span>

            {expanded && (
                <span className="min-w-0 flex-1 truncate text-[13px] font-medium">
                    {item.label}
                </span>
            )}
        </>
    );

    const base = [
        'relative flex h-8 items-center rounded-[9px] transition duration-150',
        expanded ? 'gap-2.5 px-2.5' : 'justify-center px-0',
    ].join(' ');

    if (item.disabled || ! item.href) {
        return (
            <div title={expanded ? undefined : item.label} className={base + ' opacity-35'}>
                {content}
            </div>
        );
    }

    return (
        <Link
            href={item.href}
            prefetch="hover"
            cacheFor="60s"
            title={expanded ? undefined : item.label}
            className={[
                base,
                active
                    ? 'bg-white/[0.12] font-semibold text-white'
                    : 'text-[var(--ac-text-soft)] hover:bg-white/[0.07] hover:text-white',
            ].join(' ')}
        >
            {content}
        </Link>
    );
}

type PaletteSection = {
    key: string;
    label: string;
    items: NavigationItem[];
};

/**
 * Command-palette style popup opened from a section heading in the rail.
 */
function NavigationPalette({
    open,
    sectionKey,
    sections,
    onClose,
    locale,
}: {
    open: boolean;
    sectionKey: string | null;
    sections: PaletteSection[];
    onClose: () => void;
    locale: string;
}) {
    const ar = locale === 'ar';
    const [query, setQuery] = useState('');
    const [scoped, setScoped] = useState(true);
    const [cursor, setCursor] = useState(0);
    const input = useRef<HTMLInputElement | null>(null);

    const section = sections.find((entry) => entry.key === sectionKey) ?? null;

    useEffect(() => {
        if (open) {
            setQuery('');
            setScoped(true);
            setCursor(0);
            window.setTimeout(() => input.current?.focus(), 30);
        }
    }, [open, sectionKey]);

    const results = useMemo(() => {
        const pool = scoped && section
            ? section.items
            : sections.flatMap((entry) => entry.items);
        const needle = query.trim().toLowerCase();

        return pool.filter((item) => item.href && (
            needle === ''
            || item.label.toLowerCase().includes(needle)
            || item.description.toLowerCase().includes(needle)
        ));
    }, [scoped, section, sections, query]);

    useEffect(() => {
        setCursor(0);
    }, [query, scoped]);

    useEffect(() => {
        if (! open) {
            return;
        }

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                onClose();
            } else if (event.key === 'ArrowDown') {
                event.preventDefault();
                setCursor((value) => Math.min(results.length - 1, value + 1));
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                setCursor((value) => Math.max(0, value - 1));
            } else if (event.key === 'Enter' && results[cursor]?.href) {
                router.visit(results[cursor].href as string);
                onClose();
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [open, results, cursor, onClose]);

    if (! open || typeof document === 'undefined') {
        return null;
    }

    return createPortal(
        <div className="fixed inset-0 z-[120] flex items-start justify-center px-4 pt-[14vh]" role="dialog" aria-modal="true">
            <button
                type="button"
                aria-label={ar ? 'إغلاق' : 'Close'}
                className="absolute inset-0 bg-black/35 backdrop-blur-[2px]"
                onClick={onClose}
            />

            <div className="relative w-full max-w-[620px] overflow-hidden rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] text-[var(--ac-text)] shadow-[0_30px_80px_rgba(0,0,0,.28)]">
                <div className="flex items-center gap-2 border-b border-[var(--ac-line)] px-4 py-3">
                    <Search size={16} className="shrink-0 text-[var(--ac-text-muted)]" />

                    {scoped && section && (
                        <span className="inline-flex shrink-0 items-center gap-1.5 rounded-[8px] bg-[var(--ac-bg-soft)] px-2 py-1 text-xs font-semibold">
                            {section.label}
                            <button
                                type="button"
                                aria-label={ar ? 'إزالة الفلتر' : 'Remove filter'}
                                onClick={() => setScoped(false)}
                                className="text-[var(--ac-text-muted)] hover:text-[var(--ac-text)]"
                            >
                                <X size={12} />
                            </button>
                        </span>
                    )}

                    <input
                        ref={input}
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        placeholder={ar ? 'ابحث…' : 'Search…'}
                        className="h-8 min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-[var(--ac-text-muted)]"
                    />
                </div>

                <div className="max-h-[52vh] overflow-y-auto p-2">
                    {scoped && section && (
                        <p className="px-3 pb-1 pt-2 text-[11px] font-semibold text-[var(--ac-text-muted)]">
                            {section.label}
                        </p>
                    )}

                    {results.length === 0 ? (
                        <p className="px-3 py-8 text-center text-xs text-[var(--ac-text-muted)]">
                            {ar ? 'لا توجد نتائج.' : 'No results.'}
                        </p>
                    ) : results.map((item, index) => {
                        const Icon = item.icon;

                        return (
                            <Link
                                key={item.label}
                                href={item.href as string}
                                onClick={onClose}
                                onMouseEnter={() => setCursor(index)}
                                className={[
                                    'flex items-center gap-3 rounded-[11px] px-3 py-2.5 transition',
                                    index === cursor ? 'bg-[var(--ac-bg-soft)]' : '',
                                ].join(' ')}
                            >
                                <span className="flex size-8 shrink-0 items-center justify-center rounded-[9px] bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]">
                                    <Icon size={16} />
                                </span>
                                <span className="min-w-0">
                                    <strong className="block text-[13px] font-semibold">{item.label}</strong>
                                    <span className="block truncate text-[11px] text-[var(--ac-text-muted)]">{item.description}</span>
                                </span>
                            </Link>
                        );
                    })}
                </div>
            </div>
        </div>,
        document.body,
    );
}

type MobileNavigationItemProps = {
    item: NavigationItem;

    active: boolean;

    onNavigate: () => void;
};

/**
 * Render one mobile navigation destination.
 */
function MobileNavigationItem({
    item,
    active,
    onNavigate,
}: MobileNavigationItemProps) {
    const Icon =
        item.icon;

    if (
        item.disabled
        ||
        ! item.href
    ) {
        return (
            <div className="flex items-center gap-3 rounded-[16px] px-3 py-3 opacity-35">
                <div className="flex size-10 items-center justify-center rounded-[13px] bg-[var(--ac-bg-soft)]">
                    <Icon
                        size={
                            17
                        }
                    />
                </div>

                <div>
                    <p className="text-sm font-semibold">
                        {
                            item.label
                        }
                    </p>

                    <p className="mt-0.5 text-[11px] text-[var(--ac-text-muted)]">
                        {
                            item.description
                        }
                    </p>
                </div>
            </div>
        );
    }

    return (
        <Link
            href={
                item.href
            }
            onClick={
                onNavigate
            }
            className={[
                'flex items-center gap-3 rounded-[16px] px-3 py-3 transition',
                active
                    ? 'bg-[var(--ac-button-hover-bg)]'
                    : 'hover:bg-[var(--ac-button-hover-bg)]',
            ].join(
                ' ',
            )}
        >
            <div
                className={[
                    'relative flex size-10 shrink-0 items-center justify-center rounded-[13px]',
                    active
                        ? 'bg-white shadow-[var(--ac-shadow-soft)]'
                        : 'bg-[var(--ac-bg-soft)]',
                ].join(
                    ' ',
                )}
            >
                <Icon
                    size={
                        17
                    }
                />

                <NavigationBadge count={item.badge} href={item.href} />
            </div>

            <div className="min-w-0 flex-1">
                <p className="text-sm font-semibold">
                    {
                        item.label
                    }
                </p>

                <p className="mt-0.5 text-[11px] text-[var(--ac-text-muted)]">
                    {
                        item.description
                    }
                </p>
            </div>
        </Link>
    );
}
