import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { Chip, Note, Sentence, StatCard, StatGrid, TableCard } from '@/pages/Reports/reportParts';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import type { AppPageProps } from '@/types/app';
import { Link, usePage } from '@inertiajs/react';

type Row = {
    id: number;
    name: string;
    purchases: number;
    share: number | null;
    invoices: number;
    last_date: string;
    price_change_percent: number | null;
    we_owe: number;
};

type Suppliers = { rows: Row[]; totals: { purchases: number; suppliers: number; we_owe: number } };

export default function SuppliersReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const currency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? '';
    const report = useReport<Suppliers>('/api/reports/suppliers', text('تعذّر تحميل التقرير.', 'The report could not be loaded.'));
    const data = report.data;
    const top = data?.rows[0];

    function exportCsv(): void {
        if (! data) {
            return;
        }

        downloadCsv('suppliers-' + report.range.from + '-' + report.range.to + '.csv', [
            [text('المورد', 'Supplier'), text('المشتريات', 'Purchases'), text('الحصة %', 'Share %'), text('الفواتير', 'Invoices'), text('آخر شراء', 'Last purchase'), text('تغيّر الأسعار %', 'Price change %'), text('عليّ له الآن', 'I owe now')],
            ...data.rows.map((row) => [row.name, row.purchases, row.share, row.invoices, row.last_date, row.price_change_percent, row.we_owe]),
        ]);
    }

    return (
        <ReportShell
            ar={ar}
            title={text('الموردون', 'Suppliers')}
            question={text('من أشتري منه أكثر؟ وهل يرفع أسعاره؟ وكم عليّ له؟', 'Whom do I buy from the most? Are they raising prices? How much do I owe them?')}
            period={report.period}
            range={report.range}
            onChange={report.change}
            onExport={exportCsv}
            exportDisabled={! data}
            error={report.error}
            loading={report.loading}
            hasData={data !== null}
        >
            {data && (
                <>
                    <StatGrid>
                        <StatCard label={text('إجمالي المشتريات', 'Total purchases')} value={formatAmount(data.totals.purchases)} currency={currency} />
                        <StatCard label={text('عدد الموردين', 'Suppliers')} value={String(data.totals.suppliers)} />
                        <StatCard label={text('أكبر مورد', 'Biggest supplier')} value={top ? formatAmount(top.share ?? 0) + '%' : '—'} hint={top?.name ?? ''} />
                        <StatCard label={text('عليّ لهم الآن', 'I owe them now')} value={formatAmount(data.totals.we_owe)} currency={currency} tone="text-red-700" />
                    </StatGrid>

                    <Sentence>
                        {data.rows.length === 0
                            ? text('لا مشتريات في هذه الفترة.', 'No purchases in this period.')
                            : text(
                                'اشتريت بـ ' + formatAmount(data.totals.purchases) + ' ' + currency + ' من ' + data.totals.suppliers + ' مورد' + (top ? '، أكبرهم ' + top.name + ' بحصة ' + formatAmount(top.share ?? 0) + '% من المشتريات' : '') + '.' + (data.rows.filter((row) => (row.price_change_percent ?? 0) > 3).length > 0 ? ' رفع أسعاره أكثر من 3%: ' + data.rows.filter((row) => (row.price_change_percent ?? 0) > 3).map((row) => row.name).join('، ') + '.' : ''),
                                'You bought ' + formatAmount(data.totals.purchases) + ' ' + currency + ' from ' + data.totals.suppliers + ' suppliers' + (top ? ', the biggest being ' + top.name + ' with ' + formatAmount(top.share ?? 0) + '% of purchases' : '') + '.' + (data.rows.filter((row) => (row.price_change_percent ?? 0) > 3).length > 0 ? ' Prices up more than 3%: ' + data.rows.filter((row) => (row.price_change_percent ?? 0) > 3).map((row) => row.name).join(', ') + '.' : ''),
                            )}
                    </Sentence>

                    <TableCard>
                        <table className="w-full min-w-[720px] text-xs">
                            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                <tr>
                                    <th className="px-4 py-3 text-start font-semibold">{text('المورد', 'Supplier')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-bold text-[var(--ac-text)]">{text('المشتريات', 'Purchases')}</th>
                                    <th className="px-3 py-3 text-start font-semibold">{text('حصته', 'Share')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('الفواتير', 'Invoices')}</th>
                                    <th className="px-3 py-3 text-start font-semibold">{text('آخر شراء', 'Last purchase')}</th>
                                    <th className="px-3 py-3 text-start font-semibold">{text('أسعاره', 'His prices')}</th>
                                    <th dir="ltr" className="px-4 py-3 text-end font-semibold">{text('عليّ له الآن', 'I owe now')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.rows.map((row) => (
                                    <tr key={row.id} className="border-t border-[var(--ac-line)]">
                                        <td className="px-4 py-2.5 text-start font-semibold">
                                            {row.id > 0 ? <Link href={'/app/parties/' + String(row.id) + '/statement'} className="text-[var(--ac-accent)] hover:underline">{row.name}</Link> : text('بدون مورد', 'No supplier')}
                                        </td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end font-bold tabular-nums">{formatAmount(row.purchases)}</td>
                                        <td className="px-3 py-2.5">
                                            <div className="flex items-center gap-2">
                                                <div className="h-2 w-20 overflow-hidden rounded-full bg-[var(--ac-surface-soft)]"><div className="h-full rounded-full bg-[var(--ac-accent)]" style={{ width: (row.share ?? 0) + '%' }} /></div>
                                                <span dir="ltr" className="tabular-nums">{row.share === null ? '—' : formatAmount(row.share) + '%'}</span>
                                            </div>
                                        </td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{row.invoices}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-start tabular-nums text-[var(--ac-text-muted)]">{row.last_date}</td>
                                        <td className="px-3 py-2.5">
                                            {row.price_change_percent === null
                                                ? <Chip tone="neutral">{text('لا مقارنة', 'No comparison')}</Chip>
                                                : Math.abs(row.price_change_percent) < 0.5
                                                    ? <Chip tone="neutral">{text('ثابتة', 'Steady')}</Chip>
                                                    : <Chip tone={row.price_change_percent > 0 ? 'bad' : 'good'}><bdi dir="ltr">{row.price_change_percent > 0 ? '+' : ''}{formatAmount(row.price_change_percent)}%</bdi></Chip>}
                                        </td>
                                        <td dir="ltr" className="px-4 py-2.5 text-end tabular-nums">{row.we_owe > 0 ? formatAmount(row.we_owe) : '—'}</td>
                                    </tr>
                                ))}
                                {data.rows.length === 0 && <tr><td colSpan={7} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا مشتريات.', 'No purchases.')}</td></tr>}
                            </tbody>
                        </table>
                    </TableCard>

                    <Note>
                        {text('«أسعاره» = تغيّر سعر ما تشتريه منه مقارنة بالفترة السابقة، للمواد التي اشتريتها منه في الفترتين فقط. «عليّ له الآن» رصيده الحالي في صفحة الأطراف.', '"His prices" = how the price of what you buy from him moved against the previous period, for materials bought from him in both periods only. "I owe now" is his current balance on the Parties page.')}
                    </Note>
                </>
            )}
        </ReportShell>
    );
}
