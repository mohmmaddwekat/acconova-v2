import { apiRequest } from '@/lib/http';
import {
    getLocale,
    setLocale,
    type Locale,
} from '@/lib/locale';

export type ProfilePreferences = {
    locale: Locale;
    timezone: string;
    date_format: 'numeric' | 'long';
    hour_cycle: 'h12' | 'h23';
    week_start: 'sunday' | 'monday' | 'saturday';
    density: 'comfortable' | 'compact';
    reduced_motion: boolean;
    page_size: number;
    theme: 'light' | 'dark' | 'system';
};

const storageKey = 'acconova.profile-preferences';

export function defaultProfilePreferences(): ProfilePreferences {
    return {
        locale: getLocale(),
        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
        date_format: 'numeric',
        hour_cycle: 'h12',
        week_start: 'sunday',
        density: 'comfortable',
        reduced_motion: false,
        page_size: 25,
        theme: 'light',
    };
}

function resolvedTheme(
    theme: ProfilePreferences['theme'],
): 'light' | 'dark' {
    if (
        theme ===
        'system'
    ) {
        return window.matchMedia(
            '(prefers-color-scheme: dark)',
        ).matches
            ? 'dark'
            : 'light';
    }

    return theme;
}

export function applyProfilePreferences(
    preferences: ProfilePreferences,
): void {
    if (
        typeof document ===
            'undefined'
        || typeof window ===
            'undefined'
    ) {
        return;
    }

    const root =
        document.documentElement;

    root.dataset.acTheme =
        preferences.theme;

    root.dataset.acResolvedTheme =
        resolvedTheme(
            preferences.theme,
        );

    root.dataset.acDensity =
        preferences.density;

    root.dataset.acReducedMotion =
        preferences.reduced_motion
            ? 'true'
            : 'false';

    root.style.colorScheme =
        root.dataset.acResolvedTheme;

    setLocale(
        preferences.locale,
    );

    try {
        localStorage.setItem(
            storageKey,
            JSON.stringify(
                preferences,
            ),
        );
    } catch {
        // Storage can be unavailable in private browsing. The DOM state still applies.
    }

    window.dispatchEvent(
        new CustomEvent<ProfilePreferences>(
            'acconova:profile-preferences',
            {
                detail:
                    preferences,
            },
        ),
    );
}

/**
 * Keep a language chosen in the header after a refresh. The app re-applies the
 * saved profile preferences on every load, so the choice must be written to
 * the cached copy at once and to the account, otherwise the old language wins.
 * The account copy is read first and only its language is changed, so theme,
 * density and the other preferences are never overwritten with defaults.
 */
export function persistLocalePreference(locale: Locale): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        localStorage.setItem(
            storageKey,
            JSON.stringify({
                ...(cachedProfilePreferences() ?? defaultProfilePreferences()),
                locale,
            }),
        );
    } catch {
        // Storage can be unavailable; the account copy below still saves it.
    }

    void apiRequest<{ settings: Partial<ProfilePreferences> | null }>('/api/profile/preferences')
        .then(response => {
            const preferences: ProfilePreferences = {
                ...defaultProfilePreferences(),
                ...response.settings,
                locale,
            };

            try {
                localStorage.setItem(storageKey, JSON.stringify(preferences));
            } catch {
                // Cached copy is optional.
            }

            return apiRequest('/api/profile/preferences', {
                method: 'PUT',
                body: JSON.stringify(preferences),
            });
        })
        .catch(() => undefined);
}

export function cachedProfilePreferences(): ProfilePreferences | null {
    if (
        typeof window ===
        'undefined'
    ) {
        return null;
    }

    try {
        const raw =
            localStorage.getItem(
                storageKey,
            );

        if (! raw) {
            return null;
        }

        const parsed =
            JSON.parse(
                raw,
            ) as Partial<ProfilePreferences>;

        return {
            ...defaultProfilePreferences(),
            ...parsed,
        };
    } catch {
        return null;
    }
}

export function bindSystemTheme(
    preferences: ProfilePreferences,
): () => void {
    if (
        typeof window ===
            'undefined'
        || preferences.theme !==
            'system'
    ) {
        return () => undefined;
    }

    const media =
        window.matchMedia(
            '(prefers-color-scheme: dark)',
        );

    const listener =
        (): void => {
            const root =
                document.documentElement;

            root.dataset.acResolvedTheme =
                media.matches
                    ? 'dark'
                    : 'light';

            root.style.colorScheme =
                root.dataset.acResolvedTheme;
        };

    media.addEventListener(
        'change',
        listener,
    );

    return () => {
        media.removeEventListener(
            'change',
            listener,
        );
    };
}

/**
 * Apply only the colour theme to the page. Used by screens outside the
 * workspace shell (the platform admin) that still have to follow the
 * theme the user chose.
 */
export function applySavedTheme(): ProfilePreferences['theme'] {
    const theme = (cachedProfilePreferences() ?? defaultProfilePreferences()).theme;

    applyThemeOnly(theme);

    return theme;
}

export function applyThemeOnly(theme: ProfilePreferences['theme']): void {
    if (typeof document === 'undefined' || typeof window === 'undefined') {
        return;
    }

    const root = document.documentElement;

    root.dataset.acTheme = theme;
    root.dataset.acResolvedTheme = resolvedTheme(theme);
    root.style.colorScheme = root.dataset.acResolvedTheme;
}

/** Save the chosen theme on this device and on the account, leaving every other preference as it was. */
export function persistThemePreference(theme: ProfilePreferences['theme']): void {
    applyThemeOnly(theme);

    try {
        localStorage.setItem(
            storageKey,
            JSON.stringify({
                ...(cachedProfilePreferences() ?? defaultProfilePreferences()),
                theme,
            }),
        );
    } catch {
        // The account copy below still saves it.
    }

    void apiRequest<{ settings: Partial<ProfilePreferences> | null }>('/api/profile/preferences')
        .then(response => apiRequest('/api/profile/preferences', {
            method: 'PUT',
            body: JSON.stringify({
                ...defaultProfilePreferences(),
                ...response.settings,
                theme,
            }),
        }))
        .catch(() => undefined);
}
