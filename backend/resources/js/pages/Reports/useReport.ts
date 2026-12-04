import { apiRequest } from '@/lib/http';
import { periodRange, type PeriodKey, type PeriodRange } from '@/pages/Reports/periods';
import { useEffect, useState } from 'react';

/**
 * Loads one report for a period and keeps the period the user picked. `path` is the report's API address (without
 * the dates); the dates are added here.
 */
export function useReport<T>(path: string, failure: string, firstPeriod: Exclude<PeriodKey, 'custom'> = 'this_year') {
    const [period, setPeriod] = useState<PeriodKey>(firstPeriod);
    const [range, setRange] = useState<PeriodRange>(() => periodRange(firstPeriod));
    const [data, setData] = useState<T | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        const controller = new AbortController();
        const separator = path.includes('?') ? '&' : '?';

        setLoading(true);
        setError('');

        apiRequest<{ data: T }>(path + separator + 'from=' + range.from + '&to=' + range.to, { signal: controller.signal })
            .then((response) => setData(response.data))
            .catch(() => {
                if (! controller.signal.aborted) {
                    setError(failure);
                }
            })
            .finally(() => {
                if (! controller.signal.aborted) {
                    setLoading(false);
                }
            });

        return () => controller.abort();
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [path, range.from, range.to]);

    return {
        period,
        range,
        data,
        loading,
        error,
        change: (next: PeriodKey, nextRange: PeriodRange) => {
            setPeriod(next);
            setRange(nextRange);
        },
    };
}
