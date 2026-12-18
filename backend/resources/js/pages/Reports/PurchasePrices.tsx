import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { Chip, Note, Sentence, StatCard, StatGrid, TableCard } from '@/pages/Reports/reportParts';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import type { AppPageProps } from '@/types/app';
import { usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';

type Row = {
    id: number;
    name: string;
    unit: string | null;
    quantity: number | null;
    price: number | null;
    previous_price: number | null;
    last_price: number | null;
    change_percent: number | null;
    impact: number | null;
};

type Prices = { currency: string; available_currencies: string[]; rows: Row[]; totals: { rise: number | null; drop: number | null; compared_products: number; linked_products: number }; previous_from: string; previous_to: string };

export default function PurchasePricesReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const defaultCurrency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? 'ILS';
    const [selectedCurrency, setSelectedCurrency] = useState(defaultCurrency);
    const report = useReport<Prices>('/api/reports/purchase-prices?currency=' + encodeURIComponent(selectedCurrency), text('تعذّر تحميل التقرير.', 'The report could not be loaded.'), 'last_3_months');
    const data = report.data?.currency === selectedCurrency ? report.data : null;
    const currency = data?.currency ?? selectedCurrency;
    const currencies = Array.from(new Set([defaultCurrency, selectedCurrency, ...(report.data?.available_currencies ?? [])])).sort();
    const csvName = (value: string) => /^[\s\x00-\x20]*[=+\-@]/u.test(value) ? "'" + value : value;
    const [onlyRises, setOnlyRises] = useState(false);

    const rows = useMemo(() => (data?.rows ?? []).filter((row) => ! onlyRises || (row.impact ?? 0) > 0), [data, onlyRises]);
    const risen = (data?.rows ?? []).filter((row) => (row.impact ?? 0) > 0);
    const worst = risen[0];
    const netEffect = data?.totals.rise != null && data.totals.drop != null ? data.totals.rise + data.totals.drop : null;
    const displayAmount = (value: number | null) => value === null ? "—" : formatAmount(value);

    function exportCsv(): void {
        if (! data || report.loading) {
            return;
        }

        downloadCsv('purchase-prices-' + currency + '-' + report.range.from + '-' + report.range.to + '.csv', [
            [text('العملة', 'Currency'), currency],
            [text('من','From'), report.range.from, text('إلى','To'), report.range.to],
            [text('المادة', 'Material'), text('الوحدة','Unit'), text('الكمية المشتراة', 'Quantity bought'), text('سعر الفترة السابقة', 'Previous price'), text('السعر الآن', 'Price now'), text('آخر سعر', 'Last price'), text('التغيّر %', 'Change %'), text('أثره على الكلفة', 'Effect on cost')],
            ...rows.map((row) => [csvName(row.name), csvName(row.unit ?? ''), row.quantity, row.previous_price, row.price, row.last_price, row.change_percent, row.impact]),
        ]);
    }

    return (
        <ReportShell
            ar={ar}
            title={text('أسعار الشراء', 'Purchase prices')}
            question={text('هل اشتريت المادة نفسها بسعر أغلى هذه المرة؟ وكم كلّفتني الزيادة؟', 'Did I pay more for the same material this time? What did the rise cost me?')}
            period={report.period}
            range={report.range}
            onChange={report.change}
            periods={['last_3_months', 'this_year', 'last_year', 'last_month', 'this_month']}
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
                        <StatCard label={text('أثر ارتفاع الأسعار', 'Price increase effect')} value={displayAmount(data.totals.rise)} currency={currency} tone={(data.totals.rise ?? 0) > 0 ? 'text-red-700' : ''} hint={risen.length + ' ' + text('مادة ارتفع سعرها', 'materials rose')} />
                        <StatCard label={text('أثر انخفاض الأسعار', 'Price decrease effect')} value={displayAmount(data.totals.drop === null ? null : Math.abs(data.totals.drop))} currency={currency} tone={(data.totals.drop ?? 0) < 0 ? 'text-emerald-700' : ''} />
                        <StatCard label={text('الأثر الصافي', 'Net effect')} value={displayAmount(netEffect)} currency={currency} tone={netEffect === null ? '' : netEffect > 0 ? 'text-red-700' : 'text-emerald-700'} hint={text('موجب = كلفة أكبر', 'positive = a higher cost')} />
                        <StatCard label={text('مواد اشتريتها', 'Materials bought')} value={String(data.rows.length)} />
                    </StatGrid>

                    <Sentence>
                        {text('التغطية: ', 'Comparison coverage: ')}{data.totals.compared_products} / {data.totals.linked_products} {text('منتج مرتبط؛ مقارنة بالفترة ', 'linked products; previous period ')}{data.previous_from} – {data.previous_to}.
                        {netEffect === null ? text(' لا توجد مقارنة موثوقة.', ' No reliable comparison.') : text(' الأثر المقارن فقط: ', ' Comparable price effect only: ') + formatAmount(netEffect) + ' ' + currency}
                        {worst && <span> · {text('أكبر ارتفاع: ', 'Largest increase: ')}{worst.name}</span>}
                    </Sentence>

                    <label className="mt-4 flex cursor-pointer items-center gap-2 text-xs font-semibold print:hidden">
                        <input type="checkbox" checked={onlyRises} onChange={(event) => setOnlyRises(event.target.checked)} />
                        {text('ما ارتفع سعره فقط', 'Only what went up')}
                    </label>

                    <TableCard>
                        <table className="w-full min-w-[720px] text-xs">
                            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                <tr>
                                    <th className="px-4 py-3 text-start font-semibold">{text('المادة', 'Material')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('الكمية المشتراة', 'Quantity bought')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('سعر الفترة السابقة', 'Previous price')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-bold text-[var(--ac-text)]">{text('السعر الآن', 'Price now')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('آخر سعر صافٍ', 'Last net price')}</th>
                                    <th className="px-3 py-3 text-start font-semibold">{text('التغيّر', 'Change')}</th>
                                    <th dir="ltr" className="px-4 py-3 text-end font-bold text-[var(--ac-text)]">{text('أثره على الكلفة', 'Effect on cost')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row) => (
                                    <tr key={row.id} className="border-t border-[var(--ac-line)]">
                                        <td className="px-4 py-2.5 text-start font-semibold">{row.name}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{row.quantity === null ? '—' : formatAmount(row.quantity) + ' ' + (row.unit ?? '')}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums text-[var(--ac-text-muted)]">{row.previous_price === null ? '—' : formatAmount(row.previous_price)}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end font-bold tabular-nums">{displayAmount(row.price)}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{displayAmount(row.last_price)}</td>
                                        <td className="px-3 py-2.5">
                                            {row.change_percent === null
                                                ? <Chip tone="neutral">{text('لا مقارنة', 'No comparison')}</Chip>
                                                : Math.abs(row.change_percent) < 0.05
                                                    ? <Chip tone="neutral">{text('ثابت', 'Steady')}</Chip>
                                                    : <Chip tone={row.change_percent > 0 ? 'bad' : 'good'}><bdi dir="ltr">{row.change_percent > 0 ? '+' : ''}{formatAmount(row.change_percent)}%</bdi></Chip>}
                                        </td>
                                        <td dir="ltr" className={'px-4 py-2.5 text-end font-bold tabular-nums ' + ((row.impact ?? 0) > 0 ? 'text-red-700' : (row.impact ?? 0) < 0 ? 'text-emerald-700' : '')}>{row.impact === null ? '—' : formatAmount(row.impact)}</td>
                                    </tr>
                                ))}
                                {rows.length === 0 && <tr><td colSpan={7} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا شيء لعرضه.', 'Nothing to show.')}</td></tr>}
                            </tbody>
                        </table>
                    </TableCard>

                    <Note>
                        {text('متوسط سعر الفاتورة بعد خصم البند وقبل الضريبة، وليس النقد المدفوع. الأثر = فرق السعر × كمية الفترة الحالية للمنتجات ذات الوحدة المسجلة المتطابقة فقط. تستبعد المقارنة الأسعار التقديرية أو الوحدات المختلطة أو المجهولة أو البنود غير المرتبطة؛ لا يمثل الأثر تكلفة الإنتاج أو وفراً محققاً.', 'Weighted invoice price after line discount and before tax, not cash paid. Effect = price difference × current quantity only for matching recorded units. Estimated prices, mixed or unknown units and unlinked lines are excluded from comparison; effect is not production cost or realized savings.')}
                    </Note>
                </>
            )}
        </ReportShell>
    );
}
