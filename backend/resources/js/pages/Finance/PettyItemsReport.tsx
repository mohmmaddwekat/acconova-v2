import { apiRequest } from '@/lib/http';
import { ChevronDown, Download, ListTree } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    FPanel,
    Money,
    downloadCsv,
    financeButton,
    financeInput,
} from './shared';

type Line = { id: number; number: string; date: string; category: string; amount: string; notes: string | null };

type Group = {
    item: string | null;
    category: string | null;
    categories: string[];
    count: number;
    total: string;
    average: string;
    share: number;
    first_date: string;
    last_date: string;
    lines: Line[];
};

type Report = { currency: string; count: number; total: string; groups: Group[] };

const monthStart = (offset: number): string => {
    const date = new Date();

    return new Date(date.getFullYear(), date.getMonth() + offset, 1, 12).toISOString().slice(0, 10);
};

const monthEnd = (offset: number): string => {
    const date = new Date();

    return new Date(date.getFullYear(), date.getMonth() + offset + 1, 0, 12).toISOString().slice(0, 10);
};

/**
 * Petty expenses with every item on its own: one block per item, listing its payments
 * with a subtotal and its share of the period, so nothing is lumped into one pile.
 */
export function PettyItemsReport({
    ar,
    currency,
    categoryLabel,
}: {
    ar: boolean;
    currency: string;
    categoryLabel: (value: string) => string;
}) {
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [dateFrom, setDateFrom] = useState('');
    const [dateTo, setDateTo] = useState('');
    const [report, setReport] = useState<Report | null>(null);
    const [error, setError] = useState('');
    const [openKeys, setOpenKeys] = useState<Set<string>>(new Set());

    useEffect(() => {
        const controller = new AbortController();
        const query = new URLSearchParams();

        if (dateFrom) {
            query.set('date_from', dateFrom);
        }

        if (dateTo) {
            query.set('date_to', dateTo);
        }

        setError('');
        apiRequest<{ data: Report }>('/api/finance/petty-expenses/report?' + query.toString(), { signal: controller.signal })
            .then((response) => setReport(response.data))
            .catch(() => {
                if (! controller.signal.aborted) {
                    setError(text('تعذر تحميل التقرير.', 'Could not load the report.'));
                }
            });

        return () => controller.abort();
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [dateFrom, dateTo]);

    const groupKey = (group: Group, index: number): string => (group.item ?? group.category ?? 'x') + ':' + String(index);
    const groupName = (group: Group): string => group.item
        ?? (text('بدون بند — ', 'No item — ') + categoryLabel(group.category ?? 'other'));

    function toggle(key: string): void {
        setOpenKeys((current) => {
            const next = new Set(current);

            if (next.has(key)) {
                next.delete(key);
            } else {
                next.add(key);
            }

            return next;
        });
    }

    function exportCsv(): void {
        if (! report) {
            return;
        }

        downloadCsv('petty-items-report.csv', [
            [text('البند', 'Item'), text('التاريخ', 'Date'), text('رقم الحركة', 'Movement'), text('الفئة', 'Category'), text('ملاحظات', 'Notes'), text('المبلغ', 'Amount')],
            ...report.groups.flatMap((group) => [
                ...group.lines.map((line) => [groupName(group), line.date, line.number, categoryLabel(line.category), line.notes ?? '', line.amount]),
                [groupName(group) + ' — ' + text('الإجمالي', 'Total'), '', '', '', '', group.total],
            ]),
            [text('الإجمالي الكلي', 'Grand total'), '', '', '', '', report.total],
        ]);
    }

    return (
        <FPanel title={text('تقرير النثريات حسب البند', 'Petty expenses by item')} icon={ListTree}>
            <div className="space-y-4 p-4">
                <div className="flex flex-wrap items-end gap-3 text-xs font-semibold text-[var(--ac-text-muted)]">
                    <label className="grid gap-1">
                        {text('من تاريخ', 'From')}
                        <input type="date" className={financeInput + ' !w-auto'} value={dateFrom} onChange={(event) => setDateFrom(event.target.value)} />
                    </label>
                    <label className="grid gap-1">
                        {text('إلى تاريخ', 'To')}
                        <input type="date" className={financeInput + ' !w-auto'} min={dateFrom} value={dateTo} onChange={(event) => setDateTo(event.target.value)} />
                    </label>
                    <button type="button" className={financeButton} onClick={() => { setDateFrom(monthStart(0)); setDateTo(monthEnd(0)); }}>{text('هذا الشهر', 'This month')}</button>
                    <button type="button" className={financeButton} onClick={() => { setDateFrom(monthStart(-1)); setDateTo(monthEnd(-1)); }}>{text('الشهر الماضي', 'Last month')}</button>
                    <button type="button" className={financeButton} onClick={() => { setDateFrom(''); setDateTo(''); }}>{text('كل الفترة', 'All time')}</button>
                    <span className="flex-1" />
                    <button type="button" className={financeButton} onClick={() => setOpenKeys(new Set((report?.groups ?? []).map(groupKey)))}>{text('فتح الكل', 'Expand all')}</button>
                    <button type="button" className={financeButton} onClick={() => setOpenKeys(new Set())}>{text('طيّ الكل', 'Collapse all')}</button>
                    <button type="button" className={financeButton} onClick={exportCsv} disabled={! report || report.count === 0}>
                        <Download size={15} />
                        {text('تصدير', 'Export')}
                    </button>
                </div>

                {error && <p role="alert" className="rounded-[12px] border border-red-200 bg-red-50 p-3 text-sm text-red-700">{error}</p>}

                {report && (
                    <div className="flex flex-wrap items-center gap-x-6 gap-y-1 rounded-[14px] bg-[var(--ac-surface-soft)] px-4 py-3 text-sm">
                        <span>{text('عدد البنود', 'Items')}: <b>{report.groups.length}</b></span>
                        <span>{text('عدد الدفعات', 'Payments')}: <b>{report.count}</b></span>
                        <span>{text('الإجمالي', 'Total')}: <b><Money value={report.total} currency={currency} /></b></span>
                    </div>
                )}

                {report && report.groups.length === 0 && (
                    <p className="rounded-[14px] border border-dashed border-[var(--ac-line)] p-6 text-center text-sm text-[var(--ac-text-muted)]">
                        {text('لا توجد نثريات بهذه الفترة.', 'No petty expenses in this period.')}
                    </p>
                )}

                <div className="space-y-2">
                    {(report?.groups ?? []).map((group, index) => {
                        const key = groupKey(group, index);
                        const open = openKeys.has(key);

                        return (
                            <div key={key} className="overflow-hidden rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-surface)]">
                                <button
                                    type="button"
                                    aria-expanded={open}
                                    onClick={() => toggle(key)}
                                    className="flex w-full flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-start transition hover:bg-[var(--ac-surface-soft)]"
                                >
                                    <ChevronDown size={16} className={'shrink-0 transition ' + (open ? '' : '-rotate-90 rtl:rotate-90')} />
                                    <span className="min-w-[140px] flex-1">
                                        <b className="block text-sm">{groupName(group)}</b>
                                        <span className="text-[11px] text-[var(--ac-text-muted)]">
                                            {group.count} {text('دفعة', 'payments')} · {group.first_date === group.last_date ? group.first_date : group.first_date + ' ← ' + group.last_date}
                                            {' · '}{text('المتوسط', 'avg')} {Number(group.average).toLocaleString(undefined, { maximumFractionDigits: 2 })}
                                        </span>
                                    </span>
                                    <span className="w-28">
                                        <span className="block h-1.5 overflow-hidden rounded-full bg-[var(--ac-surface-soft)]">
                                            <span className="block h-full rounded-full bg-[var(--ac-accent)]" style={{ width: Math.min(100, group.share) + '%' }} />
                                        </span>
                                        <span className="mt-1 block text-end text-[10px] text-[var(--ac-text-muted)]">{group.share}%</span>
                                    </span>
                                    <b className="w-36 text-end text-sm tabular-nums"><Money value={group.total} currency={currency} /></b>
                                </button>

                                {open && (
                                    <div className="overflow-x-auto border-t border-[var(--ac-line)]">
                                        <table className="w-full min-w-[520px] text-xs">
                                            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                                <tr>
                                                    <th className="px-4 py-2 text-start font-semibold">{text('التاريخ', 'Date')}</th>
                                                    <th className="px-4 py-2 text-start font-semibold">{text('رقم الحركة', 'Movement')}</th>
                                                    <th className="px-4 py-2 text-start font-semibold">{text('الفئة', 'Category')}</th>
                                                    <th className="px-4 py-2 text-start font-semibold">{text('ملاحظات', 'Notes')}</th>
                                                    <th className="px-4 py-2 text-end font-semibold">{text('المبلغ', 'Amount')}</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-[var(--ac-line)]">
                                                {group.lines.map((line) => (
                                                    <tr key={line.id}>
                                                        <td className="whitespace-nowrap px-4 py-2">{line.date}</td>
                                                        <td className="whitespace-nowrap px-4 py-2">{line.number}</td>
                                                        <td className="px-4 py-2">{categoryLabel(line.category)}</td>
                                                        <td className="px-4 py-2 text-[var(--ac-text-soft)]">{line.notes || '—'}</td>
                                                        <td className="whitespace-nowrap px-4 py-2 text-end tabular-nums"><Money value={line.amount} currency={currency} /></td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                            <tfoot>
                                                <tr className="border-t border-[var(--ac-line)] bg-[var(--ac-surface-soft)] font-bold">
                                                    <td className="px-4 py-2" colSpan={4}>{text('إجمالي البند', 'Item total')}</td>
                                                    <td className="whitespace-nowrap px-4 py-2 text-end tabular-nums"><Money value={group.total} currency={currency} /></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>
            </div>
        </FPanel>
    );
}
