import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { apiRequest } from '@/lib/http';

export type PlatformCounts = {
    manual_payments: number;
    contacts: number;
    notifications: number;
};

const EMPTY_COUNTS: PlatformCounts = { manual_payments: 0, contacts: 0, notifications: 0 };
const REFRESH_INTERVAL = 15000;

/**
 * Pending-work counters for the platform-admin shell.
 *
 * Starts from the counters Inertia shared with the page, then refreshes them
 * quietly while the tab is visible and again whenever it regains focus.
 */
export function usePlatformCounts(): PlatformCounts {
    const shared = usePage<{ platformCounts?: PlatformCounts | null }>()
        .props.platformCounts;
    const [counts, setCounts] = useState<PlatformCounts>(shared ?? EMPTY_COUNTS);

    useEffect(() => {
        if (shared) {
            setCounts(shared);
        }
    }, [shared]);

    useEffect(() => {
        let active = true;

        const refresh = (): void => {
            if (document.hidden) {
                return;
            }

            apiRequest<PlatformCounts>('/admin/counts')
                .then(next => {
                    if (active) {
                        setCounts(next);
                    }
                })
                .catch(() => undefined);
        };

        const timer = window.setInterval(refresh, REFRESH_INTERVAL);
        document.addEventListener('visibilitychange', refresh);

        return () => {
            active = false;
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', refresh);
        };
    }, []);

    return counts;
}
