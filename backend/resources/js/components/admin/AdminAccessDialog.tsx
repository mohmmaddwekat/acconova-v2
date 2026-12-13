import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { useState } from 'react';

export const sectionLabels: Record<string, [string, string]> = {
    overview: ['نظرة عامة', 'Overview'],
    organizations: ['المؤسسات', 'Organizations'],
    users: ['المستخدمون', 'Users'],
    subscriptions: ['الاشتراكات', 'Subscriptions'],
    plans: ['الباقات والسعات', 'Plans & capacity'],
    'manual-payments': ['الدفعات اليدوية', 'Manual payments'],
    releases: ['الإصدارات والإعلانات', 'Releases & announcements'],
    promotions: ['العروض وأكواد الخصم', 'Offers & promo codes'],
    tools: ['متجر الأدوات', 'Tools marketplace'],
    website: ['الموقع والصفحات', 'Website & pages'],
    seo: ['SEO وظهور AI', 'SEO & AI discovery'],
    contacts: ['صندوق التواصل', 'Contact inbox'],
    team: ['فريق الشركة', 'Company team'],
    system: ['صحة النظام', 'System health'],
    settings: ['إعدادات المنصة', 'Platform settings'],
    admins: ['مسؤولو المنصة', 'Platform admins'],
    features: ['المزايا والصلاحيات', 'Features & permissions'],
    restore: ['مركز الاستعادة', 'Restore center'],
};

const presetLabels: Record<string, [string, string]> = {
    full: ['وصول كامل', 'Full access'],
    marketing: ['تسويق', 'Marketing'],
    support: ['دعم العملاء', 'Support'],
    finance: ['مالية', 'Finance'],
    custom: ['مخصص', 'Custom'],
};

type Props = {
    adminId: number;
    adminName: string;
    preset: string;
    permissions: string[];
    sections: string[];
    presets: Record<string, string[]>;
    onClose: () => void;
    onSaved: (admin: { id: number; preset: string; permissions: string[] }) => void;
};

/**
 * Pick which admin sections one platform admin may open.
 */
export function AdminAccessDialog({ adminId, adminName, preset: initialPreset, permissions, sections, presets, onClose, onSaved }: Props) {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [preset, setPreset] = useState(initialPreset);
    const [selected, setSelected] = useState<string[]>(permissions);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    function choose(next: string): void {
        setPreset(next);

        if (next === 'full') {
            setSelected(presets.full ?? sections);
        } else if (next !== 'custom') {
            setSelected(presets[next] ?? []);
        }
    }

    function toggle(section: string): void {
        setPreset('custom');
        setSelected(current => current.includes(section) ? current.filter(item => item !== section) : [...current, section]);
    }

    async function save(): Promise<void> {
        setBusy(true);
        setError('');

        try {
            const response = await apiRequest<{ admin: { id: number; preset: string; permissions: string[] } }>(`/admin/admins/${adminId}/access`, {
                method: 'PUT',
                body: JSON.stringify({ preset, permissions: selected }),
            });
            onSaved(response.admin);
        } catch (failure) {
            setError(failure instanceof ApiError || failure instanceof Error ? failure.message : text('تعذر الحفظ.', 'Could not save.'));
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="fixed inset-0 z-50 flex overflow-y-auto bg-slate-950/60 p-4" role="dialog" aria-modal="true">
            <div className="m-auto w-full max-w-xl rounded-2xl bg-white p-5 shadow-2xl dark:bg-slate-900">
                <h2 className="text-lg font-black">{text('صلاحيات', 'Access for')} {adminName}</h2>
                <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">{text('يشوف هالأدمن الأقسام المحددة فقط، ويرجع له 403 على غيرها.', 'This admin sees only the selected sections; others return 403.')}</p>

                <div className="mt-4 flex flex-wrap gap-2">
                    {Object.keys(presetLabels).map(key => (key !== 'custom' && key !== 'full' && ! presets[key]) ? null : (
                        <button key={key} type="button" onClick={() => choose(key)} className={`rounded-full px-3 py-1.5 text-xs font-bold ${preset === key ? 'bg-sky-500 text-white' : 'border border-slate-200 dark:border-slate-700'}`}>
                            {text(...presetLabels[key])}
                        </button>
                    ))}
                </div>

                <div className="mt-4 grid gap-2 sm:grid-cols-2">
                    {sections.map(section => (
                        <label key={section} className="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700">
                            <input type="checkbox" className="size-4" checked={selected.includes(section)} onChange={() => toggle(section)} disabled={section === 'admins' && false} />
                            {sectionLabels[section] ? text(...sectionLabels[section]) : section}
                        </label>
                    ))}
                </div>

                {error && <p role="alert" className="mt-3 text-sm font-semibold text-red-600">{error}</p>}

                <div className="mt-5 flex gap-2">
                    <button type="button" disabled={busy || selected.length === 0} onClick={() => void save()} className="inline-flex min-h-10 items-center rounded-xl bg-sky-500 px-4 text-sm font-bold text-white disabled:opacity-50">{text('حفظ', 'Save')}</button>
                    <button type="button" onClick={onClose} className="inline-flex min-h-10 items-center rounded-xl border border-slate-200 px-4 text-sm font-bold dark:border-slate-700">{text('إلغاء', 'Cancel')}</button>
                </div>
            </div>
        </div>
    );
}
