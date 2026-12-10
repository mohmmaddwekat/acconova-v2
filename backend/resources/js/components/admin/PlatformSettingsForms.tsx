import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Megaphone, Users } from 'lucide-react';
import { useState } from 'react';

export type PlatformSettingsData = {
    announcement: {
        enabled: boolean;
        message_ar: string;
        message_en: string;
        level: string;
        expires_at: string | null;
    };
    team_defaults: { commission_rate: string; commission_months: string; currency: string };
};

const card = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900';
const input = 'min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm outline-none transition focus:border-sky-500 focus:ring-2 focus:ring-sky-500/10 dark:border-slate-700 dark:bg-slate-950';
const primary = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-xl bg-sky-500 px-4 text-sm font-bold text-white shadow-sm transition hover:bg-sky-600 disabled:opacity-50';

function toLocalInput(value: string | null): string {
    if (! value) {
        return '';
    }

    const date = new Date(value);
    const pad = (number: number): string => String(number).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/**
 * Editable platform settings: the banner every user sees, and the defaults
 * used when adding company staff.
 */
export function PlatformSettingsForms({ settings }: { settings: PlatformSettingsData }) {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [announcement, setAnnouncement] = useState({ ...settings.announcement, expires_at: toLocalInput(settings.announcement.expires_at) });
    const [defaults, setDefaults] = useState(settings.team_defaults);
    const [busy, setBusy] = useState('');
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');

    async function save(key: string, url: string, body: unknown): Promise<void> {
        setBusy(key);
        setMessage('');
        setError('');

        try {
            await apiRequest(url, { method: 'PUT', body: JSON.stringify(body) });
            setMessage(text('تم الحفظ.', 'Saved.'));
        } catch (failure) {
            const details = failure instanceof ApiError ? Object.values(failure.errors).flat().join(' ') : '';
            setError([failure instanceof Error ? failure.message : '', details].filter(Boolean).join(' ') || text('تعذر الحفظ.', 'Could not save.'));
        } finally {
            setBusy('');
        }
    }

    return (
        <div className="mb-4 space-y-4">
            {error && <div role="alert" className="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700 dark:border-red-900 dark:bg-red-950/30 dark:text-red-300">{error}</div>}
            {message && <div role="status" className="rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300">{message}</div>}

            <div className="grid gap-4 lg:grid-cols-2">
                <form
                    className={card}
                    onSubmit={event => {
                        event.preventDefault();
                        void save('announcement', '/admin/settings/announcement', {
                            ...announcement,
                            expires_at: announcement.expires_at ? new Date(announcement.expires_at).toISOString() : null,
                        });
                    }}
                >
                    <h2 className="flex items-center gap-2 font-extrabold"><Megaphone size={18} className="text-sky-500" /> {text('إعلان لكل المستخدمين', 'Announcement for all users')}</h2>
                    <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">{text('شريط يظهر أعلى التطبيق لكل المستخدمين: صيانة مجدولة، ميزة جديدة، أو تنبيه مهم.', 'A banner at the top of the app for every user: scheduled maintenance, a new feature, or an important notice.')}</p>
                    <label className="mt-4 flex items-center gap-2 text-sm font-bold">
                        <input type="checkbox" checked={announcement.enabled} onChange={event => setAnnouncement({ ...announcement, enabled: event.target.checked })} className="size-4" />
                        {text('الإعلان فعّال', 'Announcement is active')}
                    </label>
                    <label className="mt-3 block text-xs font-bold">{text('النص بالعربية', 'Arabic text')}
                        <textarea rows={2} maxLength={300} value={announcement.message_ar} onChange={event => setAnnouncement({ ...announcement, message_ar: event.target.value })} className={`${input} mt-1.5 py-2`} />
                    </label>
                    <label className="mt-3 block text-xs font-bold">{text('النص بالإنجليزية', 'English text')}
                        <textarea rows={2} maxLength={300} dir="ltr" value={announcement.message_en} onChange={event => setAnnouncement({ ...announcement, message_en: event.target.value })} className={`${input} mt-1.5 py-2`} />
                    </label>
                    <div className="mt-3 grid gap-3 sm:grid-cols-2">
                        <label className="text-xs font-bold">{text('النوع', 'Level')}
                            <select value={announcement.level} onChange={event => setAnnouncement({ ...announcement, level: event.target.value })} className={`${input} mt-1.5`}>
                                <option value="info">{text('معلومة', 'Info')}</option>
                                <option value="warning">{text('تنبيه', 'Warning')}</option>
                                <option value="danger">{text('مهم/عاجل', 'Urgent')}</option>
                            </select>
                        </label>
                        <label className="text-xs font-bold">{text('ينتهي في (اختياري)', 'Expires at (optional)')}
                            <input type="datetime-local" value={announcement.expires_at} onChange={event => setAnnouncement({ ...announcement, expires_at: event.target.value })} className={`${input} mt-1.5`} />
                        </label>
                    </div>
                    <button type="submit" disabled={busy !== ''} className={`${primary} mt-4`}>{text('حفظ الإعلان', 'Save announcement')}</button>
                </form>

                <form
                    className={card}
                    onSubmit={event => {
                        event.preventDefault();
                        void save('team', '/admin/settings/team-defaults', {
                            commission_rate: Number(defaults.commission_rate),
                            commission_months: defaults.commission_months ? Number(defaults.commission_months) : null,
                            currency: defaults.currency,
                        });
                    }}
                >
                    <h2 className="flex items-center gap-2 font-extrabold"><Users size={18} className="text-sky-500" /> {text('افتراضات فريق الشركة', 'Company team defaults')}</h2>
                    <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">{text('القيم الابتدائية عند إضافة موظف جديد. لا تغيّر الموظفين الحاليين.', 'Starting values when adding a staff member. Existing staff are not changed.')}</p>
                    <div className="mt-4 grid gap-3 sm:grid-cols-3">
                        <label className="text-xs font-bold">{text('نسبة العمولة %', 'Commission %')}
                            <input type="number" step="0.01" min="0" max="100" required value={defaults.commission_rate} onChange={event => setDefaults({ ...defaults, commission_rate: event.target.value })} className={`${input} mt-1.5`} />
                        </label>
                        <label className="text-xs font-bold">{text('مدة العمولة (أشهر)', 'Window (months)')}
                            <input type="number" min="1" max="120" value={defaults.commission_months} onChange={event => setDefaults({ ...defaults, commission_months: event.target.value })} className={`${input} mt-1.5`} />
                        </label>
                        <label className="text-xs font-bold">{text('العملة', 'Currency')}
                            <input maxLength={3} required value={defaults.currency} onChange={event => setDefaults({ ...defaults, currency: event.target.value.toUpperCase() })} className={`${input} mt-1.5`} />
                        </label>
                    </div>
                    <button type="submit" disabled={busy !== ''} className={`${primary} mt-4`}>{text('حفظ الافتراضات', 'Save defaults')}</button>
                </form>
            </div>
        </div>
    );
}
