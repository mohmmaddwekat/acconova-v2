import { Languages, Monitor, Moon, Sun } from 'lucide-react';
import { useEffect, useState } from 'react';

import { useLocale } from '@/lib/i18n';
import { setLocale } from '@/lib/locale';
import {
    applySavedTheme,
    persistLocalePreference,
    persistThemePreference,
    type ProfilePreferences,
} from '@/lib/profilePreferences';

type Theme = ProfilePreferences['theme'];

const nextTheme: Record<Theme, Theme> = { light: 'dark', dark: 'system', system: 'light' };
const button = 'inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 text-xs font-bold shadow-sm hover:border-sky-400 dark:border-slate-700 dark:bg-slate-900';

/** Theme and language switches for the platform-admin top bar, next to the notification bell. */
export function AdminHeaderControls() {
    const ar = useLocale() === 'ar';
    const [theme, setTheme] = useState<Theme>('light');

    useEffect(() => {
        setTheme(applySavedTheme());
    }, []);

    const Icon = theme === 'dark' ? Moon : theme === 'system' ? Monitor : Sun;
    const label = theme === 'dark'
        ? (ar ? 'داكن' : 'Dark')
        : theme === 'system'
            ? (ar ? 'حسب الجهاز' : 'System')
            : (ar ? 'فاتح' : 'Light');

    return (
        <>
            <button
                type="button"
                title={ar ? 'المظهر' : 'Theme'}
                aria-label={`${ar ? 'المظهر' : 'Theme'}: ${label}`}
                onClick={() => {
                    const next = nextTheme[theme];

                    setTheme(next);
                    persistThemePreference(next);
                }}
                className={button}
            >
                <Icon size={15} />
                <span className="hidden sm:inline">{label}</span>
            </button>
            <button type="button" aria-label={ar ? 'Switch to English' : 'التبديل إلى العربية'} onClick={() => {
                    const next = ar ? 'en' : 'ar';

                    setLocale(next);
                    persistLocalePreference(next);
                }} className={button}>
                <Languages size={15} />
                {ar ? 'English' : 'العربية'}
            </button>
        </>
    );
}
