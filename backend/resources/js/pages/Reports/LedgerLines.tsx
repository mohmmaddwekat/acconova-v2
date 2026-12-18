import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { formatAmount } from '@/pages/Reports/periods';
import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Line = {
    entry_id: number;
    date: string;
    reference: string;
    event: string;
    source_type: string;
    source_url: string | null;
    party_name: string | null;
    debit: number;
    credit: number;
};

const sourceName: Record<string, [string, string]> = {
    document: ['فاتورة', 'Invoice'],
    cogs: ['كلفة البضاعة', 'Cost of goods'],
    cash: ['حركة نقدية', 'Cash movement'],
    adjustment: ['قيد فروقات', 'Difference entry'],
    settlement: ['مقاصة', 'Settlement'],
    opening: ['رصيد افتتاحي', 'Opening balance'],
    partner: ['حركة شريك', 'Partner movement'],
    account_opening: ['رصيد افتتاحي للحساب', 'Account opening balance'],
};

/**
 * The journal lines behind one figure: an account (and an expense category) in a period, each pointing back to its
 * document. Shown under a report row when the user clicks an amount.
 */
export function LedgerLines({ account, category, from, to, currency }: { account: string; category?: string; from: string; to: string; currency?: string }) {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const [lines, setLines] = useState<Line[] | null>(null);
    const [lineError, setLineError] = useState(false);

    useEffect(() => {
        let cancelled = false;
        setLines(null);
        setLineError(false);

        apiRequest<{ data: Line[] }>('/api/reports/ledger/entries?account=' + account + '&from=' + from + '&to=' + to + (currency ? '&currency=' + encodeURIComponent(currency) : '') + (category ? '&category=' + encodeURIComponent(category) : ''))
            .then((response) => ! cancelled && setLines(response.data))
            .catch(() => {if (!cancelled) {setLineError(true);setLines([]);}});

        return () => {
            cancelled = true;
        };
    }, [account, category, from, to, currency]);

    if (lineError) return <span role="alert">{text('تعذر تحميل القيود.','Entries could not be loaded.')}</span>;

    if (lines === null) {
        return <span className="text-[var(--ac-text-muted)]">{text('جارٍ التحميل…', 'Loading…')}</span>;
    }

    if (lines.length === 0) {
        return <span className="text-[var(--ac-text-muted)]">{text('لا قيود في هذه الفترة.', 'No entries in this period.')}</span>;
    }

    return (
        <><p className="text-[11px] text-[var(--ac-text-muted)]">{text('حتى 500 قيد أولاً.','First 500 lines at most.')}</p><table className="w-full text-[11px]">
            <tbody>
                {lines.map((line, index) => (
                    <tr key={line.entry_id + '-' + index} className="border-t border-[var(--ac-line)] first:border-0">
                        <td dir="ltr" className="whitespace-nowrap py-1.5 pe-3 text-start text-[var(--ac-text-muted)]">{line.date}</td>
                        <td className="py-1.5 pe-3 text-start">
                            {line.source_url ? <Link href={line.source_url} className="font-semibold text-[var(--ac-accent)]">{line.reference}</Link> : line.reference}
                            <span className="ms-2 text-[var(--ac-text-muted)]">{sourceName[line.source_type]?.[ar ? 0 : 1] ?? line.source_type}{line.event.startsWith('reversed') && ' · ' + text('عكس', 'reversal')}</span>
                        </td>
                        <td className="py-1.5 pe-3 text-start text-[var(--ac-text-muted)]">{line.party_name}</td>
                        <td dir="ltr" className="py-1.5 text-end tabular-nums">{line.debit > 0 ? formatAmount(line.debit) + (ar ? ' مدين' : ' Dr') : formatAmount(line.credit) + (ar ? ' دائن' : ' Cr')}</td>
                    </tr>
                ))}
            </tbody>
        </table></>
    );
}
