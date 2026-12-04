import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { Chip, Note, Sentence, StatCard, StatGrid, TableCard } from '@/pages/Reports/reportParts';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import type { AppPageProps } from '@/types/app';
import { Link, usePage } from '@inertiajs/react';

type Discounts = {
    totals: { gross: number; on_invoices: number; after_sale: number; total: number; percent: number };
    customers: Array<{ id: number; name: string; gross: number; discount: number; percent: number; above_average: boolean }>;
    products: Array<{ id: number; name: string; gross: number; discount: number; percent: number }>;
    months: Array<{ month: string; gross: number; discount: number; percent: number }>;
};

export default function DiscountsReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const currency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? '';
    const report = useReport<Discounts>('/api/reports/discounts', text('تعذّر تحميل التقرير.', 'The report could not be loaded.'));
    const data = report.data;
    const monthName = (key: string): string => new Intl.DateTimeFormat(ar ? 'ar' : 'en', { month: 'short', year: '2-digit' }).format(new Date(Number(key.slice(0, 4)), Number(key.slice(5, 7)) - 1, 1));
    const highest = Math.max(0.1, ...(data?.months ?? []).map((month) => month.percent));
    const flagged = (data?.customers ?? []).filter((customer) => customer.above_average);

    function exportCsv(): void {
        if (! data) {
            return;
        }

        downloadCsv('discounts-' + report.range.from + '-' + report.range.to + '.csv', [
            [text('العميل', 'Customer'), text('المبيعات قبل الخصم', 'Sales before discount'), text('الخصم', 'Discount'), text('النسبة %', 'Percent %')],
            ...data.customers.map((customer) => [customer.name, customer.gross, customer.discount, customer.percent]),
        ]);
    }

    return (
        <ReportShell
            ar={ar}
            title={text('الخصومات', 'Discounts')}
            question={text('كم أعطيت من خصم؟ ولمن؟ وعلى أي منتج؟', 'How much discount did I give, to whom, and on which products?')}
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
                        <StatCard label={text('إجمالي الخصومات', 'Total discounts')} value={formatAmount(data.totals.total)} currency={currency} tone={data.totals.total > 0 ? 'text-amber-700' : ''} />
                        <StatCard label={text('من المبيعات قبل الخصم', 'Of sales before discount')} value={formatAmount(data.totals.percent) + '%'} hint={formatAmount(data.totals.gross) + ' ' + currency} />
                        <StatCard label={text('على الفواتير نفسها', 'On the invoices')} value={formatAmount(data.totals.on_invoices)} currency={currency} />
                        <StatCard label={text('بعد البيع', 'After the sale')} value={formatAmount(data.totals.after_sale)} currency={currency} hint={text('خصم على فاتورة وقيود فروقات', 'invoice discounts and difference entries')} />
                    </StatGrid>

                    <Sentence>
                        {data.totals.gross === 0
                            ? text('لا مبيعات في هذه الفترة.', 'No sales in this period.')
                            : text(
                                'أعطيت خصومات بـ ' + formatAmount(data.totals.total) + ' ' + currency + ' (' + formatAmount(data.totals.percent) + '% من المبيعات قبل الخصم)' + (data.customers[0] ? '، أكبرها لـ ' + data.customers[0].name + ' (' + formatAmount(data.customers[0].discount) + ')' : '') + (flagged.length > 0 ? '. خصمهم أعلى من المعتاد بكثير: ' + flagged.slice(0, 3).map((customer) => customer.name).join('، ') + '.' : '.'),
                                'You gave discounts of ' + formatAmount(data.totals.total) + ' ' + currency + ' (' + formatAmount(data.totals.percent) + '% of sales before discount)' + (data.customers[0] ? ', the largest to ' + data.customers[0].name + ' (' + formatAmount(data.customers[0].discount) + ')' : '') + (flagged.length > 0 ? '. Much higher than usual: ' + flagged.slice(0, 3).map((customer) => customer.name).join(', ') + '.' : '.'),
                            )}
                    </Sentence>

                    <TableCard title={text('الخصم لكل عميل (أكبر 15)', 'Discount per customer (top 15)')}>
                        <table className="w-full min-w-[620px] text-xs">
                            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                <tr>
                                    <th className="px-4 py-3 text-start font-semibold">{text('العميل', 'Customer')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('مبيعاته قبل الخصم', 'Sales before discount')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-bold text-[var(--ac-text)]">{text('الخصم', 'Discount')}</th>
                                    <th className="px-4 py-3 text-start font-semibold">{text('النسبة', 'Percent')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.customers.map((customer) => (
                                    <tr key={customer.id} className="border-t border-[var(--ac-line)]">
                                        <td className="px-4 py-2.5 text-start font-semibold">
                                            {customer.id > 0 ? <Link href={'/app/parties/' + String(customer.id) + '/statement'} className="text-[var(--ac-accent)] hover:underline">{customer.name}</Link> : text('بدون عميل', 'No customer')}
                                        </td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(customer.gross)}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end font-bold tabular-nums">{formatAmount(customer.discount)}</td>
                                        <td className="px-4 py-2.5">
                                            <Chip tone={customer.above_average ? 'warn' : 'neutral'}><bdi dir="ltr">{formatAmount(customer.percent)}%</bdi>{customer.above_average ? ' · ' + text('أعلى من المعتاد', 'above usual') : ''}</Chip>
                                        </td>
                                    </tr>
                                ))}
                                {data.customers.length === 0 && <tr><td colSpan={4} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا خصومات في هذه الفترة.', 'No discounts in this period.')}</td></tr>}
                            </tbody>
                        </table>
                    </TableCard>

                    <div className="mt-2 grid gap-4 lg:grid-cols-2">
                        <TableCard title={text('أكثر المنتجات خصماً', 'Products with the most discount')}>
                            <table className="w-full text-xs">
                                <tbody>
                                    {data.products.map((product) => (
                                        <tr key={product.id} className="border-t border-[var(--ac-line)] first:border-t-0">
                                            <td className="px-4 py-2.5 text-start font-semibold">{product.name || text('بند حر', 'Free line')}</td>
                                            <td dir="ltr" className="px-3 py-2.5 text-end font-bold tabular-nums">{formatAmount(product.discount)}</td>
                                            <td dir="ltr" className="px-4 py-2.5 text-end tabular-nums text-[var(--ac-text-muted)]">{formatAmount(product.percent)}%</td>
                                        </tr>
                                    ))}
                                    {data.products.length === 0 && <tr><td className="p-6 text-center text-[var(--ac-text-muted)]">{text('لا شيء.', 'Nothing.')}</td></tr>}
                                </tbody>
                            </table>
                        </TableCard>

                        <TableCard title={text('نسبة الخصم شهراً بشهر', 'Discount percent by month')}>
                            <div className="space-y-2 p-4">
                                {data.months.map((month) => (
                                    <div key={month.month} className="flex items-center gap-3 text-xs">
                                        <span className="w-14 shrink-0 text-[var(--ac-text-muted)]">{monthName(month.month)}</span>
                                        <div className="h-4 flex-1 overflow-hidden rounded-md bg-[var(--ac-surface-soft)]"><div className="h-full rounded-md bg-amber-500" style={{ width: (month.percent / highest) * 100 + '%' }} /></div>
                                        <span dir="ltr" className="w-16 shrink-0 text-end font-semibold tabular-nums">{formatAmount(month.percent)}%</span>
                                    </div>
                                ))}
                                {data.months.length === 0 && <div className="py-3 text-center text-xs text-[var(--ac-text-muted)]">{text('لا بيانات.', 'No data.')}</div>}
                            </div>
                        </TableCard>
                    </div>

                    <Note>
                        {text('الخصم = الخصم المكتوب على بنود الفواتير + ما خُفّض بعد البيع (خصم على فاتورة أو قيد فروقات يخفض ما على العميل). النسبة من المبيعات قبل الخصم. «أعلى من المعتاد» = نسبة العميل أكبر من مرّة ونصف المتوسط العام.', 'Discount = what is written on the invoice lines + what was lowered after the sale (an invoice discount or a difference entry that lowers what the customer owes). The percent is of sales before discount. "Above usual" = the customer\'s percent is more than one and a half times the overall average.')}
                    </Note>
                </>
            )}
        </ReportShell>
    );
}
