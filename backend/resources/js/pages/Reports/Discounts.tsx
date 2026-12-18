import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { Chip, Note, Sentence, StatCard, StatGrid, TableCard } from '@/pages/Reports/reportParts';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import type { AppPageProps } from '@/types/app';
import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';

type Discounts = {
    currency: string;
    available_currencies: string[];
    totals: { gross: number; on_invoices: number; after_sale: number; total: number; percent: number };
    customers: Array<{ id: number; name: string; gross: number; discount: number; percent: number; above_average: boolean }>;
    products: Array<{ id: number; name: string; gross: number; discount: number; percent: number }>;
    months: Array<{ month: string; gross: number; discount: number; percent: number }>;
};

export default function DiscountsReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const defaultCurrency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? 'ILS';
    const [selectedCurrency, setSelectedCurrency] = useState(defaultCurrency);
    const report = useReport<Discounts>('/api/reports/discounts?currency=' + encodeURIComponent(selectedCurrency), text('تعذّر تحميل التقرير.', 'The report could not be loaded.'));
    const data = report.data;
    const currency = data?.currency ?? selectedCurrency;
    const currencies = Array.from(new Set([defaultCurrency, selectedCurrency, ...(data?.available_currencies ?? [])])).sort();
    const csvName = (value: string) => /^[\s\x00-\x20]*[=+\-@]/u.test(value) ? "'" + value : value;
    const monthName = (key: string): string => new Intl.DateTimeFormat(ar ? 'ar' : 'en', { month: 'short', year: '2-digit' }).format(new Date(Number(key.slice(0, 4)), Number(key.slice(5, 7)) - 1, 1));
    const highest = Math.max(0.1, ...(data?.months ?? []).map((month) => month.percent));
    const flagged = (data?.customers ?? []).filter((customer) => customer.above_average);

    function exportCsv(): void {
        if (! data || report.loading || data.currency !== selectedCurrency) {
            return;
        }

        downloadCsv('discounts-' + currency + '-' + report.range.from + '-' + report.range.to + '.csv', [
            [text('العملة', 'Currency'), currency],
            [text('من', 'From'), report.range.from, text('إلى', 'To'), report.range.to],
            [text('العميل', 'Customer'), text('المبيعات قبل الخصم', 'Sales before discount'), text('الخصم', 'Discount'), text('النسبة %', 'Percent %')],
            ...data.customers.map((customer) => [csvName(customer.name), customer.gross, customer.discount, customer.percent]),
            [],
            [text('المنتج', 'Product'), text('المبيعات قبل الخصم', 'Sales before discount'), text('خصم البنود', 'Line discount'), text('النسبة %', 'Percent %')],
            ...data.products.map((product) => [csvName(product.name), product.gross, product.discount, product.percent]),
            [],
            [text('الشهر', 'Month'), text('المبيعات قبل الخصم', 'Sales before discount'), text('خصم البنود', 'Line discount'), text('النسبة %', 'Percent %')],
            ...data.months.map((month) => [month.month, month.gross, month.discount, month.percent]),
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
            exportDisabled={! data || report.loading || data.currency !== selectedCurrency}
            error={report.error}
            loading={report.loading}
            hasData={data !== null}
        >
            <div className="mt-4 flex items-center gap-3 print:hidden">
                <label htmlFor="discounts-currency" className="text-sm font-semibold">{text('العملة','Currency')}</label>
                <select id="discounts-currency" className="rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 py-2 text-sm" value={selectedCurrency} onChange={event=>setSelectedCurrency(event.target.value)}>
                    {currencies.map(code=><option key={code} value={code}>{code}</option>)}
                </select>
            </div>
            <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{text('كل القيم المالية بعملة واحدة: ','All monetary values in one currency: ')}{currency}. {text('لا تحويل بين العملات.','No currency conversion.')}</p>
            {data && (
                <>
                    <StatGrid>
                        <StatCard label={text('إجمالي الخصومات وتخفيضات العميل', 'Total discounts and customer reductions')} value={formatAmount(data.totals.total)} currency={currency} tone={data.totals.total > 0 ? 'text-amber-700' : ''} />
                        <StatCard label={text('من المبيعات قبل الخصم', 'Of sales before discount')} value={data.totals.gross > 0 ? formatAmount(data.totals.percent) + '%' : '—'} hint={formatAmount(data.totals.gross) + ' ' + currency} />
                        <StatCard label={text('على الفواتير نفسها', 'On the invoices')} value={formatAmount(data.totals.on_invoices)} currency={currency} />
                        <StatCard label={text('تخفيضات العميل بعد البيع', 'After-sale customer reductions')} value={formatAmount(data.totals.after_sale)} currency={currency} hint={text('قيود تخفض ذمة العميل، وليست كلها خصماً تجارياً', 'customer account reductions, not necessarily commercial discounts')} />
                    </StatGrid>

                    <Sentence>
                        {data.totals.gross === 0
                            ? text('لا فواتير بيع مطابقة؛ تخفيضات ما بعد البيع إن وجدت معروضة أعلاه دون نسبة ذات معنى.', 'No matching sales invoices; any recorded after-sale reductions appear above without a meaningful percentage.')
                            : text(
                                'إجمالي الخصومات والتخفيضات ' + formatAmount(data.totals.total) + ' ' + currency + ' (' + formatAmount(data.totals.percent) + '% من المبيعات قبل الخصم)' + (data.customers[0] ? '، أكبرها لـ ' + data.customers[0].name + ' (' + formatAmount(data.customers[0].discount) + ')' : '') + (flagged.length > 0 ? '. نسبتهم أعلى من متوسط الفترة: ' + flagged.slice(0, 3).map((customer) => customer.name).join('، ') + '.' : '.'),
                                'Total discounts and reductions: ' + formatAmount(data.totals.total) + ' ' + currency + ' (' + formatAmount(data.totals.percent) + '% of sales before discount)' + (data.customers[0] ? ', the largest to ' + data.customers[0].name + ' (' + formatAmount(data.customers[0].discount) + ')' : '') + (flagged.length > 0 ? '. Above the period average: ' + flagged.slice(0, 3).map((customer) => customer.name).join(', ') + '.' : '.'),
                            )}
                    </Sentence>

                    <TableCard title={text('خصومات وتخفيضات عملاء لديهم فواتير (أكبر 15)', 'Discounts and reductions for invoiced customers (top 15)')}>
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
                                            <Chip tone={customer.above_average ? 'warn' : 'neutral'}><bdi dir="ltr">{formatAmount(customer.percent)}%</bdi>{customer.above_average ? ' · ' + text('أعلى من متوسط الفترة', 'above period average') : ''}</Chip>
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

                        <TableCard title={text('نسبة خصم بنود الفواتير شهراً بشهر', 'Invoice line discount percent by month')}>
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
                        {text('الإجمالي = خصم بنود الفواتير + قيود تخفض ذمة العميل من دون تسوية مقاصة، وقد لا تكون جميعها خصماً تجارياً. نسبة الفترة من الفواتير قبل الخصم، وليست قياساً تاريخياً لمعدل العميل المعتاد. نسب المنتجات والأشهر لخصم البنود فقط. جدول العملاء يعرض من لديه فواتير في الفترة؛ التخفيضات غير المرتبطة بفواتير الفترة تدخل الملخص العام.', 'Total = invoice line discounts plus standalone entries reducing what customers owe; not all reductions are commercial discounts. The denominator is period gross invoicing, not a historical customer benchmark. Product and monthly ratios include line discounts only. The customer table covers invoiced customers; other reductions remain in the overall total.')}
                    </Note>
                </>
            )}
        </ReportShell>
    );
}
