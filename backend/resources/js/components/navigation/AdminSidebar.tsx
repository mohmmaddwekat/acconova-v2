import { Link, usePage } from '@inertiajs/react';
import {
    Banknote,
    Bell,
    Tag,
    Briefcase,
    Building2,
    CreditCard,
    FileSearch,
    Gauge,
    Globe2,
    KeyRound,
    LayoutDashboard,
    LogOut,
    Mail,
    Monitor,
    Moon,
    RotateCcw,
    Settings,
    ShieldCheck,
    Store,
    Sun,
    Users,
    WalletCards,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { setLocale } from '@/lib/locale';
import {
    applySavedTheme,
    persistThemePreference,
    type ProfilePreferences,
} from '@/lib/profilePreferences';

type Theme = ProfilePreferences['theme'];

const nextTheme: Record<Theme, Theme> = {
    light: 'dark',
    dark: 'system',
    system: 'light',
};

/**
 * One sidebar for every platform-admin screen, so each page of the control
 * center is reachable from the same place and follows the chosen theme.
 */
export function AdminSidebar({
    active,
    adminEmail,
    badges = {},
}: {
    active: string;
    adminEmail?: string;
    badges?: Record<string, number>;
}) {
    const sharedEmail = usePage<{ auth?: { user?: { email?: string } | null } }>().props.auth?.user?.email ?? '';
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [logoutBusy, setLogoutBusy] = useState(false);
    const [theme, setTheme] = useState<Theme>('light');

    useEffect(() => {
        setTheme(applySavedTheme());
    }, []);

    async function logout(): Promise<void> {
        if (logoutBusy) {
            return;
        }

        setLogoutBusy(true);

        try {
            await apiRequest('/api/auth/logout', { method: 'POST' });
            window.location.assign('/');
        } finally {
            setLogoutBusy(false);
        }
    }

    function cycleTheme(): void {
        const next = nextTheme[theme];

        setTheme(next);
        persistThemePreference(next);
    }

    const allowed = usePage<{ platformAccess?: string[] | null }>().props.platformAccess ?? null;
    const groups: Array<{ title: string; items: Array<[string, string, string, typeof Settings, boolean?]> }> = [
        {
            title: text('المنصة', 'Platform'),
            items: [
                ['overview', '/admin', text('نظرة عامة', 'Overview'), LayoutDashboard],
                ['notifications', '/admin/notifications', text('الإشعارات والنشاط', 'Notifications & activity'), Bell],
                ['organizations', '/admin/organizations', text('المؤسسات', 'Organizations'), Building2],
                ['users', '/admin/users', text('المستخدمون', 'Users'), Users],
            ],
        },
        {
            title: text('الفوترة', 'Billing'),
            items: [
                ['subscriptions', '/admin/subscriptions', text('الاشتراكات', 'Subscriptions'), CreditCard],
                ['plans', '/admin/plans', text('الباقات والسعات', 'Plans & capacity'), WalletCards],
                ['manual-payments', '/admin/manual-payments', text('الدفعات اليدوية', 'Manual payments'), Banknote],
                ['promotions', '/admin/promotions', text('العروض وأكواد الخصم', 'Offers & promo codes'), Tag],
                ['tools', '/admin/marketplace', text('متجر الأدوات', 'Tools marketplace'), Store],
            ],
        },
        {
            title: text('الشركة', 'Company'),
            items: [
                ['team', '/admin/team', text('فريق الشركة', 'Company team'), Briefcase],
            ],
        },
        {
            title: text('الموقع', 'Website'),
            items: [
                ['website', '/admin/website', text('الموقع والصفحات', 'Website & pages'), Globe2],
                ['seo', '/admin/seo', text('SEO وظهور AI', 'SEO & AI discovery'), FileSearch],
                ['contacts', '/admin/contacts', text('صندوق التواصل', 'Contact inbox'), Mail],
            ],
        },
        {
            title: text('النظام', 'System'),
            items: [
                ['system', '/admin/system', text('صحة النظام', 'System health'), Gauge],
                ['admins', '/admin/admins', text('مسؤولو المنصة', 'Platform admins'), ShieldCheck],
                ['features', '/admin/features', text('المزايا والصلاحيات', 'Features & permissions'), KeyRound],
                ['restore', '/admin/restore', text('مركز الاستعادة', 'Restore center'), RotateCcw],
                ['settings', '/admin/settings', text('إعدادات المنصة', 'Platform settings'), Settings],
            ],
        },
    ];

    const ThemeIcon = theme === 'dark' ? Moon : theme === 'system' ? Monitor : Sun;
    const themeLabel = theme === 'dark'
        ? text('المظهر: داكن', 'Theme: Dark')
        : theme === 'system'
            ? text('المظهر: حسب الجهاز', 'Theme: System')
            : text('المظهر: فاتح', 'Theme: Light');

    return (
        <aside className="border-e border-slate-200 bg-[#162235] text-white dark:border-slate-800">
            <div className="sticky top-0 flex max-h-screen min-h-screen flex-col overflow-y-auto p-4">
                <Link href="/admin" className="flex items-center gap-3 rounded-xl px-3 py-3">
                    <span className="grid size-10 place-items-center rounded-xl bg-sky-500 font-black">A</span>
                    <div>
                        <strong className="block">AccoNova</strong>
                        <span className="text-[11px] text-slate-300">Platform Admin</span>
                    </div>
                </Link>

                <nav className="mt-4 space-y-4">
                    {groups.map(group => ({ ...group, items: group.items.filter(([key]) => allowed === null || key === 'notifications' || allowed.includes(key)) })).filter(group => group.items.length > 0).map(group => (
                        <div key={group.title}>
                            <p className="px-3 pb-1 text-[10px] font-bold uppercase tracking-[0.14em] text-slate-400">{group.title}</p>
                            <div className="space-y-0.5">
                                {group.items.map(([key, href, label, Icon, external]) => {
                                    const className = [
                                        'flex items-center gap-3 rounded-xl px-3 py-2 text-sm transition',
                                        active === key
                                            ? 'bg-sky-500 font-bold text-white shadow-lg shadow-sky-950/20'
                                            : 'text-slate-300 hover:bg-white/10 hover:text-white',
                                    ].join(' ');

                                    const badge = badges[key] ?? 0;
                                    const content = (
                                        <>
                                            <Icon size={16} />
                                            <span className="min-w-0 flex-1 truncate">{label}</span>
                                            {badge > 0 && (
                                                <span className="min-w-5 rounded-full bg-rose-500 px-1.5 text-center text-[10px] font-black leading-5 text-white">
                                                    {badge > 99 ? '99+' : badge}
                                                </span>
                                            )}
                                        </>
                                    );

                                    return external
                                        ? (
                                            <a key={key} href={href} className={className}>
                                                {content}
                                            </a>
                                        )
                                        : (
                                            <Link key={key} href={href} className={className}>
                                                {content}
                                            </Link>
                                        );
                                })}
                            </div>
                        </div>
                    ))}
                </nav>

                <div className="mt-auto space-y-2 border-t border-white/10 pt-4">
                    <p className="truncate px-3 text-[11px] text-slate-400">{adminEmail ?? sharedEmail}</p>

                    <button
                        type="button"
                        onClick={cycleTheme}
                        className="flex w-full items-center gap-2 rounded-xl border border-white/15 px-3 py-2 text-start text-xs text-slate-200 hover:bg-white/10"
                    >
                        <ThemeIcon size={14} />
                        {themeLabel}
                    </button>

                    <button
                        type="button"
                        onClick={() => setLocale(ar ? 'en' : 'ar')}
                        className="w-full rounded-xl border border-white/15 px-3 py-2 text-start text-xs text-slate-200 hover:bg-white/10"
                    >
                        {ar ? 'English' : 'العربية'}
                    </button>

                    <button
                        type="button"
                        onClick={() => void logout()}
                        disabled={logoutBusy}
                        className="flex w-full items-center gap-2 rounded-xl border border-white/15 px-3 py-2 text-xs text-slate-200 hover:bg-white/10 disabled:opacity-50"
                    >
                        <LogOut size={14} />
                        {text('تسجيل الخروج', 'Sign out')}
                    </button>
                </div>
            </div>
        </aside>
    );
}
