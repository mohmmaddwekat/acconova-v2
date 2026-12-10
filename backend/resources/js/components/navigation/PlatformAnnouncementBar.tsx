import { usePage } from '@inertiajs/react';
import { Megaphone, X } from 'lucide-react';
import { useState } from 'react';

import { useLocale } from '@/lib/i18n';

type Announcement = { message_ar: string; message_en: string; level: 'info' | 'warning' | 'danger'; key: string };

const tones: Record<Announcement['level'], string> = {
    info: 'bg-sky-600 text-white',
    warning: 'bg-amber-500 text-slate-950',
    danger: 'bg-rose-600 text-white',
};

/**
 * Banner set by platform admins. A user can dismiss it until the message changes.
 */
export function PlatformAnnouncementBar() {
    const announcement = usePage<{ platformAnnouncement?: Announcement | null }>().props.platformAnnouncement;
    const ar = useLocale() === 'ar';
    const storageKey = announcement ? `ac-announcement-${announcement.key}` : '';
    const [dismissed, setDismissed] = useState(() => storageKey !== '' && window.localStorage.getItem(storageKey) === '1');

    if (! announcement || dismissed) {
        return null;
    }

    return (
        <div role="status" className={`flex items-center gap-3 px-4 py-2 text-sm font-semibold ${tones[announcement.level] ?? tones.info}`}>
            <Megaphone size={16} className="shrink-0" />
            <span className="min-w-0 flex-1">{ar ? announcement.message_ar : announcement.message_en}</span>
            <button
                type="button"
                aria-label={ar ? 'إخفاء' : 'Dismiss'}
                onClick={() => {
                    window.localStorage.setItem(storageKey, '1');
                    setDismissed(true);
                }}
                className="rounded-md p-1 hover:bg-black/10"
            >
                <X size={15} />
            </button>
        </div>
    );
}
