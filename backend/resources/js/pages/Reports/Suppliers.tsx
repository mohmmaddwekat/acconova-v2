import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { Chip, Note, Sentence, StatCard, StatGrid, TableCard } from '@/pages/Reports/reportParts';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import type { AppPageProps } from '@/types/app';
import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';

type Row = {
    id: number;
    name: string;
    purchases: number;
    share: number | null;
    invoices: number;
    last_date: string;
    price_change_percent: number | null;
    we_owe: number | null;
    compared_products: number;
    linked_products: number;
};

type Suppliers = { currency: string; available_currencies: string[]; rows: Row[]; totals: { purchases: number; suppliers: number; we_owe: number } };

export default function SuppliersReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const defaultCurrency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? 'ILS';
    const [selectedCurrency, setSelectedCurrency] = useState(defaultCurrency);
    const report = useReport<Suppliers>('/api/reports/suppliers?currency=' + encodeURIComponent(selectedCurrency), text('تعذّر تحميل التقرير.', 'The report could not be loaded.'));
    const data = report.data?.currency === selectedCurrency ? report.data : null;
    const currency = data?.currency ?? selectedCurrency;
    const currencies = Array.from(new Set([defaultCurrency, selectedCurrency, ...(report.data?.available_currencies ?? [])])).sort();
    const csvName = (value: string) => /^[\s\x00-\x20]*[=+\-@]/u.test(value) ? "'" + value : value;
    const top = data?.rows[0];

    function exportCsv(): void {
        if (! data || report.loading) {
            return;
        }

        downloadCsv('suppliers-' + currency + '-' + report.range.from + '-' + report.range.to + '.csv', [
            [text('العملة', 'Currency'), currency],
            [text('من','From'), report.range.from, text('إلى','To'), report.range.to],
            [text('المورد', 'Supplier'), text('المشتريات', 'Purchases'), text('الحصة %', 'Share %'), text('الفواتير', 'Invoices'), text('آخر شراء', 'Last purchase'), text('تغيّر الأسعار %', 'Price change %'), text('أصناف مقارنة','Compared products'), text('أصناف مرتبطة','Linked products'), text('رصيد فواتير الشراء المفتوحة','Open purchase invoices')],
            ...data.rows.map((row) => [csvName(row.name), row.purchases, row.share, row.invoices, row.last_date, row.price_change_percent, row.compared_products, row.linked_products, row.we_owe]),
        ]);
    }

    return (
        <ReportShell
            ar={ar}
            title={text('الموردون', 'Suppliers')}
            question={text('من أشتري منه أكثر؟ وكيف تغيّرت الأسعار وما رصيد الفواتير المفتوحة الآن؟', 'Whom do I buy from most? How have prices changed, and what is the open invoice balance now?')}
            period={report.period}
            range={report.range}
            onChange={report.change}
            onExport={exportCsv}
            exportDisabled={! data || report.loading}
            error={report.error}
            loading={report.loading}
            hasData={data !== null}
        >
            <div className="mt-4 flex items-center gap-3 print:hidden">
                <label htmlFor="purchase-report-currency" className="text-sm font-semibold">{text('العملة', 'Currency')}</label>
                <select id="purchase-report-currency" value={selectedCurrency} onChange={event => setSelectedCurrency(event.target.value)} className="rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 py-2 text-sm">
                    {currencies.map(code => <option key={code} value={code}>{code}</option>)}
                </select>
            </div>
            <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{text('العملة المسجلة دون تحويل: ', 'Recorded currency without conversion: ')}{currency}</p>
            {data && (
                <>
                    <StatGrid>
                        <StatCard label={text('إجمالي المشتريات', 'Total purchases')} value={formatAmount(data.totals.purchases)} currency={currency} />
                        <StatCard label={text('عدد الموردين', 'Suppliers')} value={String(data.totals.suppliers)} />
                        <StatCard label={text('أكبر مورد', 'Biggest supplier')} value={top ? formatAmount(top.share ?? 0) + '%' : '—'} hint={top?.name ?? ''} />
                        <StatCard label={text('رصيد فواتير الشراء المفتوحة','Open purchase invoices')} value={formatAmount(data.totals.we_owe)} currency={currency} tone="text-red-700" />
                    </StatGrid>

                    <Sentence>
                        {text('إجمالي قيمة فواتير الشراء المسجلة خلال الفترة، شاملاً الضرائب عند وجودها. مقارنة الأسعار جزئية بحسب الأصناف والوحدات المطابقة لكل مورد.', 'Total recorded purchase invoice value in the period, including tax where recorded. Price comparisons cover only matching products and units per supplier.')}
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
                                    <th dir="ltr" className="px-4 py-3 text-end font-semibold">{text('رصيد فواتير الشراء المفتوحة','Open purchase invoices')}</th>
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
                                        <div className="mt-1 text-[10px] text-[var(--ac-text-muted)]">{row.compared_products}/{row.linked_products} {text('أصناف مقارنة', 'products compared')}</div></td>
                                        <td dir="ltr" className="px-4 py-2.5 text-end tabular-nums">{row.we_owe === null ? '—' : formatAmount(row.we_owe)}</td>
                                    </tr>
                                ))}
                                {data.rows.length === 0 && <tr><td colSpan={7} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا مشتريات.', 'No purchases.')}</td></tr>}
                            </tbody>
                        </table>
                    </TableCard>

                    <Note>
                        {text('مقارنة الأسعار حسب كميات الفترة الحالية للوحدات المسجلة المتطابقة فقط، ولا تشمل الأسعار التقديرية. رصيد الفواتير المفتوحة الحالي للموردين الظاهرين وبالعملة المختارة، خارج فلتر الفترة؛ ليس صافي حساب المورد أو الدفعات أو السلف أو التسويات أو الذمم الشاملة. ولا يقيس جودة أو وقت التسليم.', 'Price comparison uses current quantities for matching recorded units only, excluding estimated prices. Open invoice balance is the current recorded positive purchase-invoice balance for shown suppliers in the selected currency, outside the period filter; not total supplier account balance, payments, advances, adjustments or comprehensive payables. This report does not measure quality or delivery performance.')}
                    </Note>
                </>
            )}
        </ReportShell>
    );
}
