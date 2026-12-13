import { ManualPaymentRequestLauncher } from '@/components/billing/ManualPaymentRequestLauncher';
import { SerialNumberBuilder } from '@/components/settings/SerialNumberBuilder';
import { BackupPanel } from '@/components/settings/BackupPanel';
import { BillingPanel } from '@/components/settings/BillingPanel';
import { SecurityPanel } from '@/components/settings/SecurityPanel';
import { McpHubPanel } from '@/pages/Mcp/Index';
import { SETTINGS_ACTIVE_EVENT, SETTINGS_GOTO_EVENT, settingsSectionList } from '@/lib/settingsSections';
import { RolesPanel } from '@/pages/Roles';
import { CustomizationPanel } from '@/pages/Settings/Customization';
import { NotificationRulesPanel } from '@/components/settings/NotificationRulesPanel';
import { AppShell } from '@/layouts/AppShell';
import {
    deviceEnabled,
    deviceKey,
    deviceSupported,
    showDeviceNotification,
} from '@/lib/deviceNotifications';
import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import {
    applyProfilePreferences,
    defaultProfilePreferences,
    type ProfilePreferences,
} from '@/lib/profilePreferences';
import type { AppPageProps } from '@/types/app';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    Banknote,
    Bell,
    Building2,
    CalendarDays,
    Check,
    CheckCircle2,
    CreditCard,
    Eye,
    FileSpreadsheet,
    FlaskConical,
    FileText,
    ChevronLeft,
    Globe2,
    Hash,
    Grid2X2,
    Image,
    Link2,
    LockKeyhole,
    Mail,
    Palette,
    Percent,
    Printer,
    ReceiptText,
    Settings2,
    ShieldCheck,
    ShoppingCart,
    Trash2,
    Upload,
    UserPlus,
    UsersRound,
    WalletCards,
    type LucideIcon,
    Network,
} from 'lucide-react';
import {
    useEffect,
    useMemo,
    useRef,
    useState,
    type ReactNode,
} from 'react';
import { Select } from '@/components/ui/Select';

type BankAccount = {
    id: string;
    bank_name: string;
    account_name: string | null;
    iban: string | null;
    account_number: string | null;
    is_primary: boolean;
};

type WorkspaceSettings = {
    name: string;
    currency: string;
    reminder_days: number;
    can_manage: boolean;
    legal_name: string;
    trade_name: string;
    support_email: string;
    phone: string;
    commercial_registration: string;
    vat_number: string;
    licensed_operator_number: string;
    website: string;
    country: string;
    city: string;
    address: string;
    invoice_footer: string;
    logo_url: string | null;
    fiscal_year_start_month: number;
    decimal_places: number;
    rounding_method: 'normal' | 'up' | 'down';
    default_tax_rate: string;
    tax_inclusive: boolean;
    cost_method: 'moving_average' | 'fifo';
    include_extra_costs: boolean;
    include_shipping_cost: boolean;
    approval_invoice_threshold: string;
    approval_discount_percent: string;
    approval_payment_threshold: string;
    inventory_reorder_lead_days: number;
    inventory_safety_days: number;
    staff_working_days_per_month: number;
    absent_deduction_per_day: string;
    payment_methods: string[];
    validate_check_date: boolean;
    post_dated_checks_pending: boolean;
    bank_accounts: BankAccount[];
    currency_rates: { code: string; rate: string; updated_at: string | null; manual?: boolean }[];
    currency_rates_auto: boolean;
    currency_rates_checked_at: string | null;
    invoice_template: 'professional' | 'classic' | 'modern' | 'simple';
    purchase_template: 'professional' | 'classic' | 'modern' | 'simple';
    receipt_template: 'professional' | 'classic' | 'modern' | 'simple';
    invoice_accent_color: string;
    print_paper_size: 'a4' | 'letter';
    print_margins: 'normal' | 'compact';
    logo_position: 'start' | 'center' | 'end';
    show_invoice_logo: boolean;
    show_invoice_contact: boolean;
    show_invoice_tax_number: boolean;
    show_invoice_notes: boolean;
    show_invoice_qr: boolean;
    invoice_columns: string[];
    invoice_prefix: string;
    purchase_prefix: string;
    receipt_prefix: string;
    payment_prefix: string;
    invoice_number_pattern: string;
    purchase_number_pattern: string;
    receipt_number_pattern: string;
    payment_number_pattern: string;
    invoice_start_number: number;
    purchase_start_number: number;
};

type SettingsSection =
    | 'general'
    | 'organization'
    | 'finance'
    | 'payments'
    | 'invoices'
    | 'users'
    | 'language'
    | 'notifications'
    | 'integrations'
    | 'security'
    | 'backup'
    | 'billing'
    | 'appearance';

type NavItem = {
    key: SettingsSection;
    label: string;
    icon: LucideIcon;
};

const panel =
    'rounded-[18px] border border-[var(--acs-line)] bg-[var(--acs-surface)] shadow-[0_10px_28px_rgba(30,75,140,.045)]';

const RATE_CURRENCIES = ['USD','EUR','JOD','ILS','SAR','AED','EGP','GBP','KWD','QAR','BHD','OMR','TRY','CAD','AUD','CHF','CNY','JPY','INR','IQD','LBP','MAD','TND','DZD','LYD','YER','SDG','PKR','MYR','IDR','SEK','NOK','DKK','ZAR','BRL'];

const input =
    'mt-2 min-h-11 w-full rounded-[11px] border border-[var(--acs-line)] bg-[var(--acs-control)] px-3.5 text-sm text-[var(--acs-text)] outline-none transition placeholder:text-[var(--acs-text-muted)] focus:border-[var(--acs-accent)] focus:ring-2 focus:ring-[#2f7df4]/10 disabled:cursor-not-allowed disabled:border-[var(--acs-line)] disabled:bg-[var(--acs-surface-soft)] disabled:text-[var(--acs-text-muted)] disabled:opacity-60';

const secondaryButton =
    'inline-flex min-h-10 items-center justify-center gap-2 rounded-[10px] border border-[var(--acs-line-strong)] bg-[var(--acs-control)] px-4 text-xs font-semibold text-[var(--acs-accent)] transition hover:bg-[var(--acs-control-hover)] disabled:cursor-not-allowed disabled:opacity-45';

const primaryButton =
    'inline-flex min-h-10 items-center justify-center gap-2 rounded-[10px] bg-[var(--acs-accent)] px-5 text-xs font-semibold text-white shadow-[0_8px_18px_rgba(20,104,234,.2)] transition hover:bg-[var(--acs-accent-hover)] disabled:cursor-not-allowed disabled:opacity-45';

function previewNumberPattern(
    pattern: string,
    prefix: string,
    sequence: number,
): string {
    const now = new Date();
    const year = String(
        now.getFullYear(),
    );
    const month = String(
        now.getMonth() + 1,
    ).padStart(2, '0');
    const day = String(
        now.getDate(),
    ).padStart(2, '0');

    return pattern
        .replaceAll('{PREFIX}', prefix)
        .replaceAll('{YYYY}', year)
        .replaceAll('{YY}', year.slice(-2))
        .replaceAll('{MM}', month)
        .replaceAll('{DD}', day)
        .replace(
            /\{SEQ:(\d{1,2})\}/g,
            (_, width: string) =>
                String(sequence).padStart(
                    Math.min(
                        12,
                        Math.max(
                            1,
                            Number(width),
                        ),
                    ),
                    '0',
                ),
        )
        .replaceAll(
            '{SEQ}',
            String(sequence),
        );
}

function errorText(error: unknown, fallback: string): string {
    if (error instanceof ApiError) {
        return [
            error.message,
            ...Object.values(error.errors).flat(),
        ].filter(Boolean).join(' ');
    }

    return error instanceof Error ? error.message : fallback;
}

function SettingsCard({
    title,
    description,
    icon: Icon,
    children,
}: {
    title: string;
    description?: string;
    icon: LucideIcon;
    children: ReactNode;
}) {
    return (
        <section className={panel}>
            <div className="border-b border-[var(--acs-line-soft)] px-5 py-4">
                <h2 className="flex items-center gap-2 text-sm font-bold text-[var(--acs-text)]">
                    <Icon size={17} className="text-[var(--acs-accent)]" />
                    {title}
                </h2>
                {description && (
                    <p className="mt-1 text-[10px] leading-5 text-[var(--acs-text-muted)]">
                        {description}
                    </p>
                )}
            </div>
            <div className="p-4 sm:p-5">{children}</div>
        </section>
    );
}

function Toggle({
    checked,
    onChange,
    disabled = false,
}: {
    checked: boolean;
    onChange: () => void;
    disabled?: boolean;
}) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            disabled={disabled}
            onClick={onChange}
            className={[
                'relative h-6 w-11 shrink-0 rounded-full transition disabled:opacity-40',
                checked ? 'bg-[var(--acs-accent)]' : 'bg-[var(--acs-toggle-off)]',
            ].join(' ')}
        >
            <span
                className={[
                    'absolute top-1 size-4 rounded-full bg-white shadow-sm transition',
                    checked ? 'start-6' : 'start-1',
                ].join(' ')}
            />
        </button>
    );
}

function Checkbox({
    checked,
    onChange,
    label,
}: {
    checked: boolean;
    onChange: () => void;
    label: string;
}) {
    return (
        <button
            type="button"
            role="checkbox"
            aria-checked={checked}
            aria-label={label}
            onClick={onChange}
            className={[
                'flex size-5 shrink-0 items-center justify-center rounded-[6px] border text-[11px] font-black transition',
                checked
                    ? 'border-[var(--acs-accent)] bg-[var(--acs-accent)] text-white shadow-[0_0_0_2px_var(--acs-accent-soft)]'
                    : 'border-[var(--acs-line-strong)] bg-[var(--acs-control)] text-transparent hover:border-[var(--acs-accent)]',
            ].join(' ')}
        >
            ✓
        </button>
    );
}

function SettingRow({
    label,
    description,
    checked,
    onChange,
    disabled = false,
}: {
    label: string;
    description?: string;
    checked: boolean;
    onChange: () => void;
    disabled?: boolean;
}) {
    return (
        <div className="flex items-center justify-between gap-4 border-b border-[var(--acs-line-soft)] py-3 last:border-b-0">
            <div>
                <p className="text-xs font-semibold text-[var(--acs-text)]">{label}</p>
                {description && (
                    <p className="mt-1 text-[10px] leading-5 text-[var(--acs-text-muted)]">
                        {description}
                    </p>
                )}
            </div>
            <Toggle checked={checked} onChange={onChange} disabled={disabled} />
        </div>
    );
}

function SectionLink({
    href,
    icon: Icon,
    title,
    description,
}: {
    href: string;
    icon: LucideIcon;
    title: string;
    description: string;
}) {
    return (
        <Link
            href={href}
            className="flex items-center gap-4 rounded-[14px] border border-[var(--acs-line)] bg-[var(--acs-surface)] p-4 transition hover:border-[var(--acs-line-strong)] hover:bg-[var(--acs-bg)]"
        >
            <span className="flex size-11 shrink-0 items-center justify-center rounded-[13px] bg-[var(--acs-surface-strong)] text-[var(--acs-accent)]">
                <Icon size={19} />
            </span>
            <span className="min-w-0">
                <strong className="block text-xs text-[var(--acs-text)]">{title}</strong>
                <span className="mt-1 block text-[10px] leading-5 text-[var(--acs-text-muted)]">
                    {description}
                </span>
            </span>
        </Link>
    );
}

export default function Settings() {
    const { workspace } = usePage<AppPageProps>().props;

    return (
        <SettingsWorkspace
            key={workspace.activeOrganization?.id ?? 'none'}
        />
    );
}

