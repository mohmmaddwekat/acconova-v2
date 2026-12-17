import {
    ChevronLeft,
    ChevronRight,
    CircleHelp,
    Menu,
    Star,
} from 'lucide-react';
import { useState } from 'react';

import { GuidePanel } from '@/components/navigation/GuidePanel';

import { AiToggleButton } from '@/components/ai/AiToggleButton';
import {
    AccountMenu,
} from '@/components/navigation/AccountMenu';
import {
    CommandCenter,
} from '@/components/navigation/CommandCenter';
import {
    LanguageSwitcher,
} from '@/components/navigation/LanguageSwitcher';
import {
    MessageBell,
} from '@/components/navigation/MessageBell';
import {
    NotificationBell,
} from '@/components/navigation/NotificationBell';
import {
    WorkspaceSwitcher,
} from '@/components/navigation/WorkspaceSwitcher';
import {
    t,
    useLocale,
} from '@/lib/i18n';
import {
    toggleFavorite,
    useWorkspaceRecords,
} from '@/lib/workspaceRecords';
import type {
    AppPageProps,
} from '@/types/app';
import {
    router,
    usePage,
} from '@inertiajs/react';

type ContextBarProps = {
    onOpenNavigation: () => void;
};

/**
 * Render global workspace, language, messages, notifications and account
 * controls.
 *
 * Messaging lives globally in the Context Bar rather than being coupled to the
 * employee-management page because Team Space is an Organization-wide surface.
 */
