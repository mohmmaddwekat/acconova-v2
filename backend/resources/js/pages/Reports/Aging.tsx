import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import type { AppPageProps } from '@/types/app';
import { Link, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

type Row = { id: number; name: string; total: number; current: number; days_31_60: number; over_60: number; oldest_days: number };

type Aging = {
    side: 'customer' | 'supplier';
    as_of: string;
    rows: Row[];
    totals: { total: number; current: number; days_31_60: number; over_60: number };
};

export default function AgingReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const props = usePage<AppPageProps & { side?: 'customer' | 'supplier' }>().props;
    const side = props.side === 'supplier' ? 'supplier' : 'customer';
    const customers = side === 'customer';
    const currency = props.workspace.activeOrganization?.currency ?? '';

    const [data, setData] = useState<Aging | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [search, setSearch] = useState('');
    const [onlyLate, setOnlyLate] = useState(false);

    useEffect(() => {
        const controller = new AbortController();

        setLoading(true);
        setError('');
        setData(null);

        apiRequest<{ data: Aging }>('/api/reports/aging?side=' + side, { signal: controller.signal })
            .then((response) => setData(response.data))
            .catch(() => {
                if (! controller.signal.aborted) {
                    setError(text('تعذّر تحميل التقرير.', 'The report could not be loaded.'));
                }
            })
            .finally(() => {
                if (! controller.signal.aborted) {
                    setLoading(false);
                }
            });

        return () => controller.abort();
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [side]);

    const rows = useMemo(() => {
        const needle = search.trim().toLowerCase();

        return (data?.rows ?? []).filter((row) => (needle === '' || row.name.toLowerCase().includes(needle)) && (! onlyLate || row.over_60 > 0.005));
    }, [data, search, onlyLate]);

    const totals = data?.totals;
    const percent = (part: number): string => (totals && totals.total > 0 ? formatAmount((part / totals.total) * 100) + '%' : '—');
    const noun = customers ? text('عميل', 'customers') : text('مورد', 'suppliers');
    const largest = data?.rows[0];

    function exportCsv(): void {
        if (! data) {
            return;
        }

        downloadCsv((customers ? 'receivables-' : 'payables-') + data.as_of + '.csv', [
            [customers ? text('العميل', 'Customer') : text('المورد', 'Supplier'), text('الإجمالي', 'Total'), text('حتى 30 يوماً', 'Up to 30 days'), text('31 – 60 يوماً', '31 – 60 days'), text('أكثر من 60 يوماً', 'Over 60 days'), text('أقدم دين (أيام)', 'Oldest debt (days)')],
            ...rows.map((row) => [row.name, row.total, row.current, row.days_31_60, row.over_60, row.oldest_days]),
        ]);
    }

    return (
        <ReportShell
            ar={ar}
            title={customers ? text('من عليه لي؟', 'Who owes me?') : text('لمن عليّ؟', 'Whom do I owe?')}
            question={customers
                ? text('ديون العملاء لك، موزّعة بحسب عمرها: ما كان قريباً وما تأخّر كثيراً.', 'What customers owe you, split by how old it is: what is recent and what is long overdue.')
                : text('ما عليك للموردين، موزّعاً بحسب عمره، لتعرف ما الأولى بالدفع.', 'What you owe suppliers, split by age, so you know what to pay first.')}
            onExport={exportCsv}
            exportDisabled={! data}
            error={error}
            loading={loading}
            hasData={data !== null}
        >
            {totals && data && (
                <>
                    <section className="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        {[
                            { label: customers ? text('إجمالي ما لك على العملاء', 'Total owed to you') : text('إجمالي ما عليك للموردين', 'Total you owe'), value: totals.total, tone: 'text-[var(--ac-text)]', hint: data.rows.length + ' ' + noun },
                            { label: text('حتى 30 يوماً', 'Up to 30 days'), value: totals.current, tone: 'text-emerald-700', hint: percent(totals.current) },
                            { label: text('من 31 إلى 60 يوماً', '31 to 60 days'), value: totals.days_31_60, tone: 'text-amber-700', hint: percent(totals.days_31_60) },
                            { label: text('أكثر من 60 يوماً', 'Over 60 days'), value: totals.over_60, tone: 'text-red-700', hint: percent(totals.over_60) },
                        ].map((card) => (
                            <div key={card.label} className="rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 shadow-[var(--ac-shadow-soft)]">
                                <div className="text-[11px] font-semibold text-[var(--ac-text-muted)]">{card.label}</div>
                                <div className={'mt-1 text-2xl font-bold tabular-nums ' + card.tone} dir="ltr">{formatAmount(card.value)} <span className="text-xs font-semibold text-[var(--ac-text-muted)]">{currency}</span></div>
                                <div className="mt-1 text-[11px] text-[var(--ac-text-muted)]">{card.hint}</div>
                            </div>
                        ))}
                    </section>

                    <p className="mt-4 rounded-[16px] bg-[var(--ac-accent-soft)] p-4 text-sm leading-7 text-[var(--ac-text)]">
                        {data.rows.length === 0
                            ? (customers ? text('لا أحد مدين لك الآن.', 'Nobody owes you right now.') : text('لا شيء عليك للموردين الآن.', 'You owe suppliers nothing right now.'))
                            : customers
                                ? text(
                                    'لك ' + formatAmount(totals.total) + ' ' + currency + ' على ' + data.rows.length + ' عميل' + (totals.over_60 > 0 ? '، منها ' + formatAmount(totals.over_60) + ' (' + percent(totals.over_60) + ') متأخر أكثر من 60 يوماً' : '') + (largest ? '. أكبر مدين: ' + largest.name + ' (' + formatAmount(largest.total) + ').' : '.'),
                                    'You are owed ' + formatAmount(totals.total) + ' ' + currency + ' by ' + data.rows.length + ' customers' + (totals.over_60 > 0 ? ', of which ' + formatAmount(totals.over_60) + ' (' + percent(totals.over_60) + ') is over 60 days old' : '') + (largest ? '. Biggest debtor: ' + largest.name + ' (' + formatAmount(largest.total) + ').' : '.'),
                                )
                                : text(
                                    'عليك ' + formatAmount(totals.total) + ' ' + currency + ' لـ ' + data.rows.length + ' مورد' + (totals.over_60 > 0 ? '، منها ' + formatAmount(totals.over_60) + ' (' + percent(totals.over_60) + ') مضى عليه أكثر من 60 يوماً' : '') + (largest ? '. الأكبر: ' + largest.name + ' (' + formatAmount(largest.total) + ').' : '.'),
                                    'You owe ' + formatAmount(totals.total) + ' ' + currency + ' to ' + data.rows.length + ' suppliers' + (totals.over_60 > 0 ? ', of which ' + formatAmount(totals.over_60) + ' (' + percent(totals.over_60) + ') is over 60 days old' : '') + (largest ? '. Largest: ' + largest.name + ' (' + formatAmount(largest.total) + ').' : '.'),
                                )}
                    </p>

                    <section className="mt-4 flex flex-wrap items-center gap-3 print:hidden">
                        <input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder={customers ? text('ابحث باسم العميل', 'Search by customer name') : text('ابحث باسم المورد', 'Search by supplier name')}
                            className="h-10 min-w-[220px] flex-1 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-sm"
                        />
                        <label className="flex cursor-pointer items-center gap-2 text-xs font-semibold">
                            <input type="checkbox" checked={onlyLate} onChange={(event) => setOnlyLate(event.target.checked)} />
                            {text('المتأخر أكثر من 60 يوماً فقط', 'Only over 60 days')}
                        </label>
                    </section>

                    <section className="mt-3 overflow-x-auto rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-[var(--ac-shadow-soft)]">
                        <table className="w-full min-w-[720px] text-xs">
                            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                <tr>
                                    <th className="px-4 py-3 text-start font-semibold">{customers ? text('العميل', 'Customer') : text('المورد', 'Supplier')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-bold text-[var(--ac-text)]">{text('الإجمالي', 'Total')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('حتى 30 يوماً', 'Up to 30 d')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('31 – 60', '31 – 60 d')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('أكثر من 60', 'Over 60 d')}</th>
                                    <th className="px-4 py-3 text-start font-semibold">{text('أقدم دين', 'Oldest debt')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row) => (
                                    <tr key={row.id} className="border-t border-[var(--ac-line)]">
                                        <td className="px-4 py-2.5 text-start font-semibold"><Link href={'/app/parties/' + String(row.id) + '/statement'} className="text-[var(--ac-accent)] hover:underline">{row.name}</Link></td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end font-bold tabular-nums">{formatAmount(row.total)}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums text-emerald-700">{row.current > 0 ? formatAmount(row.current) : '—'}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums text-amber-700">{row.days_31_60 > 0 ? formatAmount(row.days_31_60) : '—'}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end font-semibold tabular-nums text-red-700">{row.over_60 > 0 ? formatAmount(row.over_60) : '—'}</td>
                                        <td className="px-4 py-2.5">
                                            <span className={'rounded-full px-2.5 py-1 text-[11px] font-semibold ' + (row.oldest_days > 60 ? 'bg-red-100 text-red-700' : row.oldest_days > 30 ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700')}>
                                                {row.oldest_days} {text('يوم', 'days')}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                                {rows.length === 0 && (
                                    <tr><td colSpan={6} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا نتائج.', 'No results.')}</td></tr>
                                )}
                            </tbody>
                            <tfoot className="border-t-2 border-[var(--ac-line)] bg-[var(--ac-surface-soft)] font-bold">
                                <tr>
                                    <td className="px-4 py-2.5 text-start">{text('المجموع', 'Total')}</td>
                                    <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(rows.reduce((sum, row) => sum + row.total, 0))}</td>
                                    <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums text-emerald-700">{formatAmount(rows.reduce((sum, row) => sum + row.current, 0))}</td>
                                    <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums text-amber-700">{formatAmount(rows.reduce((sum, row) => sum + row.days_31_60, 0))}</td>
                                    <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums text-red-700">{formatAmount(rows.reduce((sum, row) => sum + row.over_60, 0))}</td>
                                    <td />
                                </tr>
                            </tfoot>
                        </table>
                    </section>

                    <p className="mt-4 rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 text-xs leading-6 text-[var(--ac-text-muted)]">
                        {text('الأرقام هي نفس أرصدة صفحة «الأطراف» اليوم (' + data.as_of + '): الفواتير والسندات وقيود الفروقات والأرصدة الافتتاحية. يُنسب الدين إلى أحدث الفواتير أولاً، لأن الأقدم يكون قد سُدّد غالباً. الطرف الذي هو عميل ومورد معاً يُحسب على صافي رصيده فقط.', 'These are the same balances as the Parties page today (' + data.as_of + '): invoices, receipts, difference entries and opening balances. The debt is attributed to the newest invoices first, as the older ones are usually paid. A party that is both customer and supplier is counted on its net balance only.')}
                    </p>
                </>
            )}
        </ReportShell>
    );
}
