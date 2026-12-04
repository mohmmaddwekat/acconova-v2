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
    quantity: number;
    price: number;
    previous_price: number | null;
    last_price: number;
    change_percent: number | null;
    impact: number | null;
};

type Prices = { rows: Row[]; totals: { rise: number; drop: number }; previous_from: string; previous_to: string };

export default function PurchasePricesReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const currency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? '';
    const report = useReport<Prices>('/api/reports/purchase-prices', text('تعذّر تحميل التقرير.', 'The report could not be loaded.'), 'last_3_months');
    const data = report.data;
    const [onlyRises, setOnlyRises] = useState(false);

    const rows = useMemo(() => (data?.rows ?? []).filter((row) => ! onlyRises || (row.impact ?? 0) > 0), [data, onlyRises]);
    const risen = (data?.rows ?? []).filter((row) => (row.impact ?? 0) > 0);
    const worst = risen[0];

    function exportCsv(): void {
        if (! data) {
            return;
        }

        downloadCsv('purchase-prices-' + report.range.from + '-' + report.range.to + '.csv', [
            [text('المادة', 'Material'), text('الكمية المشتراة', 'Quantity bought'), text('سعر الفترة السابقة', 'Previous price'), text('السعر الآن', 'Price now'), text('آخر سعر', 'Last price'), text('التغيّر %', 'Change %'), text('أثره على الكلفة', 'Effect on cost')],
            ...rows.map((row) => [row.name, row.quantity, row.previous_price, row.price, row.last_price, row.change_percent, row.impact]),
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
            exportDisabled={! data}
            error={report.error}
            loading={report.loading}
            hasData={data !== null}
        >
            {data && (
                <>
                    <StatGrid>
                        <StatCard label={text('زيادة الأسعار كلّفتني', 'Price rises cost me')} value={formatAmount(data.totals.rise)} currency={currency} tone={data.totals.rise > 0 ? 'text-red-700' : ''} hint={risen.length + ' ' + text('مادة ارتفع سعرها', 'materials rose')} />
                        <StatCard label={text('انخفاض الأسعار وفّر عليّ', 'Price drops saved me')} value={formatAmount(Math.abs(data.totals.drop))} currency={currency} tone={data.totals.drop < 0 ? 'text-emerald-700' : ''} />
                        <StatCard label={text('الأثر الصافي', 'Net effect')} value={formatAmount(data.totals.rise + data.totals.drop)} currency={currency} tone={data.totals.rise + data.totals.drop > 0 ? 'text-red-700' : 'text-emerald-700'} hint={text('موجب = كلفة أكبر', 'positive = a higher cost')} />
                        <StatCard label={text('مواد اشتريتها', 'Materials bought')} value={String(data.rows.length)} />
                    </StatGrid>

                    <Sentence>
                        {data.rows.length === 0
                            ? text('لا مشتريات في هذه الفترة.', 'No purchases in this period.')
                            : text(
                                'مقارنة بالفترة السابقة (' + data.previous_from + ' إلى ' + data.previous_to + ')، ' + (data.totals.rise + data.totals.drop >= 0 ? 'ارتفعت كلفة مشترياتك ' : 'انخفضت كلفة مشترياتك ') + formatAmount(Math.abs(data.totals.rise + data.totals.drop)) + ' ' + currency + ' بسبب تغيّر الأسعار فقط' + (worst ? '. الأكثر أثراً: ' + worst.name + ' (+' + formatAmount(worst.change_percent ?? 0) + '%)' : '') + '.',
                                'Against the previous period (' + data.previous_from + ' to ' + data.previous_to + '), your purchases ' + 'cost ' + formatAmount(Math.abs(data.totals.rise + data.totals.drop)) + ' ' + currency + (data.totals.rise + data.totals.drop >= 0 ? ' more' : ' less') + ' because of price changes alone' + (worst ? '. Biggest: ' + worst.name + ' (+' + formatAmount(worst.change_percent ?? 0) + '%)' : '') + '.',
                            )}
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
                                    <th className="px-3 py-3 text-start font-semibold">{text('التغيّر', 'Change')}</th>
                                    <th dir="ltr" className="px-4 py-3 text-end font-bold text-[var(--ac-text)]">{text('أثره على الكلفة', 'Effect on cost')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row) => (
                                    <tr key={row.id} className="border-t border-[var(--ac-line)]">
                                        <td className="px-4 py-2.5 text-start font-semibold">{row.name}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(row.quantity)}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums text-[var(--ac-text-muted)]">{row.previous_price === null ? '—' : formatAmount(row.previous_price)}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end font-bold tabular-nums">{formatAmount(row.price)}</td>
                                        <td className="px-3 py-2.5">
                                            {row.change_percent === null
                                                ? <Chip tone="neutral">{text('جديد', 'New')}</Chip>
                                                : Math.abs(row.change_percent) < 0.05
                                                    ? <Chip tone="neutral">{text('ثابت', 'Steady')}</Chip>
                                                    : <Chip tone={row.change_percent > 0 ? 'bad' : 'good'}><bdi dir="ltr">{row.change_percent > 0 ? '+' : ''}{formatAmount(row.change_percent)}%</bdi></Chip>}
                                        </td>
                                        <td dir="ltr" className={'px-4 py-2.5 text-end font-bold tabular-nums ' + ((row.impact ?? 0) > 0 ? 'text-red-700' : (row.impact ?? 0) < 0 ? 'text-emerald-700' : '')}>{row.impact === null ? '—' : formatAmount(row.impact)}</td>
                                    </tr>
                                ))}
                                {rows.length === 0 && <tr><td colSpan={6} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا شيء لعرضه.', 'Nothing to show.')}</td></tr>}
                            </tbody>
                        </table>
                    </TableCard>

                    <Note>
                        {text('السعر هو متوسط ما دفعته لكل وحدة (بعد الخصم وقبل الضريبة) مرجّحاً بالكمية. «أثره على الكلفة» = (السعر الآن − سعر الفترة السابقة) × الكمية المشتراة الآن. المادة التي لم تُشترَ في الفترة السابقة تظهر «جديد» بلا أثر.', 'The price is the average paid per unit (after discount and before tax), weighted by quantity. "Effect on cost" = (price now − previous price) × the quantity bought now. A material not bought in the previous period shows "New" with no effect.')}
                    </Note>
                </>
            )}
        </ReportShell>
    );
}
