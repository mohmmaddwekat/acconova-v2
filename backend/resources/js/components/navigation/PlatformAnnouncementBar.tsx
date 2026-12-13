import { usePage } from '@inertiajs/react';
import { Megaphone, Rocket, X } from 'lucide-react';
import { useState } from 'react';

import { useLocale } from '@/lib/i18n';

type Announcement = { message_ar: string; message_en: string; level: 'info' | 'warning' | 'danger'; key: string };
type ReleaseBanner = { id: number; phase: 'coming_soon' | 'released'; title_ar: string; title_en: string; link: string | null };
type SharedProps = { platformAnnouncement?: Announcement | null; platformReleases?: { banners: ReleaseBanner[] } };

const tones: Record<Announcement['level'], string> = {
    info: 'bg-sky-600 text-white',
    warning: 'bg-amber-500 text-slate-950',
    danger: 'bg-rose-600 text-white',
};

function Bar({ id, tone, icon, children, dismissLabel }: { id: string; tone: string; icon: 'megaphone' | 'rocket'; children: React.ReactNode; dismissLabel: string }) {
    const storageKey = `ac-announcement-${id}`;
    const [dismissed, setDismissed] = useState(() => window.localStorage.getItem(storageKey) === '1');
    const Icon = icon === 'rocket' ? Rocket : Megaphone;

    if (dismissed) {
        return null;
    }

    return (
        <div role="status" className={`flex items-center gap-3 px-4 py-2 text-sm font-semibold ${tone}`}>
            <Icon size={16} className="shrink-0" />
            <span className="min-w-0 flex-1">{children}</span>
            <button type="button" aria-label={dismissLabel} onClick={() => { window.localStorage.setItem(storageKey, '1'); setDismissed(true); }} className="rounded-md p-1 hover:bg-black/10">
                <X size={15} />
            </button>
        </div>
    );
}

/**
 * Banners set by platform admins: the general announcement plus launch teasers.
 * A user can dismiss each one until it changes.
 */
export function PlatformAnnouncementBar() {
    const props = usePage<SharedProps>().props;
    const announcement = props.platformAnnouncement;
    const banners = props.platformReleases?.banners ?? [];
    const ar = useLocale() === 'ar';
    const dismissLabel = ar ? 'إخفاء' : 'Dismiss';

    return (
        <>
            {announcement && <Bar id={announcement.key} tone={tones[announcement.level] ?? tones.info} icon="megaphone" dismissLabel={dismissLabel}>{ar ? announcement.message_ar : announcement.message_en}</Bar>}
            {banners.map(banner => (
                <Bar key={`${banner.id}-${banner.phase}`} id={`release-${banner.id}-${banner.phase}`} tone={banner.phase === 'released' ? 'bg-emerald-600 text-white' : 'bg-indigo-600 text-white'} icon="rocket" dismissLabel={dismissLabel}>
                    {banner.phase === 'released' ? (ar ? 'جديد: ' : 'New: ') : (ar ? 'قريباً: ' : 'Coming soon: ')}
                    {banner.link ? <a href={banner.link} className="underline">{ar ? banner.title_ar : banner.title_en}</a> : (ar ? banner.title_ar : banner.title_en)}
                </Bar>
            ))}
        </>
    );
}
