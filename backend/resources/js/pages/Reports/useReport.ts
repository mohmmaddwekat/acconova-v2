import { apiRequest, ApiError } from '@/lib/http';
import { periodRange, type PeriodKey, type PeriodRange } from '@/pages/Reports/periods';
import { useEffect, useState } from 'react';

/**
 * Loads one report for a period and keeps the period the user picked. `path` is the report's API address (without
 * the dates); the dates are added here.
 */
export function useReport<T>(path: string, failure: string, firstPeriod: Exclude<PeriodKey, 'custom'> = 'this_year') {
    const [initialRange] = useState<PeriodRange | null>(() => {
        if (typeof window === 'undefined') return null;
        const query = new URLSearchParams(window.location.search);
        const from = query.get('from');
        const to = query.get('to');
        return from && to && /^\d{4}-\d{2}-\d{2}$/.test(from) && /^\d{4}-\d{2}-\d{2}$/.test(to) && from <= to ? { from, to } : null;
    });
    const [period, setPeriod] = useState<PeriodKey>(initialRange ? 'custom' : firstPeriod);
    const [range, setRange] = useState<PeriodRange>(() => initialRange ?? periodRange(firstPeriod));
    const [data, setData] = useState<T | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        const controller = new AbortController();
        const separator = path.includes('?') ? '&' : '?';

        setLoading(true);
        setError('');
        setData(null);

        apiRequest<{ data: T }>(path + separator + 'from=' + range.from + '&to=' + range.to, { signal: controller.signal })
            .then((response) => { if (!controller.signal.aborted) setData(response.data); })
            .catch((error) => {
                if (! controller.signal.aborted) {
                    setError(error instanceof ApiError && error.fieldErrorCodes.currency?.includes('legacy_report_currency_unavailable') ? (error.errors.currency?.[0] ?? failure) : failure);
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
            if (!nextRange.from || !nextRange.to || nextRange.from > nextRange.to) return;
            setPeriod(next);
            setRange(nextRange);
        },
    };
}