export function ContextBar({
    onOpenNavigation,
}: ContextBarProps) {
    const locale =
        useLocale();
    const [guideOpen, setGuideOpen] = useState(false);
    const page =
        usePage<AppPageProps>();
    const organizationId =
        page.props.workspace
            .activeOrganization
            ?.id
        ?? null;
    const {
        favorites,
    } =
        useWorkspaceRecords(
            organizationId,
        );

    const pathname =
        page.url.split(
            '?',
        )[0];

    const pageLabels:
        Record<
            string,
            [string, string]
        > = {
        '/app': [
            'لوحة التحكم',
            'Dashboard',
        ],
        '/app/finance': [
            'المالية',
            'Finance',
        ],
        '/app/invoices': [
            'فواتير البيع',
            'Sales invoices',
        ],
        '/app/invoices/purchases': [
            'فواتير الشراء',
            'Purchase invoices',
        ],
        '/app/payments': [
            'المدفوعات',
            'Payments',
        ],
        '/app/receipts': [
            'المقبوضات',
            'Receipts',
        ],
        '/app/parties': [
            'العملاء والموردون',
            'Parties',
        ],
        '/app/products': [
            'المنتجات والخدمات',
            'Products & services',
        ],
        '/app/staff/directory': [
            'دليل الموظفين',
            'Employee directory',
        ],
        '/app/task-management': [
            'إدارة المهام',
            'Task management',
        ],
        '/app/settings': [
            'الإعدادات',
            'Settings',
        ],
        '/app/reports': [
            'التقارير',
            'Reports',
        ],
        '/app/reports/ar-aging': [
            'أعمار الذمم المدينة',
            'A/R aging',
        ],
        '/app/reports/ap-aging': [
            'أعمار الذمم الدائنة',
            'A/P aging',
        ],
        '/app/quick-entry': [
            'الإدخال السريع',
            'Quick entry',
        ],
        '/app/finance/offsets': [
            'مقاصة العميل والمورد',
            'Customer-supplier offsets',
        ],
        '/app/finance/unallocated': [
            'دفعات غير مخصصة',
            'Unallocated payments',
        ],
        '/app/finance/collections': [
            'لوحة التحصيل',
            'Collections dashboard',
        ],
        '/app/parties/payment-promises': [
            'وعود الدفع',
            'Payment promises',
        ],
        '/app/crm/pipeline': [
            'مسار المبيعات',
            'Sales pipeline',
        ],
        '/app/sales/quotations': [
            'عروض الأسعار',
            'Quotations',
        ],
        '/app/sales/proforma': [
            'الفواتير المبدئية',
            'Proforma invoices',
        ],
        '/app/sales/orders': [
            'أوامر البيع',
            'Sales orders',
        ],
        '/app/purchases/tenders': [
            'المناقصات وطلبات العروض',
            'Tenders & RFx',
        ],
        '/app/purchases/orders': [
            'أوامر الشراء',
            'Purchase orders',
        ],
        '/app/sales/backorders': [
            'الطلبات المؤجلة',
            'Backorders',
        ],
        '/app/returns': [
            'المرتجعات',
            'Returns / RMA',
        ],
        '/app/products/warranties': [
            'الضمانات',
            'Warranties',
        ],
        '/app/inventory/serials': [
            'الأرقام التسلسلية',
            'Serial numbers',
        ],
        '/app/inventory/batches': [
            'الدفعات والتشغيلات',
            'Batches / lots',
        ],
        '/app/inventory/expiry': [
            'تنبيهات انتهاء الصلاحية',
            'Expiry date tracking',
        ],
        '/app/purchases/landed-costs': [
            'تكلفة الاستيراد والتوريد',
            'Landed cost',
        ],
        '/app/finance/exchange-rates': [
            'سجل أسعار الصرف',
            'Exchange rate history',
        ],
        '/app/finance/budgets': [
            'الميزانية مقابل الفعلي',
            'Budget vs actual',
        ],
        '/app/departments/spending-limits': [
            'سقوف صرف الأقسام',
            'Department spending limits',
        ],
        '/app/staff/expense-claims': [
            'مطالبات المصاريف',
            'Expense claims',
        ],
        '/app/finance/petty-cash': [
            'صناديق النثريات',
            'Petty cash',
        ],
        '/app/finance/recurring-expenses': [
            'المصاريف المتكررة',
            'Recurring expenses',
        ],
        '/app/parties/contracts': [
            'إدارة العقود',
            'Contract management',
        ],
        '/app/documents/expiry': [
            'انتهاء الوثائق',
            'Document expiry',
        ],
        '/app/data-quality': [
            'مركز جودة البيانات',
            'Data quality center',
        ],
        '/app/audit': [
            'مركز التدقيق',
            'Audit center',
        ],
        '/app/audit/bulk-actions': [
            'سجل العمليات الجماعية',
            'Bulk action history',
        ],
        '/app/admin/restore': [
            'مركز الاسترجاع',
            'Restore center',
        ],
        '/app/reports/builder': [
            'منشئ التقارير',
            'Report Builder',
        ],
        '/app/reports/scheduled': [
            'التقارير المجدولة',
            'Scheduled reports',
        ],
        '/app/settings/notifications': [
            'إعدادات الإشعارات',
            'Notification settings',
        ],
        '/app/marketplace': [
            'متجر الأدوات',
            'Tools marketplace',
        ],
        '/app/settings/customization': [
            'تخصيص النظام',
            'Workspace customization',
        ],
    };

    const pageLabel =
        (
            pageLabels[
                pathname
            ]?.[
                locale ===
                    'ar'
                    ? 0
                    : 1
            ]
            ?? (
                typeof document !==
                    'undefined'
                    ? document.title
                        .replace(
                            /\s*[|·-]\s*AccoNova.*$/i,
                            '',
                        )
                    : pathname
            )
        )
        || pathname;

    const pageFavoriteKey =
        'page:'
        + pathname;
    const pagePinned =
        favorites.some(
            item =>
                item.key ===
                    pageFavoriteKey,
        );

    return (
        <header className="ac-app-header sticky top-0 z-40 border-b border-[var(--ac-line)] bg-[var(--ac-chrome)]">
            <div className="mx-auto flex min-h-14 w-full max-w-[1760px] min-w-0 flex-wrap items-center gap-x-2 gap-y-2 px-3 py-2 sm:min-h-16 sm:gap-3 sm:px-5 lg:px-8">
                <button
                    type="button"
                    aria-label={t(
                        'ui.open_navigation',
                    )}
                    onClick={
                        onOpenNavigation
                    }
                    className="flex size-9 shrink-0 items-center justify-center rounded-[13px] border border-[var(--ac-line)] bg-[var(--ac-surface)] text-[var(--ac-text-soft)] shadow-[var(--ac-shadow-soft)] transition duration-200 hover:-translate-y-px hover:border-[var(--ac-line-strong)] hover:text-[var(--ac-text)] active:translate-y-0 active:scale-95 motion-reduce:transform-none md:hidden"
                >
                    <Menu
                        size={
                            17
                        }
                    />
                </button>

                {pathname !== '/app' && (
                    <button
                        type="button"
                        aria-label={
                            locale === 'ar'
                                ? 'العودة إلى الصفحة السابقة'
                                : 'Go back to the previous page'
                        }
                        title={
                            locale === 'ar'
                                ? 'رجوع'
                                : 'Back'
                        }
                        onClick={() => {
                            if (window.history.length > 1) {
                                window.history.back();
                                return;
                            }

                            router.visit('/app');
                        }}
                        className="flex size-9 shrink-0 items-center justify-center rounded-[13px] border border-[var(--ac-line)] bg-[var(--ac-surface)] text-[var(--ac-text-soft)] shadow-[var(--ac-shadow-soft)] transition duration-200 hover:-translate-y-px hover:border-[var(--ac-line-strong)] hover:text-[var(--ac-text)] active:translate-y-0 active:scale-95 motion-reduce:transform-none sm:size-10"
                    >
                        {locale === 'ar'
                            ? <ChevronRight size={17} />
                            : <ChevronLeft size={17} />}
                    </button>
                )}

                <div className="min-w-[180px] flex-1 basis-0">
                    <WorkspaceSwitcher />
                </div>

                <div className="flex w-full min-w-0 items-center justify-between gap-1 sm:w-auto sm:shrink-0 sm:justify-start sm:gap-2">
                    <CommandCenter />

                    <button
                        type="button"
                        aria-pressed={
                            pagePinned
                        }
                        aria-label={
                            pagePinned
                                ? (
                                    locale === 'ar'
                                        ? 'إزالة الصفحة من المفضلة'
                                        : 'Unpin this page'
                                )
                                : (
                                    locale === 'ar'
                                        ? 'تثبيت الصفحة في المفضلة'
                                        : 'Pin this page'
                                )
                        }
                        title={
                            pagePinned
                                ? (
                                    locale === 'ar'
                                        ? 'إزالة من المفضلة'
                                        : 'Unpin page'
                                )
                                : (
                                    locale === 'ar'
                                        ? 'تثبيت الصفحة'
                                        : 'Pin page'
                                )
                        }
                        onClick={() =>
                            toggleFavorite(
                                organizationId,
                                {
                                    key:
                                        pageFavoriteKey,
                                    kind:
                                        'page',
                                    label:
                                        pageLabel,
                                    detail:
                                        pathname,
                                    href:
                                        page.url,
                                },
                            )
                        }
                        className={[
                            'hidden size-9 shrink-0 items-center justify-center rounded-[13px] border transition sm:flex sm:size-10',
                            pagePinned
                                ? 'border-amber-400/50 bg-[var(--ac-surface-soft)] text-amber-500'
                                : 'border-[var(--ac-line)] bg-[var(--ac-surface)] text-[var(--ac-text-muted)] hover:bg-[var(--ac-surface-soft)]',
                        ].join(' ')}
                    >
                        <Star
                            size={15}
                            fill={
                                pagePinned
                                    ? 'currentColor'
                                    : 'none'
                            }
                        />
                    </button>

                    <div className="hidden sm:block">
                        <AiToggleButton />
                    </div>

                    <button
                        type="button"
                        aria-label={locale === 'ar' ? 'مساعدة: كيف أستخدم هذه الصفحة' : 'Help: how to use this page'}
                        title={locale === 'ar' ? 'مساعدة' : 'Help'}
                        onClick={() => setGuideOpen(true)}
                        className="flex size-9 shrink-0 items-center justify-center rounded-[13px] border border-[var(--ac-line)] bg-[var(--ac-surface)] text-[var(--ac-text-muted)] transition hover:bg-[var(--ac-surface-soft)] sm:size-10"
                    >
                        <CircleHelp size={16} />
                    </button>

                    <GuidePanel
                        open={guideOpen}
                        onClose={() => setGuideOpen(false)}
                        pathname={pathname}
                    />

                    <LanguageSwitcher />

                    <NotificationBell />

                    <MessageBell />

                    <AccountMenu />
                </div>
            </div>
        </header>
    );
}