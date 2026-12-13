import {
    Bell,
    Building2,
    CreditCard,
    DatabaseBackup,
    FileText,
    Landmark,
    Languages,
    Link2,
    Palette,
    Settings2,
    ShieldCheck,
    UsersRound,
    WalletCards,
    type LucideIcon,
} from 'lucide-react';

export type SettingsSectionKey =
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

export type SettingsSectionItem = {
    key: SettingsSectionKey;
    label: string;
    icon: LucideIcon;
};

/** Sent by the navigation rail to ask the Settings page to open a section. */
export const SETTINGS_GOTO_EVENT = 'acconova:settings-goto';

/** Sent by the Settings page whenever its open section changes. */
export const SETTINGS_ACTIVE_EVENT = 'acconova:settings-active';

/** Single source of truth for the Settings sections, shared by the page and the rail. */
export function settingsSectionList(ar: boolean): SettingsSectionItem[] {
    const text = (arabic: string, english: string): string => (ar ? arabic : english);

    return [
        { key: 'general', label: text('عام', 'General'), icon: Settings2 },
        { key: 'organization', label: text('المؤسسة', 'Organization'), icon: Building2 },
        { key: 'finance', label: text('المالية', 'Finance'), icon: CreditCard },
        { key: 'payments', label: text('المدفوعات والبنوك', 'Payments & banking'), icon: Landmark },
        { key: 'invoices', label: text('الفواتير والطباعة', 'Invoices & printing'), icon: FileText },
        { key: 'users', label: text('المستخدمون والصلاحيات', 'Users & permissions'), icon: UsersRound },
        { key: 'language', label: text('اللغة والمنطقة', 'Language & region'), icon: Languages },
        { key: 'notifications', label: text('الإشعارات', 'Notifications'), icon: Bell },
        { key: 'integrations', label: text('التكاملات', 'Integrations'), icon: Link2 },
        { key: 'security', label: text('الأمان', 'Security'), icon: ShieldCheck },
        { key: 'backup', label: text('النسخ الاحتياطي', 'Backup'), icon: DatabaseBackup },
        { key: 'billing', label: text('الفوترة والاشتراك', 'Billing & subscription'), icon: WalletCards },
        { key: 'appearance', label: text('المظهر', 'Appearance'), icon: Palette },
    ];
}
