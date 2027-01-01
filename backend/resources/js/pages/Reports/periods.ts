export type PeriodKey = 'this_month' | 'last_month' | 'last_3_months' | 'this_year' | 'last_year' | 'custom';

export type PeriodRange = { from: string; to: string };

const iso = (date: Date): string => [
    date.getFullYear(),
    String(date.getMonth() + 1).padStart(2, '0'),
    String(date.getDate()).padStart(2, '0'),
].join('-');

/** The dates a ready-made period covers, counted from today. */
export function periodRange(key: Exclude<PeriodKey, 'custom'>, today: Date = new Date()): PeriodRange {
    const year = today.getFullYear();
    const month = today.getMonth();

    switch (key) {
        case 'this_month':
            return { from: iso(new Date(year, month, 1)), to: iso(today) };
        case 'last_month':
            return { from: iso(new Date(year, month - 1, 1)), to: iso(new Date(year, month, 0)) };
        case 'last_3_months':
            return { from: iso(new Date(year, month - 2, 1)), to: iso(today) };
        case 'this_year':
            return { from: iso(new Date(year, 0, 1)), to: iso(today) };
        case 'last_year':
            return { from: iso(new Date(year - 1, 0, 1)), to: iso(new Date(year - 1, 11, 31)) };
    }
}

export const periodLabels: Record<Exclude<PeriodKey, 'custom'>, [string, string]> = {
    this_month: ['هذا الشهر', 'This month'],
    last_month: ['الشهر الماضي', 'Last month'],
    last_3_months: ['آخر 3 أشهر', 'Last 3 months'],
    this_year: ['هذه السنة', 'This year'],
    last_year: ['السنة الماضية', 'Last year'],
};

/** A number for people: whole amounts without decimals, others with up to two, never "-0". */
export function formatAmount(value: number): string {
    const rounded = Math.round(value * 100) / 100;

    return (rounded === 0 ? 0 : rounded).toLocaleString('en', { maximumFractionDigits: 2 });
}

/** The change against the previous period as a percentage, or null when there is nothing to compare with. */
export function changePercent(value: number, previous: number): number | null {
    if (Math.abs(previous) < 0.005) {
        return null;
    }

    return ((value - previous) / Math.abs(previous)) * 100;
}

/** Inertia can render the destination before window.location updates. */
export function reportRangeFromUrl(url: string): PeriodRange | null {
    const query = new URL(url, 'https://app.invalid').searchParams;
    const from = query.get('from');
    const to = query.get('to');
    return from && to && /^\d{4}-\d{2}-\d{2}$/.test(from) && /^\d{4}-\d{2}-\d{2}$/.test(to) && from <= to ? { from, to } : null;
}
