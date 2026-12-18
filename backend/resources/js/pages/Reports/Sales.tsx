import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import type { AppPageProps } from '@/types/app';
import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';

type Sales = {
    currency: string;
    available_currencies: string[];
    totals: { revenue: number; gross: number; line_discounts: number; after_sale_discounts: number; invoices: number; average_invoice: number };
    months: Array<{ month: string; revenue: number; invoices: number }>;
    customers: Array<{ id: number; name: string; revenue: number; invoices: number }>;
    products: Array<{ id: number; name: string; revenue: number; quantity: number | null; unit: string | null }>;
};

export default function SalesReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const defaultCurrency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? 'ILS';
    const [selectedCurrency, setSelectedCurrency] = useState(defaultCurrency);
    const report = useReport<Sales>('/api/reports/sales?currency=' + encodeURIComponent(selectedCurrency), text('تعذّر تحميل التقرير.', 'The report could not be loaded.'));
    const data = report.data;
    const currency = data?.currency ?? selectedCurrency;
    const currencies = Array.from(new Set([defaultCurrency, selectedCurrency, ...(data?.available_currencies ?? [])])).sort();
    const csvName = (value: string) => /^[\s\x00-\x20]*[=+\-@]/u.test(value) ? "'" + value : value;

    const monthName = (key: string): string => new Intl.DateTimeFormat(ar ? 'ar' : 'en', { month: 'short', year: '2-digit' }).format(new Date(Number(key.slice(0, 4)), Number(key.slice(5, 7)) - 1, 1));
    const highestMonth = Math.max(1, ...(data?.months ?? []).map((month) => month.revenue));
    const share = (value: number): string => (data && data.totals.revenue > 0 ? formatAmount((value / data.totals.revenue) * 100) + '%' : '—');
    const discountPercent = data && data.totals.gross > 0 ? ((data.totals.line_discounts + data.totals.after_sale_discounts) / data.totals.gross) * 100 : null;

    function exportCsv(): void {
        if (! data || report.loading || data.currency !== selectedCurrency) {
            return;
        }

        downloadCsv('sales-' + currency + '-' + report.range.from + '-' + report.range.to + '.csv', [
            [text('العملة', 'Currency'), currency],
            [text('من', 'From'), report.range.from, text('إلى', 'To'), report.range.to],
            [text('الشهر', 'Month'), text('المبيعات', 'Sales'), text('عدد الفواتير', 'Invoices')],
            ...data.months.map((month) => [month.month, month.revenue, month.invoices]),
            [],
            [text('أكبر العملاء', 'Top customers'), text('المبيعات', 'Sales'), text('عدد الفواتير', 'Invoices')],
            ...data.customers.map((customer) => [csvName(customer.name), customer.revenue, customer.invoices]),
            [],
            [text('أكثر المنتجات مبيعاً', 'Top products'), text('المبيعات', 'Sales'), text('الكمية', 'Quantity'), text('الوحدة', 'Unit')],
            ...data.products.map((product) => [csvName(product.name), product.revenue, product.quantity, product.unit]),
        ]);
    }

    return (
        <ReportShell
            ar={ar}
            title={text('تقرير المبيعات', 'Sales report')}
            question={text('كم بعت؟ ولمن؟ وماذا؟ وكم أعطيت من خصم؟', 'How much did I sell, to whom, what, and how much discount did I give?')}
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
                <label htmlFor="sales-currency" className="text-sm font-semibold">{text('العملة','Currency')}</label>
                <select id="sales-currency" className="rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 py-2 text-sm" value={selectedCurrency} onChange={event=>setSelectedCurrency(event.target.value)}>
                    {currencies.map(code=><option key={code} value={code}>{code}</option>)}
                </select>
            </div>
            <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{text('كل القيم المالية بعملة واحدة: ','All monetary values in one currency: ')}{currency}. {text('لا تحويل بين العملات.','No currency conversion.')}</p>
            {data && (
                <>
                    <section className="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        {[
                            { label: text('المبيعات', 'Sales'), value: formatAmount(data.totals.revenue) },
                            { label: text('عدد الفواتير', 'Invoices'), value: String(data.totals.invoices) },
                            { label: text('متوسط الفاتورة', 'Average invoice'), value: formatAmount(data.totals.average_invoice) },
                            { label: text('خصومات وتخفيضات العميل', 'Discounts and customer reductions'), value: formatAmount(data.totals.line_discounts + data.totals.after_sale_discounts), hint: discountPercent === null ? '' : text('من المبيعات قبل الخصم: ', 'Of sales before discount: ') + formatAmount(discountPercent) + '%' },
                        ].map((card) => (
                            <div key={card.label} className="rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 shadow-[var(--ac-shadow-soft)]">
                                <div className="text-[11px] font-semibold text-[var(--ac-text-muted)]">{card.label}</div>
                                <div className="mt-1 text-2xl font-bold tabular-nums" dir="ltr">{card.value}{card.label !== text('عدد الفواتير', 'Invoices') && <span className="ms-1 text-xs font-semibold text-[var(--ac-text-muted)]">{currency}</span>}</div>
                                {card.hint && <div className="mt-1 text-[11px] text-[var(--ac-text-muted)]">{card.hint}</div>}
                            </div>
                        ))}
                    </section>

                    <p className="mt-4 rounded-[16px] bg-[var(--ac-accent-soft)] p-4 text-sm leading-7">
                        {data.totals.invoices === 0
                            ? text('لا مبيعات في هذه الفترة.', 'No sales in this period.')
                            : text(
                                'بعت بـ ' + formatAmount(data.totals.revenue) + ' ' + currency + ' في ' + data.totals.invoices + ' فاتورة.' + (data.customers[0] ? ' أكبر عميل ' + data.customers[0].name + ' (' + share(data.customers[0].revenue) + ' من المبيعات).' : '') + (data.products[0] ? ' وأكثر منتج مبيعاً ' + data.products[0].name + '.' : ''),
                                'You sold ' + formatAmount(data.totals.revenue) + ' ' + currency + ' across ' + data.totals.invoices + ' invoices.' + (data.customers[0] ? ' Biggest customer: ' + data.customers[0].name + ' (' + share(data.customers[0].revenue) + ' of sales).' : '') + (data.products[0] ? ' Best-selling product: ' + data.products[0].name + '.' : ''),
                            )}
                    </p>

                    <section className="mt-5 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 shadow-[var(--ac-shadow-soft)]">
                        <h2 className="mb-3 text-sm font-bold">{text('المبيعات شهراً بشهر', 'Sales month by month')}</h2>
                        <div className="space-y-2">
                            {data.months.map((month) => (
                                <div key={month.month} className="flex items-center gap-3 text-xs">
                                    <span className="w-16 shrink-0 text-[var(--ac-text-muted)]">{monthName(month.month)}</span>
                                    <div className="h-5 flex-1 overflow-hidden rounded-md bg-[var(--ac-surface-soft)]">
                                        <div className="h-full rounded-md bg-[var(--ac-accent)]" style={{ width: (month.revenue / highestMonth) * 100 + '%' }} />
                                    </div>
                                    <span dir="ltr" className="w-24 shrink-0 text-end font-semibold tabular-nums">{formatAmount(month.revenue)}</span>
                                    <span className="w-16 shrink-0 text-end text-[var(--ac-text-muted)]">{month.invoices} {text('فاتورة', 'inv.')}</span>
                                </div>
                            ))}
                            {data.months.length === 0 && <div className="py-4 text-center text-xs text-[var(--ac-text-muted)]">{text('لا بيانات.', 'No data.')}</div>}
                        </div>
                    </section>

                    <section className="mt-5 grid gap-4 lg:grid-cols-2">
                        <div className="overflow-hidden rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-[var(--ac-shadow-soft)]">
                            <h2 className="border-b border-[var(--ac-line)] px-4 py-3 text-sm font-bold">{text('أكبر 10 عملاء', 'Top 10 customers')}</h2>
                            <table className="w-full text-xs">
                                <tbody>
                                    {data.customers.map((customer) => (
                                        <tr key={customer.id} className="border-t border-[var(--ac-line)] first:border-t-0">
                                            <td className="px-4 py-2.5 text-start font-semibold">
                                                {customer.id > 0 ? <Link href={'/app/parties/' + String(customer.id)} className="text-[var(--ac-accent)] hover:underline">{customer.name}</Link> : text('بدون عميل', 'No customer')}
                                            </td>
                                            <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(customer.revenue)}</td>
                                            <td dir="ltr" className="px-4 py-2.5 text-end text-[var(--ac-text-muted)] tabular-nums">{share(customer.revenue)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <div className="overflow-hidden rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-[var(--ac-shadow-soft)]">
                            <h2 className="border-b border-[var(--ac-line)] px-4 py-3 text-sm font-bold">{text('أكثر 10 منتجات مبيعاً', 'Top 10 products')}</h2>
                            <table className="w-full text-xs">
                                <tbody>
                                    {data.products.map((product) => (
                                        <tr key={product.id} className="border-t border-[var(--ac-line)] first:border-t-0">
                                            <td className="px-4 py-2.5 text-start font-semibold">{product.name || text('بند حر', 'Free line')}</td>
                                            <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(product.revenue)}</td>
                                            <td dir="ltr" className="px-4 py-2.5 text-end text-[var(--ac-text-muted)] tabular-nums">{product.quantity === null ? '—' : formatAmount(product.quantity) + ' ' + (product.unit ?? '')}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <p className="mt-4 rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 text-xs leading-6 text-[var(--ac-text-muted)]">
                        {text('المبيعات هنا فواتير البيع المصدرة بعد الخصم وقبل الضريبة. المسودات والفواتير الملغاة أو المصحَّحة لا تُحسب. الكمية غير متاحة ما لم تُسجل وحدة واحدة صريحة للصنف.', 'Sales here are issued sales invoices after discount and before tax. Drafts and voided or corrected invoices are left out. Quantity is unavailable without a single explicit recorded unit for a product.')}
                    </p>
                </>
            )}
        </ReportShell>
    );
}
