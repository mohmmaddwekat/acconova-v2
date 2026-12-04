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
    invoices: number;
    invoiced: number;
    paid: number;
    unpaid: number;
    average_days: number | null;
    within_30_percent: number | null;
};

type Behavior = { rows: Row[]; totals: { invoiced: number; paid: number; unpaid: number; average_days: number | null; customers: number } };

export default function PaymentBehaviorReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const currency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? '';
    const report = useReport<Behavior>('/api/reports/payment-behavior', text('تعذّر تحميل التقرير.', 'The report could not be loaded.'));
    const data = report.data;
    const collected = data && data.totals.invoiced > 0 ? (data.totals.paid / data.totals.invoiced) * 100 : null;
    const slow = (data?.rows ?? []).filter((row) => (row.average_days ?? 0) > 45);

    function exportCsv(): void {
        if (! data) {
            return;
        }

        downloadCsv('payment-behavior-' + report.range.from + '-' + report.range.to + '.csv', [
            [text('العميل', 'Customer'), text('الفواتير', 'Invoices'), text('المفوتَر', 'Invoiced'), text('المدفوع', 'Paid'), text('غير المدفوع', 'Unpaid'), text('متوسط أيام الدفع', 'Average days to pay'), text('المدفوع خلال 30 يوماً %', 'Paid within 30 days %')],
            ...data.rows.map((row) => [row.name, row.invoices, row.invoiced, row.paid, row.unpaid, row.average_days, row.within_30_percent]),
        ]);
    }

    return (
        <ReportShell
            ar={ar}
            title={text('من يدفع في موعده؟', 'Who pays on time?')}
            question={text('كم يوماً يستغرق كل عميل ليدفع بعد الفاتورة؟ ومن لم يدفع شيئاً؟', 'How many days does each customer take to pay after the invoice? Who has paid nothing?')}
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
                        <StatCard label={text('فواتير الفترة', 'Invoiced in the period')} value={formatAmount(data.totals.invoiced)} currency={currency} hint={data.totals.customers + ' ' + text('عميل', 'customers')} />
                        <StatCard label={text('المحصَّل منها', 'Collected so far')} value={formatAmount(data.totals.paid)} currency={currency} tone="text-emerald-700" hint={collected === null ? '' : formatAmount(collected) + '%'} />
                        <StatCard label={text('لم يُدفع بعد', 'Still unpaid')} value={formatAmount(data.totals.unpaid)} currency={currency} tone={data.totals.unpaid > 0 ? 'text-red-700' : ''} />
                        <StatCard label={text('متوسط أيام الدفع', 'Average days to pay')} value={data.totals.average_days === null ? '—' : formatAmount(data.totals.average_days)} hint={text('من تاريخ الفاتورة إلى الدفعة', 'from the invoice date to the payment')} />
                    </StatGrid>

                    <Sentence>
                        {data.rows.length === 0
                            ? text('لا فواتير بيع في هذه الفترة.', 'No sales invoices in this period.')
                            : text(
                                'من فواتير هذه الفترة حُصّل ' + (collected === null ? '0' : formatAmount(collected)) + '% (' + formatAmount(data.totals.paid) + ' ' + currency + ')' + (data.totals.average_days === null ? '' : '، ويدفع عملاؤك في المتوسط بعد ' + formatAmount(data.totals.average_days) + ' يوماً') + (slow.length > 0 ? '. الأبطأ: ' + slow.slice(0, 3).map((row) => row.name).join('، ') + '.' : '.'),
                                formatAmount(collected ?? 0) + '% of this period\'s invoices has been collected (' + formatAmount(data.totals.paid) + ' ' + currency + ')' + (data.totals.average_days === null ? '' : ', and your customers pay after ' + formatAmount(data.totals.average_days) + ' days on average') + (slow.length > 0 ? '. Slowest: ' + slow.slice(0, 3).map((row) => row.name).join(', ') + '.' : '.'),
                            )}
                    </Sentence>

                    <TableCard>
                        <table className="w-full min-w-[760px] text-xs">
                            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                <tr>
                                    <th className="px-4 py-3 text-start font-semibold">{text('العميل', 'Customer')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('الفواتير', 'Invoices')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('المفوتَر', 'Invoiced')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('المدفوع', 'Paid')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-bold text-[var(--ac-text)]">{text('لم يُدفع', 'Unpaid')}</th>
                                    <th className="px-3 py-3 text-start font-semibold">{text('يدفع بعد', 'Pays after')}</th>
                                    <th dir="ltr" className="px-4 py-3 text-end font-semibold">{text('خلال 30 يوماً', 'Within 30 days')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.rows.map((row) => (
                                    <tr key={row.id} className="border-t border-[var(--ac-line)]">
                                        <td className="px-4 py-2.5 text-start font-semibold">
                                            {row.id > 0 ? <Link href={'/app/parties/' + String(row.id) + '/statement'} className="text-[var(--ac-accent)] hover:underline">{row.name}</Link> : text('بدون عميل', 'No customer')}
                                        </td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{row.invoices}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(row.invoiced)}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums text-emerald-700">{row.paid > 0 ? formatAmount(row.paid) : '—'}</td>
                                        <td dir="ltr" className={'px-3 py-2.5 text-end font-bold tabular-nums ' + (row.unpaid > 0 ? 'text-red-700' : '')}>{row.unpaid > 0 ? formatAmount(row.unpaid) : '—'}</td>
                                        <td className="px-3 py-2.5">
                                            {row.average_days === null
                                                ? <Chip tone="bad">{text('لم يدفع', 'Not paid')}</Chip>
                                                : <Chip tone={row.average_days <= 30 ? 'good' : row.average_days <= 60 ? 'warn' : 'bad'}>{formatAmount(row.average_days)} {text('يوم', 'days')}</Chip>}
                                        </td>
                                        <td dir="ltr" className="px-4 py-2.5 text-end tabular-nums">{row.within_30_percent === null ? '—' : formatAmount(row.within_30_percent) + '%'}</td>
                                    </tr>
                                ))}
                                {data.rows.length === 0 && <tr><td colSpan={7} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا بيانات.', 'No data.')}</td></tr>}
                            </tbody>
                        </table>
                    </TableCard>

                    <Note>
                        {text('الأيام تُحسب من تاريخ الفاتورة إلى تاريخ السند الذي سدّدها (القبض النقدي أو استلام الشيك)، مرجّحة بمبلغ كل دفعة. تُحسب الفواتير الصادرة في الفترة فقط، فالدفعات التي لم تُربط بفاتورة لا تظهر هنا. ما اعتُبر «غير مدفوع» هو رصيد هذه الفواتير اليوم.', 'Days run from the invoice date to the date of the receipt that settled it (cash received or the cheque taken), weighted by the amount of each payment. Only invoices issued in the period count, so payments not linked to an invoice are not shown here. "Unpaid" is the balance of these invoices today.')}
                    </Note>
                </>
            )}
        </ReportShell>
    );
}