function SettingsWorkspace() {
    const locale = useLocale();
    const ar = locale === 'ar';
    const text = (arabic: string, english: string): string =>
        ar ? arabic : english;

    const { auth, workspace } = usePage<AppPageProps>().props;
    const activeOrganization = workspace.activeOrganization;
    const canAdminMcp = ['owner', 'admin'].includes(activeOrganization?.role ?? '');

    const navItems: NavItem[] = useMemo(
        () => settingsSectionList(ar),
        [ar],
    );

    const [section, setSection] = useState<SettingsSection>(() => {
        if (typeof window === 'undefined') {
            return 'general';
        }

        const requested = new URLSearchParams(
            window.location.search,
        ).get('section');

        return navItems.some(item => item.key === requested)
            ? requested as SettingsSection
            : 'general';
    });
    /* Keep the open tab in the address so a refresh (or a shared link) returns to the same tab. */
    useEffect(() => {
        const url = new URL(window.location.href);

        if (url.searchParams.get('section') === section) {
            return;
        }

        url.searchParams.set('section', section);
        window.history.replaceState(window.history.state, '', url);
    }, [section]);

    useEffect(() => {
        window.dispatchEvent(new CustomEvent(SETTINGS_ACTIVE_EVENT, { detail: section }));
    }, [section]);

    useEffect(() => {
        const onGoto = (event: Event) => {
            const requested = (event as CustomEvent<string>).detail;

            if (navItems.some(item => item.key === requested)) {
                setSection(requested as SettingsSection);
                window.scrollTo({ top: 0 });
            document.querySelector('[scroll-region]')?.scrollTo({ top: 0 });
            }
        };

        window.addEventListener(SETTINGS_GOTO_EVENT, onGoto);

        return () => window.removeEventListener(SETTINGS_GOTO_EVENT, onGoto);
    }, [navItems]);

    const [settings, setSettings] = useState<WorkspaceSettings | null>(null);
    const [profilePreferences, setProfilePreferences] =
        useState<ProfilePreferences>(defaultProfilePreferences());
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const autoSaveTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const autoSavePatchRef = useRef<Partial<WorkspaceSettings>>({});
    const autoSaveInFlightRef = useRef(false);
    const [error, setError] = useState('');
    const [message, setMessage] = useState('');
    const [addingBank, setAddingBank] = useState(false);
    const [bankName, setBankName] = useState('');
    const [bankAccountName, setBankAccountName] = useState('');
    const [bankIban, setBankIban] = useState('');
    const [bankNumber, setBankNumber] = useState('');
    const [logoUploading, setLogoUploading] = useState(false);

    const deviceStorageKey = deviceKey(
        auth.user?.id ?? 0,
        activeOrganization?.id ?? 0,
    );
    const [deviceNotifications, setDeviceNotifications] =
        useState(() => deviceEnabled(deviceStorageKey));

    useEffect(() => {
        const controller = new AbortController();

        setLoading(true);
        setError('');

        Promise.all([
            apiRequest<WorkspaceSettings>(
                '/api/workspace-settings',
                { signal: controller.signal },
            ),
            apiRequest<{ settings: Partial<ProfilePreferences> | null }>(
                '/api/profile/preferences',
                { signal: controller.signal },
            ),
        ])
            .then(([workspaceSettings, profileData]) => {
                if (controller.signal.aborted) return;

                setSettings(workspaceSettings);

                const nextProfile = {
                    ...defaultProfilePreferences(),
                    ...profileData.settings,
                };

                setProfilePreferences(nextProfile);
                applyProfilePreferences(nextProfile);
            })
            .catch((failure) => {
                if (!controller.signal.aborted) {
                    setError(
                        errorText(
                            failure,
                            text('تعذر تحميل الإعدادات.', 'Could not load settings.'),
                        ),
                    );
                }
            })
            .finally(() => {
                if (!controller.signal.aborted) {
                    setLoading(false);
                }
            });

        return () => controller.abort();
    }, [activeOrganization?.id]);

    function scheduleWorkspaceAutosave(delay = 700): void {
        if (autoSaveTimerRef.current) {
            clearTimeout(autoSaveTimerRef.current);
        }

        setSaving(true);
        setMessage(
            text(
                'جارٍ الحفظ تلقائياً...',
                'Saving automatically...',
            ),
        );

        autoSaveTimerRef.current = setTimeout(() => {
            void flushWorkspaceAutosave();
        }, delay);
    }

    async function flushWorkspaceAutosave(): Promise<void> {
        if (autoSaveInFlightRef.current) {
            scheduleWorkspaceAutosave(250);
            return;
        }

        const patch = autoSavePatchRef.current;

        if (Object.keys(patch).length === 0) {
            setSaving(false);
            return;
        }

        autoSavePatchRef.current = {};
        autoSaveTimerRef.current = null;
        autoSaveInFlightRef.current = true;
        setError('');

        const payload: Partial<WorkspaceSettings> = {
            ...patch,
        };

        if (typeof payload.currency === 'string') {
            payload.currency = payload.currency.trim().toUpperCase();
        }

        try {
            const saved = await apiRequest<WorkspaceSettings>(
                '/api/workspace-settings',
                {
                    method: 'PATCH',
                    body: JSON.stringify(payload),
                },
            );

            setSettings(current => {
                if (!current) {
                    return saved;
                }

                return {
                    ...saved,
                    ...autoSavePatchRef.current,
                };
            });

            if (Object.prototype.hasOwnProperty.call(payload, 'decimal_places')) {
                document.documentElement.dataset.acFinanceDecimals =
                    String(saved.decimal_places);
            }

            setMessage(
                text(
                    'تم الحفظ تلقائياً.',
                    'Saved automatically.',
                ),
            );
        } catch (failure) {
            setMessage('');
            setError(
                errorText(
                    failure,
                    text(
                        'تعذر الحفظ التلقائي. صحح القيمة وسيعاد الحفظ تلقائياً عند التعديل التالي.',
                        'Auto-save failed. Correct the value and it will save automatically on the next change.',
                    ),
                ),
            );
        } finally {
            autoSaveInFlightRef.current = false;

            if (Object.keys(autoSavePatchRef.current).length > 0) {
                scheduleWorkspaceAutosave(500);
            } else {
                setSaving(false);
            }
        }
    }

    function updateSetting<K extends keyof WorkspaceSettings>(
        key: K,
        value: WorkspaceSettings[K],
    ): void {
        setSettings(current =>
            current
                ? { ...current, [key]: value }
                : current,
        );

        autoSavePatchRef.current = {
            ...autoSavePatchRef.current,
            [key]: value,
        };

        setError('');
        scheduleWorkspaceAutosave();
    }

    function toggleArrayValue(
        key: 'payment_methods' | 'invoice_columns',
        value: string,
    ): void {
        if (!settings) return;

        const current = settings[key];
        const exists = current.includes(value);
        const next = exists
            ? current.filter(item => item !== value)
            : [...current, value];

        if (next.length === 0) {
            return;
        }

        updateSetting(key, next);
    }

    function addBankAccount(): void {
        if (!settings || !bankName.trim()) {
            return;
        }

        const nextAccount: BankAccount = {
            id:
                typeof crypto !== 'undefined' && 'randomUUID' in crypto
                    ? crypto.randomUUID()
                    : 'bank-' + Date.now(),
            bank_name: bankName.trim(),
            account_name: bankAccountName.trim() || null,
            iban: bankIban.trim() || null,
            account_number: bankNumber.trim() || null,
            is_primary: settings.bank_accounts.length === 0,
        };

        updateSetting(
            'bank_accounts',
            [...settings.bank_accounts, nextAccount],
        );

        setBankName('');
        setBankAccountName('');
        setBankIban('');
        setBankNumber('');
        setAddingBank(false);
    }

    function removeBankAccount(id: string): void {
        if (!settings) return;

        const remaining = settings.bank_accounts.filter(item => item.id !== id);

        if (remaining.length && !remaining.some(item => item.is_primary)) {
            remaining[0] = { ...remaining[0], is_primary: true };
        }

        updateSetting('bank_accounts', remaining);
    }

    function makePrimaryBank(id: string): void {
        if (!settings) return;

        updateSetting(
            'bank_accounts',
            settings.bank_accounts.map(item => ({
                ...item,
                is_primary: item.id === id,
            })),
        );
    }

    async function uploadLogo(file: File | null): Promise<void> {
        if (!file || logoUploading) {
            return;
        }

        const form = new FormData();
        form.append('logo', file);

        setLogoUploading(true);
        setError('');

        try {
            const response = await apiRequest<{ logo_url: string }>(
                '/api/workspace-settings/logo',
                {
                    method: 'POST',
                    body: form,
                },
            );

            setSettings(current =>
                current
                    ? { ...current, logo_url: response.logo_url }
                    : current,
            );
            setMessage(
                text(
                    'تم تحديث شعار المؤسسة.',
                    'Workspace logo updated.',
                ),
            );
        } catch (failure) {
            setError(
                errorText(
                    failure,
                    text(
                        'تعذر رفع الشعار.',
                        'Could not upload the logo.',
                    ),
                ),
            );
        } finally {
            setLogoUploading(false);
        }
    }

    async function changeProfilePreferences(
        patch: Partial<ProfilePreferences>,
    ): Promise<void> {
        const next = {
            ...profilePreferences,
            ...patch,
        };

        setProfilePreferences(next);
        applyProfilePreferences(next);
        setSaving(true);
        setError('');
        setMessage(
            text(
                'جارٍ الحفظ تلقائياً...',
                'Saving automatically...',
            ),
        );

        try {
            const response = await apiRequest<{ settings: ProfilePreferences }>(
                '/api/profile/preferences',
                {
                    method: 'PUT',
                    body: JSON.stringify(next),
                },
            );

            const saved = {
                ...next,
                ...response.settings,
            };

            setProfilePreferences(saved);
            applyProfilePreferences(saved);

            setMessage(
                text(
                    'تم الحفظ تلقائياً وتطبيق تفضيلات المظهر.',
                    'Saved automatically and appearance preferences applied.',
                ),
            );
        } catch (failure) {
            setMessage('');
            setError(
                errorText(
                    failure,
                    text(
                        'تعذر حفظ تفضيلات المظهر.',
                        'Could not save appearance preferences.',
                    ),
                ),
            );
        } finally {
            setSaving(false);
        }
    }

    async function toggleDeviceNotifications(): Promise<void> {
        setError('');

        if (!deviceSupported()) {
            setError(
                text(
                    'هذا المتصفح لا يدعم تنبيهات الجهاز هنا.',
                    'This browser does not support device notifications here.',
                ),
            );
            return;
        }

        if (deviceNotifications) {
            localStorage.removeItem(deviceStorageKey);
            setDeviceNotifications(false);
            return;
        }

        const permission = await Notification.requestPermission();

        if (permission === 'granted') {
            localStorage.setItem(deviceStorageKey, 'on');
            setDeviceNotifications(true);
            showDeviceNotification(1);
        }
    }

    if (loading || !settings) {
        return (
            <AppShell>
                <Head title={text('الإعدادات', 'Settings')} />
                <main className="ac-settings-page min-h-[calc(100dvh-72px)] bg-[var(--acs-bg)] p-8 text-[var(--acs-text)]">
                    <div className="mx-auto max-w-[1540px] rounded-[18px] border border-[var(--acs-line)] bg-[var(--acs-surface)] p-12 text-center text-sm text-[var(--acs-text-muted)]">
                        {error || text('جارٍ تحميل الإعدادات...', 'Loading settings...')}
                    </div>
                </main>
            </AppShell>
        );
    }

    const workspaceName = settings.name || activeOrganization?.name || 'AccoNova';
    const moneyPreview = new Intl.NumberFormat(undefined, {
        minimumFractionDigits: settings.decimal_places,
        maximumFractionDigits: settings.decimal_places,
    }).format(1234.56);

    const paymentMethods = [
        ['bank_transfer', text('تحويل بنكي', 'Bank transfer')],
        ['card', text('بطاقة ائتمان / خصم', 'Card')],
        ['cash', text('نقدي', 'Cash')],
        ['check', text('شيك', 'Check')],
        ['electronic_wallet', text('محفظة إلكترونية', 'E-wallet')],
        ['direct_debit', text('خصم مباشر', 'Direct debit')],
        ['other', text('طريقة أخرى', 'Other')],
    ];

    const invoiceColumnOptions = [
        ['sku', text('رقم الصنف', 'SKU')],
        ['description', text('الوصف', 'Description')],
        ['quantity', text('الكمية', 'Quantity')],
        ['unit_price', text('سعر الوحدة', 'Unit price')],
        ['discount', text('الخصم', 'Discount')],
        ['tax', text('الضريبة', 'Tax')],
        ['total', text('المجموع', 'Total')],
    ];

    return (
        <AppShell>
            <Head title={text('الإعدادات', 'Settings')} />

            <main
                dir={ar ? 'rtl' : 'ltr'}
                className="ac-settings-page min-h-[calc(100dvh-72px)] bg-[var(--acs-bg)] px-3 py-4 text-[var(--acs-text)] sm:px-5 lg:px-6"
            >
                <div className="mx-auto max-w-[1540px]">
                    <div className="mb-5">
                        {section !== 'general' && (
                            <div className="mb-1 flex items-center gap-2 text-[10px] font-semibold text-[var(--acs-text-muted)]">
                                <span>{text('الإعدادات', 'Settings')}</span>
                                <span>›</span>
                                <span>
                                    {navItems.find(item => item.key === section)?.label}
                                </span>
                            </div>
                        )}
                        <h1 className="text-2xl font-extrabold tracking-[-0.03em] text-[var(--acs-text-strong)] sm:text-3xl">
                            {section === 'invoices'
                                ? text('الفواتير والطباعة', 'Invoices & printing')
                                : section === 'general'
                                    ? text('الإعدادات', 'Settings')
                                    : navItems.find(item => item.key === section)?.label}
                        </h1>
                        <p className="mt-1 max-w-3xl text-xs leading-6 text-[var(--acs-text-muted)]">
                            {section === 'invoices'
                                ? text(
                                    'خصص قوالب الفواتير والإيصالات والمستندات المطبوعة بما يناسب هوية مؤسستك، وتنعكس الإعدادات على الطباعة الفعلية.',
                                    'Customize invoice, receipt and printed document templates. Saved changes are applied to actual printing.',
                                )
                                : text(
                                    'إعدادات المؤسسة والمالية والطباعة متصلة فعلياً بالنظام وتحفظ على مستوى مساحة العمل.',
                                    'Organization, finance and print settings are persisted and applied across the workspace.',
                                )}
                        </p>
                    </div>

                    {error && (
                        <div className="mb-4 rounded-[14px] border border-red-400/30 bg-red-500/10 px-4 py-3 text-xs text-red-300">
                            {error}
                        </div>
                    )}

                    <div className="grid items-start gap-4 lg:grid-cols-1">
                        <section className="min-w-0 lg:col-start-1 lg:row-start-1">
                            {section === 'general' && (
                                <div className="mx-auto max-w-4xl space-y-6">
                                    <section className={panel + ' flex flex-wrap items-center gap-4 p-5'}>
                                        {settings.logo_url ? (
                                            <img
                                                src={settings.logo_url}
                                                alt={settings.trade_name || settings.name}
                                                className="size-14 shrink-0 rounded-[16px] border border-[var(--acs-line)] bg-white object-contain p-1.5"
                                            />
                                        ) : (
                                            <span className="flex size-14 shrink-0 items-center justify-center rounded-[16px] bg-[var(--acs-surface-strong)] text-xl font-black text-[var(--acs-accent)]">
                                                {(settings.trade_name || settings.name || '?').charAt(0).toUpperCase()}
                                            </span>
                                        )}

                                        <div className="min-w-0 flex-1">
                                            <h2 className="truncate text-lg font-extrabold text-[var(--acs-text-strong)]">
                                                {settings.trade_name || settings.name}
                                            </h2>
                                            <p className="mt-0.5 flex flex-wrap gap-x-4 text-[11px] text-[var(--acs-text-muted)]">
                                                {settings.legal_name && <span>{settings.legal_name}</span>}
                                                {settings.vat_number && <span dir="ltr">VAT {settings.vat_number}</span>}
                                                {settings.currency && <span dir="ltr">{settings.currency}</span>}
                                            </p>
                                        </div>

                                        <button type="button" onClick={() => setSection('organization')} className={secondaryButton}>
                                            <Building2 size={14} />
                                            {text('تعديل بيانات المؤسسة', 'Edit organization')}
                                        </button>
                                    </section>

                                    {([
                                        {
                                            title: text('المؤسسة والعمل', 'Business'),
                                            rows: [
                                                ['organization', 'الاسم والشعار والعنوان والبيانات الضريبية.', 'Name, logo, address and tax details.'],
                                                ['finance', 'السنة المالية والعملة والموافقات والتخطيط.', 'Fiscal year, currency, approvals and planning.'],
                                                ['payments', 'الحسابات البنكية وطرق الدفع والشيكات.', 'Bank accounts, payment methods and cheques.'],
                                                ['invoices', 'قوالب الفواتير والترقيم والطباعة.', 'Invoice templates, numbering and printing.'],
                                            ],
                                        },
                                        {
                                            title: text('الفريق والحماية', 'Team & protection'),
                                            rows: [
                                                ['users', 'المستخدمون والأدوار والصلاحيات وتخصيص النظام.', 'Users, roles, permissions and customization.'],
                                                ['security', 'كلمة المرور والجلسات وحماية الحساب.', 'Password, sessions and account protection.'],
                                                ['backup', 'نسخ احتياطي لبياناتك يدوياً أو بجدولة، مع تنزيل الملف.', 'Back up your data manually or on a schedule, and download the file.'],
                                                ['notifications', 'قواعد التنبيهات وإشعارات الجهاز.', 'Alert rules and device notifications.'],
                                            ],
                                        },
                                        {
                                            title: text('الخطة والتجربة', 'Plan & experience'),
                                            rows: [
                                                ['integrations', 'MCP والذكاء الاصطناعي والتكاملات.', 'MCP, AI and integrations.'],
                                                ['billing', 'الاشتراك والخطة والإضافات والمدفوعات.', 'Subscription, plan, add-ons and payments.'],
                                                ['language', 'لغة الواجهة والمنطقة الزمنية.', 'Interface language and timezone.'],
                                                ['appearance', 'الثيم والكثافة وشكل الواجهة.', 'Theme, density and interface look.'],
                                            ],
                                        },
                                    ] as { title: string; rows: [SettingsSection, string, string][] }[]).map(group => (
                                        <div key={group.title}>
                                            <h3 className="mb-2 px-1 text-[13px] font-bold text-[var(--acs-text)]">{group.title}</h3>
                                            <div className={panel + ' divide-y divide-[var(--acs-line-soft)] overflow-hidden'}>
                                                {group.rows.map(([key, ar_, en_]) => {
                                                    const item = navItems.find(entry => entry.key === key);

                                                    if (! item) {
                                                        return null;
                                                    }

                                                    const Icon = item.icon;

                                                    return (
                                                        <button
                                                            key={key}
                                                            type="button"
                                                            onClick={() => setSection(key)}
                                                            className="group flex w-full items-center gap-3 px-4 py-3.5 text-start transition hover:bg-[var(--acs-surface-soft)]"
                                                        >
                                                            <span className="flex size-9 shrink-0 items-center justify-center rounded-[10px] bg-[var(--acs-surface-strong)] text-[var(--acs-accent)]">
                                                                <Icon size={17} />
                                                            </span>
                                                            <span className="min-w-0 flex-1">
                                                                <strong className="block text-[13px] text-[var(--acs-text)]">{item.label}</strong>
                                                                <span className="mt-0.5 block text-[11px] text-[var(--acs-text-muted)]">{text(ar_, en_)}</span>
                                                            </span>
                                                            <ChevronLeft size={16} className="shrink-0 text-[var(--acs-text-muted)] transition group-hover:text-[var(--acs-text)] ltr:rotate-180" />
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    ))}

                                    <div className={panel + ' overflow-hidden'}>
                                        <Link
                                            href="/app/system-checks"
                                            className="group flex items-center gap-3 px-4 py-3.5 transition hover:bg-[var(--acs-surface-soft)]"
                                        >
                                            <span className="flex size-9 shrink-0 items-center justify-center rounded-[10px] bg-[var(--acs-surface-strong)] text-[var(--acs-accent)]">
                                                <FlaskConical size={17} />
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <strong className="block text-[13px] text-[var(--acs-text)]">{text('اختبارات النظام', 'System checks')}</strong>
                                                <span className="mt-0.5 block text-[11px] text-[var(--acs-text-muted)]">{text('فحص قراءة فقط بعد التحديثات.', 'Read-only checks after updates.')}</span>
                                            </span>
                                            <ChevronLeft size={16} className="shrink-0 text-[var(--acs-text-muted)] ltr:rotate-180" />
                                        </Link>
                                    </div>
                                </div>
                            )}

                            {section === 'organization' && (
                                <div className="space-y-4">
                                    <SettingsCard
                                        title={text('معلومات المؤسسة', 'Organization information')}
                                        description={text('هذه البيانات تحفظ فعلياً وتستخدم في الفواتير والطباعة.', 'Saved workspace information used by invoices and printing.')}
                                        icon={Building2}
                                    >
                                        <div className="grid gap-5 xl:grid-cols-[240px_1fr]">
                                            <div className="flex min-h-64 flex-col items-center justify-center rounded-[15px] border border-dashed border-[var(--acs-line-strong)] bg-[var(--acs-surface-soft)] p-4">
                                                {settings.logo_url ? (
                                                    <img
                                                        src={settings.logo_url}
                                                        alt={settings.trade_name || settings.name}
                                                        className="max-h-24 max-w-[180px] object-contain"
                                                    />
                                                ) : (
                                                    <div className="flex size-24 items-center justify-center rounded-[24px] bg-[var(--acs-surface-strong)] text-4xl font-black text-[var(--acs-accent)]">
                                                        {(settings.trade_name || settings.name).charAt(0).toUpperCase()}
                                                    </div>
                                                )}
                                                <strong className="mt-3 text-xl text-[var(--acs-text-strong)]">
                                                    {settings.trade_name || settings.name}
                                                </strong>
                                                <label className={secondaryButton + ' mt-4 cursor-pointer'}>
                                                    <Upload size={14} />
                                                    {logoUploading
                                                        ? text('جارٍ الرفع...', 'Uploading...')
                                                        : text('تغيير الشعار', 'Change logo')}
                                                    <input
                                                        type="file"
                                                        className="hidden"
                                                        accept="image/png,image/jpeg,image/webp"
                                                        disabled={logoUploading}
                                                        onChange={event => void uploadLogo(event.target.files?.[0] ?? null)}
                                                    />
                                                </label>
                                                <p className="mt-2 text-[9px] text-[var(--acs-text-muted)]">
                                                    PNG / JPG / WEBP · 2MB max
                                                </p>
                                            </div>

                                            <div className="grid gap-4 sm:grid-cols-2">
                                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('اسم مساحة العمل *', 'Workspace name *')}
                                                    <input className={input} value={settings.name} onChange={event => updateSetting('name', event.target.value)} />
                                                </label>
                                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('الاسم القانوني للمؤسسة *', 'Legal name *')}
                                                    <input className={input} value={settings.legal_name} onChange={event => updateSetting('legal_name', event.target.value)} />
                                                </label>
                                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('الاسم التجاري *', 'Trade name *')}
                                                    <input className={input} value={settings.trade_name} onChange={event => updateSetting('trade_name', event.target.value)} />
                                                </label>
                                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('البريد الإلكتروني للدعم', 'Support email')}
                                                    <input className={input} type="email" value={settings.support_email} onChange={event => updateSetting('support_email', event.target.value)} />
                                                </label>
                                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('رقم الجوال', 'Phone')}
                                                    <input className={input} dir="ltr" value={settings.phone} onChange={event => updateSetting('phone', event.target.value)} />
                                                </label>
                                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('رقم السجل التجاري', 'Commercial registration')}
                                                    <input className={input} value={settings.commercial_registration} onChange={event => updateSetting('commercial_registration', event.target.value)} />
                                                </label>
                                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('الرقم الضريبي (VAT)', 'VAT number')}
                                                    <input className={input} value={settings.vat_number} onChange={event => updateSetting('vat_number', event.target.value)} />
                                                </label>
                                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('رقم المشغل المرخص', 'Licensed operator number')}
                                                    <input className={input} dir="ltr" value={settings.licensed_operator_number} onChange={event => updateSetting('licensed_operator_number', event.target.value)} />
                                                    <span className="mt-1 block text-[9px] font-normal text-[var(--acs-text-muted)]">{text('يُطبع تلقائياً على شهادة الإرسال والفاتورة الضريبية.', 'Printed automatically on the dispatch certificate and the tax invoice.')}</span>
                                                </label>
                                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('الموقع الإلكتروني', 'Website')}
                                                    <input className={input} dir="ltr" value={settings.website} onChange={event => updateSetting('website', event.target.value)} />
                                                </label>
                                            </div>
                                        </div>
                                    </SettingsCard>

                                    <div className="grid gap-4 xl:grid-cols-[1fr_300px]">
                                        <SettingsCard
                                            title={text('عنوان المؤسسة', 'Organization address')}
                                            description={text('يظهر في مستندات الطباعة عند تفعيل معلومات التواصل.', 'Used on printed documents when contact details are enabled.')}
                                            icon={Globe2}
                                        >
                                            <div className="grid gap-4 sm:grid-cols-3">
                                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('الدولة', 'Country')}
                                                    <input className={input} value={settings.country} onChange={event => updateSetting('country', event.target.value)} />
                                                </label>
                                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('المدينة', 'City')}
                                                    <input className={input} value={settings.city} onChange={event => updateSetting('city', event.target.value)} />
                                                </label>
                                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('العنوان التفصيلي', 'Detailed address')}
                                                    <input className={input} value={settings.address} onChange={event => updateSetting('address', event.target.value)} />
                                                </label>
                                            </div>
                                        </SettingsCard>

                                        <SettingsCard
                                            title={text('الفروع', 'Branches')}
                                            description={text('الفروع التشغيلية تدار من بيانات النظام الفعلية، وليس من بطاقة وهمية هنا.', 'Operational branches should be managed from real workspace data.')}
                                            icon={Grid2X2}
                                        >
                                            <div className="rounded-[14px] bg-[var(--acs-bg)] p-5 text-center">
                                                <Building2 size={24} className="mx-auto text-[var(--acs-accent)]" />
                                                <p className="mt-3 text-[10px] leading-5 text-[var(--acs-text-muted)]">
                                                    {text(
                                                        'لن ننشئ فروعاً تجريبية من الإعدادات. عند إضافة موديول الفروع سيظهر هنا بشكل مباشر.',
                                                        'No fake branches are created here. Real branch management will appear when the branch module is available.',
                                                    )}
                                                </p>
                                            </div>
                                        </SettingsCard>
                                    </div>
                                </div>
                            )}

                            {section === 'finance' && (
                                <div className="space-y-8">
                                    <div className="space-y-3">
                                        <div>
                                            <h3 className="text-xs font-bold text-[var(--acs-text)]">{text('الأساسيات', 'Basics')}</h3>
                                            <p className="mt-0.5 text-[10px] text-[var(--acs-text-muted)]">{text('السنة المالية والتقريب والعملة الافتراضية.', 'Fiscal year, rounding and default currency.')}</p>
                                        </div>
                                        <div className="grid items-stretch gap-4 md:grid-cols-2 xl:grid-cols-3">
                                    <SettingsCard title={text('السنة المالية', 'Fiscal year')} description={text('بداية السنة المالية للمؤسسة.', 'Workspace fiscal-year start.')} icon={CalendarDays}>
                                        <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                            {text('تبدأ السنة المالية في', 'Fiscal year starts in')}
                                            <Select
                                                className={input}
                                                value={settings.fiscal_year_start_month}
                                                onChange={event => updateSetting('fiscal_year_start_month', Number(event.target.value))}
                                            >
                                                {[
                                                    'يناير','فبراير','مارس','أبريل','مايو','يونيو',
                                                    'يوليو','أغسطس','سبتمبر','أكتوبر','نوفمبر','ديسمبر',
                                                ].map((month, index) => (
                                                    <option key={month} value={index + 1}>{month}</option>
                                                ))}
                                            </Select>
                                        </label>
                                    </SettingsCard>

                                    <SettingsCard title={text('الدقة والتقريب', 'Precision & rounding')} description={text('الخانات العشرية للعرض من 1 إلى 10.', 'Display precision from 1 to 10 decimals.')} icon={Settings2}>
                                        <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                            {text('عدد الخانات العشرية', 'Decimal places')}
                                            <input
                                                type="number"
                                                min={1}
                                                max={10}
                                                step={1}
                                                className={input}
                                                value={settings.decimal_places}
                                                onChange={event => updateSetting('decimal_places', Math.min(10, Math.max(1, Number(event.target.value) || 1)))}
                                            />
                                        </label>
                                    </SettingsCard>

                                    <SettingsCard title={text('العملة الافتراضية', 'Default currency')} description={text('اكتب رمز العملة يدوياً. لا توجد قائمة محصورة.', 'Enter the currency code manually.')} icon={CreditCard}>
                                        <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                            {text('رمز العملة', 'Currency code')}
                                            <input
                                                className={input}
                                                maxLength={3}
                                                value={settings.currency}
                                                onChange={event => updateSetting('currency', event.target.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 3))}
                                                placeholder="ILS"
                                                dir="ltr"
                                            />
                                        </label>
                                        <div className="mt-4 rounded-[12px] bg-[var(--acs-surface-soft)] p-4 text-center text-xl font-bold text-[var(--acs-text)]">
                                            {settings.currency} {moneyPreview}
                                        </div>
                                    </SettingsCard>
                                        </div>
                                    </div>

                                    <div className="space-y-3">
                                        <div>
                                            <h3 className="text-xs font-bold text-[var(--acs-text)]">{text('العملات', 'Currencies')}</h3>
                                            <p className="mt-0.5 text-[11px] text-[var(--acs-text-muted)]">{text('أسعار الصرف التي تقرؤها أدوات المتجر.', 'Exchange rates that marketplace tools read.')}</p>
                                        </div>
                                        <div>
                                    <SettingsCard icon={Banknote} title={text('العملات وأسعار الصرف', 'Currencies and exchange rates')} description={text(`كم تساوي وحدة واحدة من العملة بـ ${settings.currency}. تقرؤها أدوات المتجر مثل حاسبة العملات. لا تغيّر أسعار الفواتير.`, `How much one unit of the currency is worth in ${settings.currency}. Marketplace tools such as the currency calculator read them. They do not change invoice prices.`)}>
                                        <div className="space-y-4">
                                            <div className="space-y-2">
                                                {settings.currency_rates.length === 0 && <p className="text-[11px] text-[var(--acs-text-muted)]">{text('لم تضف أي عملة بعد.', 'No currencies added yet.')}</p>}
                                                {settings.currency_rates.map((row, index) => (
                                                    <div key={index} className="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-[12px] border border-[var(--acs-line-soft)] px-3 py-2.5">
                                                        <Select className={`${input} !mt-0 !w-56`} aria-label={text('العملة', 'Currency')} createLabel={name => text(`إضافة العملة ${name.toUpperCase()} (اكتب الرمز من 3 أحرف)`, `Add currency ${name.toUpperCase()} (3-letter code)`)} onCreate={name => { const code = name.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 3); if (code.length === 3 && code !== settings.currency) updateSetting('currency_rates', settings.currency_rates.map((item, at) => at === index ? { ...item, code } : item)); }} value={row.code} onChange={event => updateSetting('currency_rates', settings.currency_rates.map((item, at) => at === index ? { ...item, code: event.target.value } : item))}>
                                                            <option value="">{text('اختر العملة', 'Choose currency')}</option>
                                                            {[...new Set([row.code, ...RATE_CURRENCIES])].filter(code => code && code !== settings.currency && (code === row.code || !settings.currency_rates.some(item => item.code === code))).map(code => <option key={code} value={code}>{code} · {new Intl.DisplayNames([locale], { type: 'currency' }).of(code) ?? code}</option>)}
                                                        </Select>
                                                        <span dir="ltr" className="whitespace-nowrap text-xs text-[var(--acs-text-muted)]">1 {row.code || '…'} =</span>
                                                        <input className={`${input} !mt-0 !w-40`} dir="ltr" type="number" min="0" step="any" inputMode="decimal" aria-label={text('السعر', 'Rate')} placeholder={settings.currency_rates_auto && !row.manual ? text('تلقائي', 'Automatic') : ''} value={row.rate} onChange={event => updateSetting('currency_rates', settings.currency_rates.map((item, at) => at === index ? { ...item, rate: event.target.value, manual: true } : item))} />
                                                        <span dir="ltr" className="text-xs font-semibold text-[var(--acs-text-soft)]">{settings.currency}</span>
                                                        {settings.currency_rates_auto && <label title={text('أزل العلامة لتثبيت سعرك اليدوي', 'Untick to keep your own rate')} className="flex items-center gap-2 text-xs text-[var(--acs-text-muted)] sm:ms-4"><input type="checkbox" checked={!row.manual} onChange={event => updateSetting('currency_rates', settings.currency_rates.map((item, at) => at === index ? { ...item, manual: !event.target.checked } : item))} />{text('تحديث تلقائي', 'Auto-update')}</label>}
                                                        {row.code && row.rate === '' && <span className="basis-full text-[11px] text-[var(--acs-warning,#b45309)]">{text('لم يُجلب السعر بعد (ربما لا يوجد اتصال). اكتبه بيدك، أو سيُجلب تلقائياً لاحقاً.', 'Rate not fetched yet (maybe no connection). Enter it by hand, or it will be fetched later.')}</span>}
                                                        <button type="button" aria-label={text('حذف', 'Remove')} className="ms-auto grid size-8 place-items-center rounded-lg text-[var(--acs-text-muted)] transition-colors hover:bg-[var(--acs-surface-soft)]" onClick={() => updateSetting('currency_rates', settings.currency_rates.filter((_, at) => at !== index))}><Trash2 size={14} /></button>
                                                    </div>
                                                ))}
                                            </div>
                                            {settings.currency_rates.some(row => row.updated_at) && <p className="text-[11px] text-[var(--acs-text-muted)]">{text('آخر تحديث', 'Last updated')}: {settings.currency_rates.filter(row => row.updated_at).map(row => `${row.code} ${row.updated_at}`).join(' · ')}</p>}
                                            <label className="flex items-start gap-2 border-t border-[var(--acs-line-soft)] pt-4 text-[11px] leading-5 text-[var(--acs-text-soft)]"><input type="checkbox" className="mt-1" checked={settings.currency_rates_auto} onChange={event => updateSetting('currency_rates_auto', event.target.checked)} /><span>{text('تحديث الأسعار تلقائياً من الإنترنت كل 6 ساعات (مفعّل افتراضياً). إذا عدّلت سعر عملة بيدك يبقى سعرك ولا يُستبدل حتى تعيد علامة التحديث التلقائي لها. إذا تعذر الاتصال يبقى آخر سعر محفوظ. يُرسل رمز عملتك الأساسية فقط.', 'Update rates from the internet every 6 hours. A rate you edit by hand stays yours until you tick auto-update for it again. If it cannot connect, the last saved rate stays. Only your base currency code is sent.')}</span></label>
                                            {settings.currency_rates.length < 30 && <button type="button" className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-[var(--acs-border)] px-3 text-xs font-semibold hover:bg-[var(--acs-surface-soft)]" onClick={() => updateSetting('currency_rates', [...settings.currency_rates, { code: '', rate: '', updated_at: null }])}>{text('إضافة عملة', 'Add a currency')}</button>}
                                        </div>
                                    </SettingsCard>
                                        </div>
                                    </div>

                                    <div className="space-y-3">
                                        <div>
                                            <h3 className="text-xs font-bold text-[var(--acs-text)]">{text('الرقابة والتخطيط', 'Control & planning')}</h3>
                                            <p className="mt-0.5 text-[10px] text-[var(--acs-text-muted)]">{text('قواعد الموافقات وتخطيط المخزون وإعدادات الموظفين.', 'Approval rules, inventory planning and staff settings.')}</p>
                                        </div>
                                        <div className="grid items-stretch gap-4 md:grid-cols-2 xl:grid-cols-3">
                                    <SettingsCard
                                        title={text('قواعد الموافقات', 'Approval rules')}
                                        description={text(
                                            'حدد متى يجب إيقاف العملية للمراجعة. القيمة 0 تعطل حد المبلغ، بينما التحويل البنكي الصادر يبقى بحاجة لموافقة.',
                                            'Choose when an operation must pause for review. A value of 0 disables the amount threshold; outgoing bank transfers still require approval.',
                                        )}
                                        icon={ShieldCheck}
                                    >
                                        <div className="space-y-3">
                                            <label className="block text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                {text('فاتورة تحتاج موافقة من مبلغ', 'Invoice approval from amount')}
                                                <input
                                                    type="number"
                                                    min={0}
                                                    step="0.01"
                                                    className={input}
                                                    value={settings.approval_invoice_threshold}
                                                    onChange={event => updateSetting('approval_invoice_threshold', event.target.value)}
                                                />
                                            </label>

                                            <label className="block text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                {text('خصم بيع يحتاج موافقة فوق %', 'Sales discount approval above %')}
                                                <input
                                                    type="number"
                                                    min={0}
                                                    max={100}
                                                    step="0.1"
                                                    className={input}
                                                    value={settings.approval_discount_percent}
                                                    onChange={event => updateSetting('approval_discount_percent', event.target.value)}
                                                />
                                            </label>

                                            <label className="block text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                {text('دفعة صادرة تحتاج موافقة من مبلغ', 'Outgoing payment approval from amount')}
                                                <input
                                                    type="number"
                                                    min={0}
                                                    step="0.01"
                                                    className={input}
                                                    value={settings.approval_payment_threshold}
                                                    onChange={event => updateSetting('approval_payment_threshold', event.target.value)}
                                                />
                                            </label>

                                            <Link
                                                href="/app/finance/approvals"
                                                className={secondaryButton + ' w-full'}
                                            >
                                                <ShieldCheck size={13} />
                                                {text('فتح مركز الموافقات', 'Open approval center')}
                                            </Link>
                                        </div>
                                    </SettingsCard>

                                    <SettingsCard
                                        title={text('تخطيط المخزون', 'Inventory planning')}
                                        description={text(
                                            'تستخدم هذه الأيام في اقتراحات إعادة الطلب وتوقع النفاد، ولا تنشئ طلب شراء تلقائياً.',
                                            'These day values drive reorder suggestions and stockout forecasts; they never create a purchase automatically.',
                                        )}
                                        icon={ShoppingCart}
                                    >
                                        <div className="grid grid-cols-2 gap-3">
                                            <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                {text('مهلة التوريد بالأيام', 'Lead time days')}
                                                <input
                                                    type="number"
                                                    min={1}
                                                    max={365}
                                                    step={1}
                                                    className={input}
                                                    value={settings.inventory_reorder_lead_days}
                                                    onChange={event => updateSetting(
                                                        'inventory_reorder_lead_days',
                                                        Math.min(365, Math.max(1, Number(event.target.value) || 1)),
                                                    )}
                                                />
                                            </label>

                                            <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                {text('مخزون الأمان بالأيام', 'Safety stock days')}
                                                <input
                                                    type="number"
                                                    min={0}
                                                    max={365}
                                                    step={1}
                                                    className={input}
                                                    value={settings.inventory_safety_days}
                                                    onChange={event => updateSetting(
                                                        'inventory_safety_days',
                                                        Math.min(365, Math.max(0, Number(event.target.value) || 0)),
                                                    )}
                                                />
                                            </label>
                                        </div>
                                    </SettingsCard>

                                    <SettingsCard title={text('إعدادات الموظفين', 'Staff settings')} description={text('يؤثر على حساب الراتب اليومي من الراتب الشهري.', 'Affects how the daily rate is derived from a monthly salary.')} icon={UsersRound}>
                                        <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                            {text('أيام العمل الشهرية', 'Working days per month')}
                                            <input
                                                type="number"
                                                min={20}
                                                max={31}
                                                step={1}
                                                className={input}
                                                value={settings.staff_working_days_per_month}
                                                onChange={event => updateSetting(
                                                    'staff_working_days_per_month',
                                                    Math.min(31, Math.max(20, Number(event.target.value) || 26)),
                                                )}
                                            />
                                        </label>
                                        <p className="mt-2 text-[10px] leading-5 text-[var(--acs-text-soft)]">
                                            {text(
                                                'يُقسَّم الراتب الشهري على هذا الرقم لحساب قيمة اليوم الواحد. الافتراضي 26 (6 أيام عمل/أسبوع).',
                                                'Monthly salary is divided by this number to get the daily rate. Default 26 (6 workdays/week).',
                                            )}
                                        </p>

                                        <label className="mt-4 block text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                            {text('خصم الغياب اليومي (اختياري)', 'Absent day deduction (optional)')}
                                            <input
                                                type="number"
                                                min={0}
                                                step="0.01"
                                                className={input}
                                                value={settings.absent_deduction_per_day === '0' ? '' : settings.absent_deduction_per_day}
                                                placeholder={text('تلقائي (راتب ÷ أيام العمل)', 'Auto (salary ÷ working days)')}
                                                onChange={event => updateSetting(
                                                    'absent_deduction_per_day',
                                                    event.target.value === '' ? '0' : event.target.value,
                                                )}
                                            />
                                        </label>
                                        <p className="mt-2 text-[10px] leading-5 text-[var(--acs-text-soft)]">
                                            {text(
                                                'إذا تركته فارغاً يُحسب الخصم تلقائياً (راتب ÷ أيام العمل الشهرية). أدخل قيمة ثابتة إذا أردت خصماً محدداً لكل يوم غياب.',
                                                'Leave empty for auto calculation (salary ÷ working days). Enter a fixed amount to deduct a flat rate per absent day.',
                                            )}
                                        </p>
                                    </SettingsCard>
                                        </div>
                                    </div>

                                    <div className="space-y-3">
                                        <div>
                                            <h3 className="text-xs font-bold text-[var(--acs-text)]">{text('اختصارات', 'Shortcuts')}</h3>
                                            <p className="mt-0.5 text-[10px] text-[var(--acs-text-muted)]">{text('فتح الضرائب والمخزون لإدارتها بالتفصيل.', 'Open taxes and inventory for detailed management.')}</p>
                                        </div>
                                        <div className="grid items-stretch gap-4 md:grid-cols-2">
                                    <SettingsCard title={text('إعدادات الضريبة', 'Tax settings')} description={text('القواعد الضريبية الفعلية تدار من موديول الضرائب حتى تنعكس على الفواتير والحسابات.', 'Real tax rules are managed in the tax module so they affect invoices and calculations.')} icon={Percent}>
                                        <SectionLink
                                            href="/app/finance/taxes"
                                            icon={Percent}
                                            title={text('فتح الضرائب والمستحقات', 'Open taxes & obligations')}
                                            description={text('إضافة وتعديل نسب وقواعد الضرائب الفعلية.', 'Create and edit the actual tax rules used by finance.')}
                                        />
                                    </SettingsCard>

                                    <SettingsCard title={text('المخزون والتكلفة', 'Inventory & costing')} description={text('إدارة المنتجات والمخزون من الموديول التشغيلي الفعلي بدلاً من مفاتيح شكلية هنا.', 'Manage products and inventory in the real operating module instead of decorative toggles.')} icon={FileSpreadsheet}>
                                        <SectionLink
                                            href="/app/inventory"
                                            icon={FileSpreadsheet}
                                            title={text('فتح المخزون', 'Open inventory')}
                                            description={text('مراجعة الأصناف والمستودعات وحركات المخزون والتكاليف الحالية.', 'Review products, warehouses, stock movements and current costs.')}
                                        />
                                    </SettingsCard>
                                        </div>
                                    </div>

                                </div>
                            )}

                            {section === 'payments' && (
                                <div className="space-y-8">
                                    <div className="space-y-3">
                                        <div>
                                            <h3 className="text-xs font-bold text-[var(--acs-text)]">{text('الدفع والبنوك', 'Payments & banking')}</h3>
                                            <p className="mt-0.5 text-[10px] text-[var(--acs-text-muted)]">{text('الحسابات البنكية وطرق الدفع والتحقق من الشيكات.', 'Bank accounts, payment methods and cheque checks.')}</p>
                                        </div>
                                        <div className="grid items-stretch gap-4 md:grid-cols-2 xl:grid-cols-3">
                                    <SettingsCard title={text('الحسابات البنكية', 'Bank accounts')} description={text('لا يتم إنشاء أي حساب افتراضي. أضف حساباتك الحقيقية فقط.', 'No fake accounts are created. Add only real accounts.')} icon={Banknote}>
                                        {settings.bank_accounts.length === 0 && !addingBank && (
                                            <div className="rounded-[12px] border border-dashed border-[var(--acs-line-strong)] bg-[var(--acs-surface-soft)] p-5 text-center">
                                                <p className="text-xs font-semibold text-[var(--acs-text)]">{text('لا توجد حسابات بنكية', 'No bank accounts')}</p>
                                                <p className="mt-1 text-[10px] text-[var(--acs-text-muted)]">{text('أضف حساباً فقط إذا كنت تستخدمه فعلياً.', 'Add an account only when you actually use one.')}</p>
                                            </div>
                                        )}

                                        <div className="space-y-2">
                                            {settings.bank_accounts.map(account => (
                                                <div key={account.id} className="rounded-[12px] border border-[var(--acs-line)] p-3">
                                                    <div className="flex items-start justify-between gap-3">
                                                        <div>
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <strong className="text-xs text-[var(--acs-text)]">{account.bank_name}</strong>
                                                                {account.is_primary && (
                                                                    <span className="rounded-full border border-emerald-400/25 bg-emerald-500/10 px-2 py-0.5 text-[9px] font-semibold text-emerald-300">
                                                                        {text('الأساسي', 'Primary')}
                                                                    </span>
                                                                )}
                                                            </div>
                                                            {account.account_name && <p className="mt-1 text-[10px] text-[var(--acs-text-soft)]">{account.account_name}</p>}
                                                            {(account.iban || account.account_number) && (
                                                                <p className="mt-1 text-[9px] text-[var(--acs-text-muted)]" dir="ltr">
                                                                    {account.iban || account.account_number}
                                                                </p>
                                                            )}
                                                        </div>
                                                        <button type="button" onClick={() => removeBankAccount(account.id)} className="rounded-[9px] border border-red-400/30 bg-red-500/10 p-2 text-red-300 transition hover:bg-red-500/15">
                                                            <Trash2 size={14} />
                                                        </button>
                                                    </div>
                                                    {!account.is_primary && (
                                                        <button type="button" onClick={() => makePrimaryBank(account.id)} className="mt-2 text-[10px] font-semibold text-[var(--acs-accent)]">
                                                            {text('تعيين كأساسي', 'Make primary')}
                                                        </button>
                                                    )}
                                                </div>
                                            ))}
                                        </div>

                                        {addingBank ? (
                                            <div className="mt-3 rounded-[12px] border border-[var(--acs-line)] bg-[var(--acs-surface-soft)] p-3">
                                                <input className={input + ' !mt-0'} value={bankName} onChange={event => setBankName(event.target.value)} placeholder={text('اسم البنك *', 'Bank name *')} />
                                                <input className={input} value={bankAccountName} onChange={event => setBankAccountName(event.target.value)} placeholder={text('اسم الحساب', 'Account name')} />
                                                <input className={input} dir="ltr" value={bankIban} onChange={event => setBankIban(event.target.value)} placeholder="IBAN" />
                                                <input className={input} dir="ltr" value={bankNumber} onChange={event => setBankNumber(event.target.value)} placeholder={text('رقم الحساب', 'Account number')} />
                                                <div className="mt-3 flex gap-2">
                                                    <button type="button" className={primaryButton} onClick={addBankAccount}>{text('إضافة', 'Add')}</button>
                                                    <button type="button" className={secondaryButton} onClick={() => setAddingBank(false)}>{text('إلغاء', 'Cancel')}</button>
                                                </div>
                                            </div>
                                        ) : (
                                            <button type="button" className={secondaryButton + ' mt-3 w-full'} onClick={() => setAddingBank(true)}>
                                                + {text('إضافة حساب بنكي', 'Add bank account')}
                                            </button>
                                        )}
                                    </SettingsCard>

                                    <SettingsCard title={text('طرق الدفع', 'Payment methods')} description={text('الطرق المفعلة هنا هي التي تظهر فعلياً في تسجيل الدفعات والمقبوضات.', 'Only enabled methods appear in payment and receipt entry.')} icon={CreditCard}>
                                        {paymentMethods.map(([value, label]) => (
                                            <div key={value} className="flex items-center justify-between border-b border-[var(--acs-line-soft)] py-3 last:border-0">
                                                <span className="text-xs font-semibold text-[var(--acs-text)]">{label}</span>
                                                <Checkbox
                                                    label={label}
                                                    checked={settings.payment_methods.includes(value)}
                                                    onChange={() => toggleArrayValue('payment_methods', value)}
                                                />
                                            </div>
                                        ))}
                                    </SettingsCard>

                                    <SettingsCard title={text('إعدادات النقد والشيكات', 'Cash & checks')} description={text('تعطيل طريقة دفع يخفيها ويمنع استخدامها من الخادم أيضاً.', 'Disabled methods are hidden and rejected by the server.')} icon={Banknote}>
                                        <SettingRow label={text('التحقق من تاريخ الشيك', 'Validate check date')} description={text('يمنع تاريخ استحقاق أقدم من تاريخ الحركة.', 'Prevents a due date earlier than the movement date.')} checked={settings.validate_check_date} onChange={() => updateSetting('validate_check_date', !settings.validate_check_date)} />
                                        <div className="mt-3 rounded-[12px] border border-[var(--acs-line)] bg-[var(--acs-accent-soft)] p-3 text-[10px] leading-5 text-[var(--acs-text-soft)]">
                                            {text(
                                                'حالة الشيك عند التسجيل تبقى قيد التحصيل تلقائياً كما اعتمدنا سابقاً، ولا تتحول لمحصل بمجرد وصول التاريخ.',
                                                'New checks remain pending automatically and never clear only because the due date arrived.',
                                            )}
                                        </div>
                                    </SettingsCard>
                                        </div>
                                    </div>
                                </div>
                            )}

                            {section === 'language' && (
                                <div className="mx-auto max-w-4xl space-y-6">
                                    <div>
                                                                                <SettingsCard
                                            title={text('اللغة والمنطقة', 'Language & region')}
                                            description={text('تفضيلات حسابك الشخصي.', 'Your personal account preferences.')}
                                            icon={Globe2}
                                        >
                                            <div className="grid gap-4 sm:grid-cols-2">
                                                <label className="block text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('اللغة', 'Language')}
                                                    <Select
                                                        className={input}
                                                        value={profilePreferences.locale}
                                                        onChange={event =>
                                                            setProfilePreferences(current => ({
                                                                ...current,
                                                                locale: event.target.value as ProfilePreferences['locale'],
                                                            }))
                                                        }
                                                    >
                                                        <option value="ar">العربية</option>
                                                        <option value="en">English</option>
                                                    </Select>
                                                </label>
                                                <label className="block text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('المنطقة الزمنية', 'Timezone')}
                                                    <input
                                                        className={input}
                                                        dir="ltr"
                                                        value={profilePreferences.timezone}
                                                        onChange={event =>
                                                            setProfilePreferences(current => ({
                                                                ...current,
                                                                timezone: event.target.value,
                                                            }))
                                                        }
                                                    />
                                                </label>
                                            </div>
                                        </SettingsCard>
                                    </div>

                                </div>
                            )}

                            {section === 'invoices' && (
                                <div className="grid items-start gap-4 xl:grid-cols-[1.5fr_1fr]">
                                    <div className="space-y-4">
                                            <SettingsCard
                                                title={text('اختر قالب الفاتورة', 'Choose invoice template')}
                                                description={text('اختر التصميم الأساسي لفواتير البيع. الاختيار يستخدم في الطباعة الفعلية.', 'Choose the sales invoice layout used by actual printing.')}
                                                icon={FileText}
                                            >
                                                <div className="grid gap-3 sm:grid-cols-4">
                                                    {([
                                                        ['professional', text('احترافي', 'Professional')],
                                                        ['classic', text('كلاسيكي', 'Classic')],
                                                        ['modern', text('مودرن', 'Modern')],
                                                        ['simple', text('بسيط', 'Simple')],
                                                    ] as const).map(([value, label]) => {
                                                        const active = settings.invoice_template === value;

                                                        return (
                                                            <button
                                                                type="button"
                                                                key={value}
                                                                onClick={() => updateSetting('invoice_template', value)}
                                                                className={[
                                                                    'group rounded-[13px] border p-2.5 text-start transition',
                                                                    active
                                                                        ? 'border-[var(--acs-accent)] bg-[var(--acs-accent-soft)] shadow-[0_0_0_1px_var(--acs-accent)]'
                                                                        : 'border-[var(--acs-line)] bg-[var(--acs-surface)] hover:border-[var(--acs-line-strong)]',
                                                                ].join(' ')}
                                                            >
                                                                <div className="ac-settings-paper relative h-[92px] overflow-hidden rounded-[9px] border border-[#e4ebf4] bg-white p-2.5">
                                                                    <div
                                                                        className={[
                                                                            'absolute inset-x-2.5 top-2 h-1.5 rounded-full',
                                                                            value === 'classic' ? 'bg-slate-700' : '',
                                                                        ].join(' ')}
                                                                        style={{
                                                                            backgroundColor: value === 'classic'
                                                                                ? undefined
                                                                                : settings.invoice_accent_color,
                                                                        }}
                                                                    />
                                                                    <div className="mt-4 flex items-start justify-between gap-2">
                                                                        <div
                                                                            className="size-4 rounded-[4px]"
                                                                            style={{ backgroundColor: settings.invoice_accent_color + '20' }}
                                                                        />
                                                                        <div className="w-10 space-y-1">
                                                                            <div className="h-1 rounded bg-slate-200" />
                                                                            <div className="h-1 rounded bg-slate-100" />
                                                                        </div>
                                                                    </div>
                                                                    <div className="mt-3 space-y-1.5">
                                                                        <div className="h-1.5 rounded bg-slate-100" />
                                                                        <div className="h-1.5 rounded bg-slate-100" />
                                                                        <div
                                                                            className="h-1.5 w-2/3 rounded"
                                                                            style={{ backgroundColor: settings.invoice_accent_color + '25' }}
                                                                        />
                                                                    </div>
                                                                </div>
                                                                <div className="mt-2 flex items-center justify-between">
                                                                    <span className="text-[10px] font-semibold text-[var(--acs-text)]">{label}</span>
                                                                    {active && (
                                                                        <span
                                                                            className="flex size-4 items-center justify-center rounded-full text-[9px] text-white"
                                                                            style={{ backgroundColor: settings.invoice_accent_color }}
                                                                        >
                                                                            ✓
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            </button>
                                                        );
                                                    })}
                                                </div>
                                            </SettingsCard>

                                            <div className="grid gap-4 md:grid-cols-2">
                                                <SettingsCard
                                                    title={text('قالب أمر الشراء', 'Purchase document template')}
                                                    description={text('قالب طباعة فواتير وأوامر الشراء.', 'Template for purchase invoices and purchase documents.')}
                                                    icon={ShoppingCart}
                                                >
                                                    <div className="grid grid-cols-[96px_1fr] items-center gap-4">
                                                        <div className="ac-settings-paper rounded-[10px] border border-[#e4ebf4] bg-white p-2 shadow-sm">
                                                            <div
                                                                className="h-1.5 w-12 rounded"
                                                                style={{ backgroundColor: settings.invoice_accent_color }}
                                                            />
                                                            <div className="mt-3 space-y-1.5">
                                                                <div className="h-1 rounded bg-slate-200" />
                                                                <div className="h-1 rounded bg-slate-100" />
                                                                <div className="h-1 rounded bg-slate-100" />
                                                            </div>
                                                        </div>
                                                        <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                            {text('القالب', 'Template')}
                                                            <Select
                                                                className={input}
                                                                value={settings.purchase_template}
                                                                onChange={event => updateSetting(
                                                                    'purchase_template',
                                                                    event.target.value as WorkspaceSettings['purchase_template'],
                                                                )}
                                                            >
                                                                <option value="professional">{text('احترافي', 'Professional')}</option>
                                                                <option value="classic">{text('كلاسيكي', 'Classic')}</option>
                                                                <option value="modern">{text('مودرن', 'Modern')}</option>
                                                                <option value="simple">{text('بسيط', 'Simple')}</option>
                                                            </Select>
                                                        </label>
                                                    </div>
                                                </SettingsCard>

                                                <SettingsCard
                                                    title={text('قالب الإيصال', 'Receipt template')}
                                                    description={text('قالب طباعة سندات القبض والصرف.', 'Template for receipt and payment vouchers.')}
                                                    icon={ReceiptText}
                                                >
                                                    <div className="grid grid-cols-[96px_1fr] items-center gap-4">
                                                        <div className="ac-settings-paper rounded-[10px] border border-[#e4ebf4] bg-white p-2 shadow-sm">
                                                            <div
                                                                className="mx-auto size-5 rounded-full"
                                                                style={{ backgroundColor: settings.invoice_accent_color + '20' }}
                                                            />
                                                            <div className="mt-2 h-1.5 rounded bg-slate-200" />
                                                            <div
                                                                className="mx-auto mt-2 h-4 w-2/3 rounded"
                                                                style={{ backgroundColor: settings.invoice_accent_color + '18' }}
                                                            />
                                                        </div>
                                                        <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                            {text('القالب', 'Template')}
                                                            <Select
                                                                className={input}
                                                                value={settings.receipt_template}
                                                                onChange={event => updateSetting(
                                                                    'receipt_template',
                                                                    event.target.value as WorkspaceSettings['receipt_template'],
                                                                )}
                                                            >
                                                                <option value="professional">{text('احترافي', 'Professional')}</option>
                                                                <option value="classic">{text('كلاسيكي', 'Classic')}</option>
                                                                <option value="modern">{text('مودرن', 'Modern')}</option>
                                                                <option value="simple">{text('بسيط', 'Simple')}</option>
                                                            </Select>
                                                        </label>
                                                    </div>
                                                </SettingsCard>
                                            </div>

                                        <div className="grid items-start gap-4 lg:grid-cols-2">
                                        <SettingsCard
                                            title={text('ترقيم الفواتير والمستندات', 'Invoice & document numbering')}
                                            description={text('هذه البادئات والأرقام تستخدم فعلياً عند إنشاء مستندات جديدة.', 'These prefixes and counters are used for new documents.')}
                                            icon={Hash}
                                        >
                                            <div className="space-y-3">
                                                <div className="grid grid-cols-[1fr_110px] gap-3">
                                                    <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                        {text('بادئة فواتير البيع', 'Sales prefix')}
                                                        <input className={input} value={settings.invoice_prefix} onChange={event => updateSetting('invoice_prefix', event.target.value.toUpperCase())} />
                                                    </label>
                                                    <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                        {text('رقم البداية', 'Start')}
                                                        <input type="number" min={1} className={input} value={settings.invoice_start_number} onChange={event => updateSetting('invoice_start_number', Math.max(1, Number(event.target.value) || 1))} />
                                                    </label>
                                                </div>
                                                <div className="grid grid-cols-[1fr_110px] gap-3">
                                                    <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                        {text('بادئة الشراء', 'Purchase prefix')}
                                                        <input className={input} value={settings.purchase_prefix} onChange={event => updateSetting('purchase_prefix', event.target.value.toUpperCase())} />
                                                    </label>
                                                    <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                        {text('رقم البداية', 'Start')}
                                                        <input type="number" min={1} className={input} value={settings.purchase_start_number} onChange={event => updateSetting('purchase_start_number', Math.max(1, Number(event.target.value) || 1))} />
                                                    </label>
                                                </div>
                                                <div className="grid grid-cols-2 gap-3">
                                                    <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                        {text('بادئة المقبوض', 'Receipt prefix')}
                                                        <input className={input} value={settings.receipt_prefix} onChange={event => updateSetting('receipt_prefix', event.target.value.toUpperCase())} />
                                                    </label>
                                                    <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                        {text('بادئة الدفع', 'Payment prefix')}
                                                        <input className={input} value={settings.payment_prefix} onChange={event => updateSetting('payment_prefix', event.target.value.toUpperCase())} />
                                                    </label>
                                                </div>
                                                <div className="rounded-[12px] border border-[var(--acs-line)] bg-[var(--acs-bg)] p-3">
                                                    <p className="text-[10px] font-semibold text-[var(--acs-text)]">
                                                        {text('منشئ الترقيم', 'Number builder')}
                                                    </p>
                                                    <p className="mb-3 mt-1 text-[9px] leading-5 text-[var(--acs-text-muted)]">
                                                        {text('رتّب مكوّنات الرقم (بادئة، تاريخ، فاصل، رقم متسلسل) وشاهد النتيجة فوراً.', 'Arrange the parts of the number (prefix, date, delimiter, running number) and see the result right away.')}
                                                    </p>
                                                    <SerialNumberBuilder
                                                        ar={ar}
                                                        rows={[
                                                            { patternKey: 'invoice_number_pattern', label: text('فاتورة البيع', 'Sales invoice'), prefix: settings.invoice_prefix, sequence: settings.invoice_start_number, pattern: settings.invoice_number_pattern },
                                                            { patternKey: 'purchase_number_pattern', label: text('فاتورة الشراء', 'Purchase invoice'), prefix: settings.purchase_prefix, sequence: settings.purchase_start_number, pattern: settings.purchase_number_pattern },
                                                            { patternKey: 'receipt_number_pattern', label: text('المقبوض', 'Receipt'), prefix: settings.receipt_prefix, sequence: 1, pattern: settings.receipt_number_pattern },
                                                            { patternKey: 'payment_number_pattern', label: text('الدفعة', 'Payment'), prefix: settings.payment_prefix, sequence: 1, pattern: settings.payment_number_pattern },
                                                        ]}
                                                        onPattern={(key, pattern) => updateSetting(key as 'invoice_number_pattern', pattern)}
                                                        onPrefix={(key, prefix) => updateSetting(key.replace('_number_pattern', '_prefix') as 'invoice_prefix', prefix)}
                                                    />
                                                </div>
                                            </div>
                                        </SettingsCard>

                                            <div className="space-y-4">
                                        <SettingsCard
                                            title={text('إعدادات الطباعة', 'Print settings')}
                                            description={text('حجم الورق والهوامش وموقع هوية المؤسسة في المستند.', 'Paper size, margins and organization identity position.')}
                                            icon={Printer}
                                        >
                                            <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                {text('حجم الورق', 'Paper size')}
                                                <Select className={input} value={settings.print_paper_size} onChange={event => updateSetting('print_paper_size', event.target.value as WorkspaceSettings['print_paper_size'])}>
                                                    <option value="a4">A4 (210 × 297 mm)</option>
                                                    <option value="letter">Letter (216 × 279 mm)</option>
                                                </Select>
                                            </label>
                                            <label className="mt-4 block text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                {text('هوامش الطباعة', 'Print margins')}
                                                <Select className={input} value={settings.print_margins} onChange={event => updateSetting('print_margins', event.target.value as WorkspaceSettings['print_margins'])}>
                                                    <option value="normal">{text('عادية', 'Normal')}</option>
                                                    <option value="compact">{text('ضيقة', 'Compact')}</option>
                                                </Select>
                                            </label>
                                            <p className="mt-4 text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                {text('موقع الهوية', 'Brand position')}
                                            </p>
                                            <div className="mt-2 grid grid-cols-3 gap-2">
                                                {([
                                                    ['start', text('بداية', 'Start')],
                                                    ['center', text('وسط', 'Center')],
                                                    ['end', text('نهاية', 'End')],
                                                ] as const).map(([value, label]) => (
                                                    <button
                                                        key={value}
                                                        type="button"
                                                        onClick={() => updateSetting('logo_position', value)}
                                                        className={[
                                                            'rounded-[10px] border p-3 text-[10px] font-semibold transition',
                                                            settings.logo_position === value
                                                                ? 'border-[var(--acs-accent)] bg-[var(--acs-accent-soft)] text-[var(--acs-accent)]'
                                                                : 'border-[var(--acs-line)] bg-[var(--acs-surface)] text-[var(--acs-text-soft)]',
                                                        ].join(' ')}
                                                    >
                                                        {label}
                                                    </button>
                                                ))}
                                            </div>
                                        </SettingsCard>

                                        <SettingsCard
                                            title={text('المحتوى والمظهر', 'Content & appearance')}
                                            description={text('الخيارات التالية تتحكم فعلياً بما يظهر في المستند المطبوعة.', 'These options control what is actually rendered on printed documents.')}
                                            icon={Image}
                                        >
                                            <SettingRow label={text('إظهار اسم/شعار المؤسسة', 'Show organization brand')} checked={settings.show_invoice_logo} onChange={() => updateSetting('show_invoice_logo', !settings.show_invoice_logo)} />
                                            <SettingRow label={text('إظهار معلومات التواصل', 'Show contact information')} checked={settings.show_invoice_contact} onChange={() => updateSetting('show_invoice_contact', !settings.show_invoice_contact)} />
                                            <SettingRow label={text('إظهار الرقم الضريبي', 'Show tax number')} checked={settings.show_invoice_tax_number} onChange={() => updateSetting('show_invoice_tax_number', !settings.show_invoice_tax_number)} />
                                            <SettingRow label={text('إظهار خانة الملاحظات', 'Show notes')} checked={settings.show_invoice_notes} onChange={() => updateSetting('show_invoice_notes', !settings.show_invoice_notes)} />

                                            <div className="mt-4 border-t border-[var(--acs-line-soft)] pt-4">
                                                <p className="text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                    {text('لون هوية المستند', 'Document accent color')}
                                                </p>
                                                <div className="mt-3 flex flex-wrap items-center gap-2.5">
                                                    {['#7C3AED','#EC407A','#EF4444','#10B981','#14B8A6','#2563EB','#334155'].map(color => (
                                                        <button
                                                            key={color}
                                                            type="button"
                                                            aria-label={color}
                                                            onClick={() => updateSetting('invoice_accent_color', color)}
                                                            className={[
                                                                'size-7 rounded-full border-2 border-[var(--acs-surface)] shadow-[0_0_0_1px_var(--acs-line-strong)] transition',
                                                                settings.invoice_accent_color.toUpperCase() === color
                                                                    ? 'ring-2 ring-[var(--acs-accent)] ring-offset-2 ring-offset-[var(--acs-surface)]'
                                                                    : '',
                                                            ].join(' ')}
                                                            style={{ backgroundColor: color }}
                                                        />
                                                    ))}
                                                    <input
                                                        type="color"
                                                        value={settings.invoice_accent_color}
                                                        onChange={event => updateSetting('invoice_accent_color', event.target.value.toUpperCase())}
                                                        className="size-8 cursor-pointer rounded border-0 bg-transparent p-0"
                                                        title={text('لون مخصص', 'Custom color')}
                                                    />
                                                    <input
                                                        value={settings.invoice_accent_color}
                                                        onChange={event => {
                                                            const value = event.target.value.toUpperCase();
                                                            if (/^#[0-9A-F]{0,6}$/.test(value)) {
                                                                updateSetting('invoice_accent_color', value);
                                                            }
                                                        }}
                                                        className="h-9 w-24 rounded-[9px] border border-[var(--acs-line)] bg-[var(--acs-control)] px-2 text-center text-[10px] font-semibold text-[var(--acs-text)] outline-none"
                                                        dir="ltr"
                                                    />
                                                </div>
                                            </div>
                                        </SettingsCard>
                                            </div>
                                        </div>

                                        <div className="grid items-start gap-4 lg:grid-cols-2">
                                        <SettingsCard
                                            title={text('الملاحظات والتذييل', 'Notes & footer')}
                                            description={text('النص الافتراضي الذي يظهر أسفل الفواتير والمستندات.', 'Default text rendered at the bottom of invoices and documents.')}
                                            icon={FileText}
                                        >
                                            <textarea
                                                className={input + ' min-h-28 resize-y py-3'}
                                                maxLength={1200}
                                                value={settings.invoice_footer}
                                                onChange={event => updateSetting('invoice_footer', event.target.value)}
                                            />
                                            <div className="mt-2 flex items-center justify-between text-[9px] text-[var(--acs-text-muted)]">
                                                <span>{text('يظهر فقط عند وجود نص.', 'Rendered only when text is present.')}</span>
                                                <span>{settings.invoice_footer.length}/1200</span>
                                            </div>
                                        </SettingsCard>

                                        <SettingsCard
                                            title={text('الأعمدة الظاهرة في الفاتورة', 'Visible invoice columns')}
                                            description={text('اختر الأعمدة التي ستظهر فعلياً في جدول بنود الفاتورة عند الطباعة.', 'Choose the columns rendered in the printed invoice lines table.')}
                                            icon={Eye}
                                        >
                                            <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                                {invoiceColumnOptions.map(([value, label]) => {
                                                    const active = settings.invoice_columns.includes(value);

                                                    return (
                                                        <button
                                                            key={value}
                                                            type="button"
                                                            onClick={() => toggleArrayValue('invoice_columns', value)}
                                                            className={[
                                                                'rounded-[10px] border px-3 py-2.5 text-[10px] font-semibold transition',
                                                                active
                                                                    ? 'border-[var(--acs-accent)] bg-[var(--acs-accent-soft)] text-[var(--acs-accent)]'
                                                                    : 'border-[var(--acs-line)] bg-[var(--acs-surface)] text-[var(--acs-text-muted)]',
                                                            ].join(' ')}
                                                        >
                                                            {active ? '✓ ' : ''}{label}
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </SettingsCard>
                                        </div>
                                    </div>

                                    <div className="xl:sticky xl:top-4">
                                        <SettingsCard
                                            title={text('قالب الفاتورة الحالي', 'Current invoice template')}
                                            description={text('معاينة مباشرة قريبة من شكل الطباعة النهائي.', 'Live preview close to the final printed output.')}
                                            icon={Eye}
                                        >
                                            <div className="rounded-[14px] border border-[var(--acs-line)] bg-[var(--acs-surface-soft)] p-3 sm:p-4">
                                                <div className="ac-settings-paper mx-auto min-h-[455px] max-w-[390px] bg-white p-5 text-[#17386d] shadow-[0_8px_30px_rgba(24,50,90,.09)]">
                                                    <div
                                                        className={[
                                                            'flex gap-4',
                                                            settings.logo_position === 'center'
                                                                ? 'flex-col items-center text-center'
                                                                : settings.logo_position === 'end'
                                                                    ? 'flex-row-reverse items-start justify-between text-end'
                                                                    : 'items-start justify-between',
                                                        ].join(' ')}
                                                    >
                                                        <div>
                                                            {settings.show_invoice_logo && (
                                                                settings.logo_url
                                                                    ? (
                                                                        <img
                                                                            src={settings.logo_url}
                                                                            alt={settings.trade_name || workspaceName}
                                                                            className="mb-2 max-h-12 max-w-[130px] object-contain"
                                                                        />
                                                                    )
                                                                    : (
                                                                        <div
                                                                            className="mb-2 flex size-10 items-center justify-center rounded-[11px] text-lg font-extrabold text-white"
                                                                            style={{ backgroundColor: settings.invoice_accent_color }}
                                                                        >
                                                                            {(settings.trade_name || workspaceName).charAt(0).toUpperCase()}
                                                                        </div>
                                                                    )
                                                            )}
                                                            <strong
                                                                className="block text-sm font-extrabold"
                                                                style={{ color: settings.invoice_accent_color }}
                                                            >
                                                                {settings.trade_name || workspaceName}
                                                            </strong>
                                                            {settings.show_invoice_contact && (
                                                                <p className="mt-1 text-[7px] leading-3 text-slate-500">
                                                                    {[settings.phone, settings.support_email].filter(Boolean).join(' · ')}
                                                                </p>
                                                            )}
                                                        </div>
                                                        <div>
                                                            <strong className="text-[11px]">{text('فاتورة ضريبية', 'Tax invoice')}</strong>
                                                            <p className="mt-1 text-[7px] text-slate-400">
                                                                {previewNumberPattern(
                                                                    settings.invoice_number_pattern,
                                                                    settings.invoice_prefix,
                                                                    settings.invoice_start_number,
                                                                )}
                                                            </p>
                                                        </div>
                                                    </div>

                                                    <div className="my-4 grid grid-cols-2 gap-3 rounded-[8px] bg-slate-50 p-2.5 text-[7px]">
                                                        <div>
                                                            <span className="text-slate-400">{text('التاريخ', 'Date')}</span>
                                                            <strong className="mt-0.5 block">20/09/2026</strong>
                                                        </div>
                                                        <div>
                                                            <span className="text-slate-400">{text('العميل', 'Customer')}</span>
                                                            <strong className="mt-0.5 block">{text('عميل تجريبي', 'Sample customer')}</strong>
                                                        </div>
                                                    </div>

                                                    <div className="overflow-hidden rounded-[7px] border border-slate-200">
                                                        <div className="grid grid-cols-[30px_1.6fr_.55fr_.8fr_.8fr] bg-slate-50 px-2 py-2 text-[6px] font-semibold text-slate-500">
                                                            <span>#</span>
                                                            <span>{text('الوصف', 'Description')}</span>
                                                            <span>{text('الكمية', 'Qty')}</span>
                                                            <span>{text('سعر الوحدة', 'Unit price')}</span>
                                                            <span>{text('المجموع', 'Total')}</span>
                                                        </div>
                                                        {[
                                                            [text('خدمة محاسبية شهرية', 'Monthly accounting service'), '1', '200.00', '200.00'],
                                                            [text('دعم فني', 'Technical support'), '1', '100.00', '100.00'],
                                                        ].map((row, index) => (
                                                            <div key={index} className="grid grid-cols-[30px_1.6fr_.55fr_.8fr_.8fr] border-t border-slate-100 px-2 py-2 text-[6px]">
                                                                <span>{index + 1}</span>
                                                                <span>{row[0]}</span>
                                                                <span>{row[1]}</span>
                                                                <span>{row[2]}</span>
                                                                <span>{row[3]}</span>
                                                            </div>
                                                        ))}
                                                    </div>

                                                    <div className="mt-4 ms-auto w-[190px] space-y-1.5 text-[7px]">
                                                        <div className="flex justify-between"><span>{text('المجموع الفرعي', 'Subtotal')}</span><strong>300.00</strong></div>
                                                        <div className="flex justify-between"><span>{text('الخصم', 'Discount')}</span><strong>0.00</strong></div>
                                                        <div className="flex justify-between"><span>{text('الضريبة', 'Tax')}</span><strong>45.00</strong></div>
                                                        <div className="border-t border-slate-200 pt-1.5">
                                                            <div className="flex justify-between text-[8px]">
                                                                <strong>{text('الإجمالي', 'Total')}</strong>
                                                                <strong style={{ color: settings.invoice_accent_color }}>
                                                                    345.00 {settings.currency}
                                                                </strong>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    {settings.show_invoice_tax_number && settings.vat_number && (
                                                        <p className="mt-5 text-[6px] text-slate-400">
                                                            {text('الرقم الضريبي', 'VAT')}: {settings.vat_number}
                                                        </p>
                                                    )}

                                                    {settings.show_invoice_notes && settings.invoice_footer && (
                                                        <div className="mt-5 border-t border-slate-100 pt-3 text-center text-[6px] leading-3 text-slate-400">
                                                            {settings.invoice_footer}
                                                        </div>
                                                    )}
                                                </div>
                                            </div>
                                            <div className="mt-3 flex items-center justify-between gap-3">
                                                <span className="text-[10px] text-[var(--acs-text-muted)]">
                                                    {text('المعاينة تتحدث فوراً قبل الحفظ.', 'Preview updates instantly before saving.')}
                                                </span>
                                                <span className="inline-flex items-center gap-1 text-[10px] font-semibold text-[var(--acs-accent)]">
                                                    <Eye size={13} />
                                                    {text('معاينة مباشرة', 'Live preview')}
                                                </span>
                                            </div>
                                        </SettingsCard>
                                    </div>
                                </div>
                            )}

                            {section === 'users' && (
                                <div className="space-y-6">
                                    <div className="space-y-3">
                                        <div>
                                            <h2 className="flex items-center gap-2 text-sm font-bold text-[var(--acs-text)]">
                                                <ShieldCheck size={17} className="text-[var(--acs-accent)]" />
                                                {text('الأدوار والصلاحيات', 'Roles & permissions')}
                                            </h2>
                                            <p className="mt-1 text-[10px] text-[var(--acs-text-muted)]">
                                                {text('أنشئ أدوارًا مخصصة وحدد بدقة من يصل لكل جزء من النظام.', 'Create custom roles and control precisely who can access each area.')}
                                            </p>
                                        </div>

                                        {activeOrganization?.role === 'owner' ? (
                                            <RolesPanel customizationTab={<CustomizationPanel />} />
                                        ) : (
                                            <div className="rounded-[14px] border border-[var(--acs-line)] bg-[var(--acs-surface)] p-4 text-[11px] leading-6 text-[var(--acs-text-soft)]">
                                                {text(
                                                    'إدارة الأدوار محصورة بمالك مساحة العمل. يمكنك كمدير إدارة الإعدادات والمستخدمين ضمن صلاحياتك الحالية.',
                                                    'Role management is restricted to the workspace owner. Admins can manage settings and users within their current permissions.',
                                                )}
                                            </div>
                                        )}
                                    </div>
                                </div>
                            )}

                            {section === 'notifications' && (
                                <div className="space-y-4">
                                    <div className="grid items-stretch gap-4 lg:grid-cols-2">
                                        <SettingsCard title={text('تنبيهات هذا الجهاز', 'This device notifications')} description={text('إشعارات المتصفح الفورية على هذا الجهاز فقط.', 'Instant browser notifications on this device only.')} icon={Bell}>
                                            <div className="flex items-center justify-between gap-4">
                                                <div className="min-w-0">
                                                    <span className={[
                                                        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[10px] font-bold',
                                                        deviceNotifications
                                                            ? 'border-emerald-400/30 bg-emerald-500/10 text-emerald-600'
                                                            : 'border-[var(--acs-line)] bg-[var(--acs-bg)] text-[var(--acs-text-muted)]',
                                                    ].join(' ')}>
                                                        <span className={['size-1.5 rounded-full', deviceNotifications ? 'bg-emerald-500' : 'bg-[var(--acs-text-muted)]'].join(' ')} />
                                                        {deviceNotifications ? text('مفعلة', 'Enabled') : text('متوقفة', 'Disabled')}
                                                    </span>
                                                    <p className="mt-2 text-[10px] leading-5 text-[var(--acs-text-muted)]">
                                                        {text('يخص هذا المتصفح والجهاز الحالي، ويتطلب موافقتك على إذن الإشعارات.', 'Applies to this browser and device and needs your notification permission.')}
                                                    </p>
                                                </div>
                                                <Toggle checked={deviceNotifications} onChange={() => void toggleDeviceNotifications()} />
                                            </div>
                                        </SettingsCard>

                                        <SettingsCard title={text('تذكير الاستحقاقات', 'Due reminders')} description={text('متى ينبهك النظام قبل موعد الاستحقاق.', 'When the system alerts you before a due date.')} icon={CalendarDays}>
                                            <label className="block text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                                {text('قبل الاستحقاق بـ (أيام)', 'Days before due date')}
                                                <input type="number" min={0} max={30} className={input} value={settings.reminder_days} onChange={event => updateSetting('reminder_days', Math.min(30, Math.max(0, Number(event.target.value) || 0)))} />
                                            </label>
                                            <p className="mt-2 text-[10px] text-[var(--acs-text-muted)]">
                                                {text('0 = التنبيه يوم الاستحقاق فقط.', '0 = alert on the due date only.')}
                                            </p>
                                        </SettingsCard>
                                    </div>

                                    <NotificationRulesPanel
                                        ar={ar}
                                    />
                                </div>
                            )}

                            {section === 'integrations' && (
                                <div className="space-y-6">
                                    {canAdminMcp ? (
                                        <McpHubPanel />
                                    ) : (
                                        <div className="rounded-[14px] border border-[var(--acs-line)] bg-[var(--acs-surface)] p-4 text-[11px] leading-6 text-[var(--acs-text-soft)]">
                                            {text('إدارة MCP Hub تتطلب صلاحية إدارة الذكاء الاصطناعي.', 'Managing MCP Hub requires the AI administration permission.')}
                                        </div>
                                    )}
                                </div>
                            )}

                            {section === 'security' && (
                                <SecurityPanel
                                    ar={ar}
                                    canManageWorkspaceSecurity={['owner', 'admin'].includes(activeOrganization?.role ?? '')}
                                />
                            )}

                            {section === 'backup' && <BackupPanel ar={ar} canManage={['owner', 'admin'].includes(activeOrganization?.role ?? '')} canRestore={activeOrganization?.role === 'owner'} />}

                            {section === 'billing' && (
                                <>
                                    <BillingPanel />
                                    <ManualPaymentRequestLauncher embedded />
                                </>
                            )}

                            {section === 'appearance' && (
                                <div className="space-y-4">
                                    <SettingsCard
                                        title={text('الثيم', 'Theme')}
                                        description={text('اختر مظهر الواجهة. يُحفظ على حسابك ويُطبّق فورًا.', 'Choose the interface look. Saved to your account and applied instantly.')}
                                        icon={Palette}
                                    >
                                        <div className="grid gap-4 md:grid-cols-3">
                                            {([
                                                ['light', text('فاتح', 'Light'), text('مريح للعمل نهارًا', 'Comfortable in daylight')],
                                                ['dark', text('داكن', 'Dark'), text('يريح العين ليلًا', 'Easy on the eyes at night')],
                                                ['system', text('تلقائي', 'System'), text('يتبع إعداد جهازك', 'Follows your device')],
                                            ] as const).map(([value, label, hint]) => {
                                                const selected = profilePreferences.theme === value;
                                                const mock = (dark: boolean) => (
                                                    <div className={['flex h-full w-full gap-1.5 p-2', dark ? 'bg-[#0f172a]' : 'bg-[#f4f7fb]'].join(' ')}>
                                                        <div className={['flex w-6 flex-col gap-1 rounded-[6px] p-1', dark ? 'bg-[#1e293b]' : 'bg-white'].join(' ')}>
                                                            <span className="h-1.5 rounded bg-[#2f7df4]" />
                                                            <span className={['h-1 rounded', dark ? 'bg-slate-600' : 'bg-slate-200'].join(' ')} />
                                                            <span className={['h-1 rounded', dark ? 'bg-slate-600' : 'bg-slate-200'].join(' ')} />
                                                            <span className={['h-1 rounded', dark ? 'bg-slate-600' : 'bg-slate-200'].join(' ')} />
                                                        </div>
                                                        <div className="flex flex-1 flex-col gap-1.5">
                                                            <div className={['h-3 rounded-[5px]', dark ? 'bg-[#1e293b]' : 'bg-white'].join(' ')} />
                                                            <div className="grid flex-1 grid-cols-2 gap-1.5">
                                                                <div className={['rounded-[5px] p-1', dark ? 'bg-[#1e293b]' : 'bg-white'].join(' ')}>
                                                                    <span className="block h-1.5 w-1/2 rounded bg-[#2f7df4]" />
                                                                    <span className={['mt-1 block h-1 rounded', dark ? 'bg-slate-600' : 'bg-slate-200'].join(' ')} />
                                                                </div>
                                                                <div className={['rounded-[5px] p-1', dark ? 'bg-[#1e293b]' : 'bg-white'].join(' ')}>
                                                                    <span className="block h-1.5 w-2/3 rounded bg-emerald-500" />
                                                                    <span className={['mt-1 block h-1 rounded', dark ? 'bg-slate-600' : 'bg-slate-200'].join(' ')} />
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                );

                                                return (
                                                    <button
                                                        key={value}
                                                        type="button"
                                                        onClick={() => void changeProfilePreferences({ theme: value })}
                                                        className={[
                                                            'group rounded-[16px] border p-3 text-start transition',
                                                            selected
                                                                ? 'border-[var(--acs-accent)] bg-[var(--acs-accent-soft)] shadow-[0_0_0_3px_var(--acs-accent-soft)]'
                                                                : 'border-[var(--acs-line)] hover:border-[var(--acs-line-strong)]',
                                                        ].join(' ')}
                                                    >
                                                        <div className="relative h-32 overflow-hidden rounded-[11px] border border-[var(--acs-line)]">
                                                            {value === 'system' ? (
                                                                <>
                                                                    <div className="absolute inset-0">{mock(false)}</div>
                                                                    <div className="absolute inset-0 [clip-path:polygon(100%_0,100%_100%,0_100%)]">{mock(true)}</div>
                                                                </>
                                                            ) : mock(value === 'dark')}
                                                            {selected && (
                                                                <span className="absolute end-2 top-2 flex size-5 items-center justify-center rounded-full bg-[var(--acs-accent)] text-white shadow">
                                                                    <CheckCircle2 size={13} />
                                                                </span>
                                                            )}
                                                        </div>
                                                        <strong className="mt-3 block text-xs text-[var(--acs-text)]">{label}</strong>
                                                        <span className="mt-0.5 block text-[10px] text-[var(--acs-text-muted)]">{hint}</span>
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </SettingsCard>

                                    <div className="grid items-stretch gap-4 lg:grid-cols-2">
                                        <SettingsCard title={text('كثافة العرض', 'Display density')} description={text('تحكم بمقدار المسافات في الجداول والقوائم.', 'Control spacing in tables and lists.')} icon={Grid2X2}>
                                            <div className="grid grid-cols-2 gap-3">
                                                {([
                                                    ['comfortable', text('مريح', 'Comfortable'), 'gap-2'],
                                                    ['compact', text('مضغوط', 'Compact'), 'gap-1'],
                                                ] as const).map(([value, label, gap]) => {
                                                    const selected = profilePreferences.density === value;

                                                    return (
                                                        <button
                                                            key={value}
                                                            type="button"
                                                            onClick={() => void changeProfilePreferences({ density: value })}
                                                            className={[
                                                                'rounded-[14px] border p-3 text-start transition',
                                                                selected
                                                                    ? 'border-[var(--acs-accent)] bg-[var(--acs-accent-soft)]'
                                                                    : 'border-[var(--acs-line)] hover:border-[var(--acs-line-strong)]',
                                                            ].join(' ')}
                                                        >
                                                            <div className={['flex flex-col rounded-[9px] bg-[var(--acs-surface-soft)] p-2', gap].join(' ')}>
                                                                {[0, 1, 2, 3].map(row => (
                                                                    <span key={row} className={['block rounded bg-[var(--acs-line-strong)]', value === 'compact' ? 'h-1.5' : 'h-2.5'].join(' ')} />
                                                                ))}
                                                            </div>
                                                            <span className={['mt-2 flex items-center justify-between text-xs font-semibold', selected ? 'text-[var(--acs-accent)]' : 'text-[var(--acs-text)]'].join(' ')}>
                                                                {label}
                                                                {selected && <CheckCircle2 size={14} />}
                                                            </span>
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </SettingsCard>

                                        <SettingsCard title={text('التفاعل والقوائم', 'Motion & lists')} description={text('تفضيلات عرض شخصية.', 'Personal display preferences.')} icon={Settings2}>
                                            <SettingRow
                                                label={text('تقليل الحركة', 'Reduce motion')}
                                                description={text('يقلل الحركات والانتقالات في الواجهة.', 'Reduces animations and transitions in the interface.')}
                                                checked={profilePreferences.reduced_motion}
                                                onChange={() => void changeProfilePreferences({ reduced_motion: ! profilePreferences.reduced_motion })}
                                            />
                                            <div className="pt-3">
                                                <p className="text-[11px] font-semibold text-[var(--acs-text-soft)]">{text('عدد العناصر في الصفحة', 'Items per page')}</p>
                                                <div className="mt-2 grid grid-cols-3 gap-1 rounded-[12px] border border-[var(--acs-line)] bg-[var(--acs-surface-soft)] p-1">
                                                    {[10, 25, 50].map(size => (
                                                        <button
                                                            key={size}
                                                            type="button"
                                                            onClick={() => void changeProfilePreferences({ page_size: size })}
                                                            className={[
                                                                'rounded-[9px] py-2 text-xs font-bold transition',
                                                                profilePreferences.page_size === size
                                                                    ? 'bg-[var(--acs-accent)] text-white shadow-sm'
                                                                    : 'text-[var(--acs-text-muted)] hover:text-[var(--acs-text)]',
                                                            ].join(' ')}
                                                        >
                                                            {size}
                                                        </button>
                                                    ))}
                                                </div>
                                            </div>
                                        </SettingsCard>
                                    </div>
                                </div>
                            )}

                            <div className="sticky bottom-0 z-20 mt-5 flex items-center gap-3 border-t border-[var(--acs-line)] bg-[var(--acs-bg)]/95 py-3 backdrop-blur">
                                <div className="min-w-0 text-[10px] text-[var(--acs-text-muted)]">
                                    {saving ? (
                                        <span className="inline-flex items-center gap-2 text-[var(--acs-accent)]">
                                            <span className="size-2 animate-pulse rounded-full bg-[var(--acs-accent)]" />
                                            {text('جارٍ الحفظ تلقائياً...', 'Saving automatically...')}
                                        </span>
                                    ) : message ? (
                                        <span className="inline-flex items-center gap-2 text-emerald-300">
                                            <CheckCircle2 size={14} />
                                            {message}
                                        </span>
                                    ) : (
                                        <span>
                                            {text(
                                                'أي تعديل تحفظه AccoNova تلقائياً.',
                                                'AccoNova saves every change automatically.',
                                            )}
                                        </span>
                                    )}
                                </div>
                            </div>
                        </section>

                        <aside className="lg:hidden">
                            <div className={panel + ' overflow-hidden p-2.5'}>
                                <div className="px-3 pb-3 pt-2">
                                    <p className="text-sm font-bold text-[var(--acs-text)]">
                                        {text('إعدادات الحساب', 'Account settings')}
                                    </p>
                                </div>
                                <nav className="space-y-1">
                                    {navItems.map(item => {
                                        const Icon = item.icon;
                                        const active = section === item.key;

                                        return (
                                            <button
                                                key={item.key}
                                                type="button"
                                                onClick={() => {
                                                    setSection(item.key);
                                                    setMessage('');
                                                    setError('');
                                                }}
                                                className={[
                                                    'flex w-full items-center gap-3 rounded-[11px] px-3 py-2.5 text-start text-xs font-semibold transition',
                                                    active
                                                        ? 'bg-[var(--acs-accent-soft)] text-[var(--acs-accent)]'
                                                        : 'text-[var(--acs-text)] hover:bg-[var(--acs-surface-soft)]',
                                                ].join(' ')}
                                            >
                                                <Icon size={16} />
                                                <span className="flex-1">{item.label}</span>
                                            </button>
                                        );
                                    })}
                                </nav>
                            </div>
                        </aside>
                    </div>
                </div>
            </main>
        </AppShell>
    );
}
