import { useLocale } from '@/lib/i18n';
import { cashCategoryLabel, downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import type { AppPageProps } from '@/types/app';
import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';

type Month = {
    revenue: number;
    sales_discounts: number;
    cost_of_goods: number;
    gross_profit: number;
    expenses: Record<string, number>;
    expenses_total: number;
    wages: number;
    net_profit: number;
};

type Statement = {
    from: string;
    to: string;
    months: Record<string, Month>;
    totals: Month;
    notes: {
        lines_without_cost: number;
        other_adjustments: { customer_extra: number; supplier_discount: number; supplier_extra: number };
    };
};

export default function IncomeStatement() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const currency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? '';

    const report = useReport<Statement>('/api/reports/income-statement', text('تعذّر تحميل قائمة الدخل.', 'The income statement could not be loaded.'));
    const data = report.data;

    const monthKeys = useMemo(() => Object.keys(data?.months ?? {}), [data]);
    const categories = useMemo(() => {
        const names = new Set<string>();

        Object.values(data?.months ?? {}).forEach((month) => Object.keys(month.expenses).forEach((name) => names.add(name)));

        return [...names].sort((a, b) => (data?.totals.expenses[b] ?? 0) - (data?.totals.expenses[a] ?? 0));
    }, [data]);

    const currentMonth = new Date().toISOString().slice(0, 7);
    const monthName = (key: string): string => new Intl.DateTimeFormat(ar ? 'ar' : 'en', { month: 'short', year: '2-digit' }).format(new Date(Number(key.slice(0, 4)), Number(key.slice(5, 7)) - 1, 1));
    const totals = data?.totals;
    const margin = totals && totals.revenue > 0 ? (totals.net_profit / totals.revenue) * 100 : null;
    const grossMargin = totals && totals.revenue > 0 ? (totals.gross_profit / totals.revenue) * 100 : null;
    const best = monthKeys.reduce<string | null>((top, key) => (data && (top === null || data.months[key].net_profit > data.months[top].net_profit) ? key : top), null);
    const worst = monthKeys.reduce<string | null>((low, key) => (data && (low === null || data.months[key].net_profit < data.months[low].net_profit) ? key : low), null);

    const rows: Array<{ key: string; label: string; kind: 'line' | 'sub' | 'total'; values: (month: Month) => number; indent?: boolean; negative?: boolean }> = [
        { key: 'revenue', label: text('المبيعات (بدون الضريبة)', 'Sales (before tax)'), kind: 'line', values: (month) => month.revenue },
        { key: 'discounts', label: text('خصومات أعطيتها للعملاء بعد البيع', 'Discounts given to customers after the sale'), kind: 'line', values: (month) => -month.sales_discounts, negative: true },
        { key: 'cogs', label: text('كلفة المواد للبضاعة المباعة', 'Cost of the materials sold'), kind: 'line', values: (month) => -month.cost_of_goods, negative: true },
        { key: 'gross', label: text('الربح الإجمالي', 'Gross profit'), kind: 'total', values: (month) => month.gross_profit },
        ...categories.map((category) => ({
            key: 'exp-' + category,
            label: cashCategoryLabel(category, ar),
            kind: 'sub' as const,
            indent: true,
            negative: true,
            values: (month: Month) => -(month.expenses[category] ?? 0),
        })),
        { key: 'expenses', label: text('مصاريف التشغيل (المدفوعة)', 'Running expenses (paid)'), kind: 'line', values: (month) => -month.expenses_total, negative: true },
        { key: 'wages', label: text('أجور الموظفين (المستحقة)', 'Staff wages (earned)'), kind: 'line', values: (month) => -month.wages, negative: true },
        { key: 'net', label: text('صافي الربح', 'Net profit'), kind: 'total', values: (month) => month.net_profit },
    ];

    function exportCsv(): void {
        if (! data) {
            return;
        }

        downloadCsv('income-statement-' + data.from + '-' + data.to + '.csv', [
            [text('البند', 'Item'), ...monthKeys, text('المجموع', 'Total')],
            ...rows.map((row) => [row.label, ...monthKeys.map((key) => row.values(data.months[key])), row.values(data.totals)]),
        ]);
    }

    const cell = (value: number, kind: 'line' | 'sub' | 'total', negative?: boolean): string => {
        if (kind === 'total') {
            return value >= 0 ? 'text-emerald-700' : 'text-red-700';
        }

        return negative && value < 0 ? 'text-[var(--ac-text-soft)]' : '';
    };

    return (
        <ReportShell
            ar={ar}
            title={text('قائمة الدخل', 'Income statement')}
            question={text('كم ربحت؟ المبيعات ناقص كلفة المواد ناقص المصاريف والأجور، شهراً بشهر.', 'How much did you make? Sales, less the cost of materials, less running expenses and wages, month by month.')}
            period={report.period}
            range={report.range}
            onChange={report.change}
            onExport={exportCsv}
            exportDisabled={! data}
            error={report.error}
            loading={report.loading}
            hasData={data !== null}
        >
            {totals && data && (
                    <>
                        <section className="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            {[
                                { label: text('المبيعات', 'Sales'), value: totals.revenue, tone: '' },
                                { label: text('الربح الإجمالي', 'Gross profit'), value: totals.gross_profit, tone: totals.gross_profit >= 0 ? 'text-emerald-700' : 'text-red-700', hint: grossMargin !== null ? formatAmount(grossMargin) + '%' : '' },
                                { label: text('المصاريف والأجور', 'Expenses and wages'), value: totals.expenses_total + totals.wages, tone: '' },
                                { label: text('صافي الربح', 'Net profit'), value: totals.net_profit, tone: totals.net_profit >= 0 ? 'text-emerald-700' : 'text-red-700', hint: margin !== null ? formatAmount(margin) + '%' : '' },
                            ].map((card) => (
                                <div key={card.label} className="rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 shadow-[var(--ac-shadow-soft)]">
                                    <div className="text-[11px] font-semibold text-[var(--ac-text-muted)]">{card.label}</div>
                                    <div className={'mt-1 text-2xl font-bold tabular-nums ' + card.tone} dir="ltr">{formatAmount(card.value)} <span className="text-xs font-semibold text-[var(--ac-text-muted)]">{currency}</span></div>
                                    {card.hint && <div className="mt-1 text-[11px] text-[var(--ac-text-muted)]">{text('من المبيعات: ', 'Of sales: ')}<bdi>{card.hint}</bdi></div>}
                                </div>
                            ))}
                        </section>

                        <p className="mt-4 rounded-[16px] bg-[var(--ac-accent-soft)] p-4 text-sm leading-7 text-[var(--ac-text)]">
                            {totals.revenue === 0
                                ? text('لا مبيعات في هذه الفترة.', 'No sales in this period.')
                                : text(
                                    'في هذه الفترة بعت بـ ' + formatAmount(totals.revenue) + ' ' + currency + '، وبقي بعد كلفة المواد ' + formatAmount(totals.gross_profit) + '، وبعد المصاريف والأجور ' + (totals.net_profit >= 0 ? 'ربحت ' : 'خسرت ') + formatAmount(Math.abs(totals.net_profit)) + '.'
                                    + (monthKeys.length > 1 && best && worst ? ' أفضل شهر ' + monthName(best) + '، وأضعف شهر ' + monthName(worst) + '.' : ''),
                                    'In this period you sold ' + formatAmount(totals.revenue) + ' ' + currency + ', kept ' + formatAmount(totals.gross_profit) + ' after the materials, and after expenses and wages you ' + (totals.net_profit >= 0 ? 'made ' : 'lost ') + formatAmount(Math.abs(totals.net_profit)) + '.'
                                    + (monthKeys.length > 1 && best && worst ? ' Best month ' + monthName(best) + ', weakest ' + monthName(worst) + '.' : ''),
                                )}
                        </p>

                        <section className="mt-5 overflow-x-auto rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-[var(--ac-shadow-soft)]">
                            <table className="w-full min-w-[640px] text-xs">
                                <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                    <tr>
                                        <th className="sticky start-0 bg-[var(--ac-surface-soft)] px-4 py-3 text-start font-semibold">{text('البند', 'Item')}</th>
                                        {monthKeys.map((key) => <th key={key} dir="ltr" className="whitespace-nowrap px-3 py-3 text-end font-semibold">{monthName(key)}{key === currentMonth && <span className="block text-[9px] font-normal text-amber-700">{text('الشهر الجاري', 'this month')}</span>}</th>)}
                                        <th dir="ltr" className="whitespace-nowrap px-4 py-3 text-end font-bold text-[var(--ac-text)]">{text('المجموع', 'Total')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.filter((row) => row.kind === 'total' || ['revenue', 'cogs', 'expenses', 'wages'].includes(row.key) || monthKeys.some((key) => row.values(data.months[key]) !== 0)).map((row) => (
                                        <tr key={row.key} className={'border-t border-[var(--ac-line)] ' + (row.kind === 'total' ? 'bg-[var(--ac-surface-soft)] font-bold' : '')}>
                                            <td className={'sticky start-0 px-4 py-2.5 text-start ' + (row.kind === 'total' ? 'bg-[var(--ac-surface-soft)]' : 'bg-[var(--ac-surface)]') + (row.indent ? ' ps-8 text-[var(--ac-text-muted)]' : '')}>{row.label}</td>
                                            {monthKeys.map((key) => {
                                                const value = row.values(data.months[key]);

                                                return <td key={key} dir="ltr" className={'whitespace-nowrap px-3 py-2.5 text-end tabular-nums ' + cell(value, row.kind, row.negative)}>{value === 0 ? <span className="opacity-40">0</span> : formatAmount(value)}</td>;
                                            })}
                                            <td dir="ltr" className={'whitespace-nowrap px-4 py-2.5 text-end font-semibold tabular-nums ' + cell(row.values(totals), row.kind, row.negative)}>{formatAmount(row.values(totals))}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </section>

                        <section className="mt-5 grid gap-3 text-xs leading-6 text-[var(--ac-text-muted)] lg:grid-cols-2">
                            <div className="rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4">
                                <h2 className="mb-1 text-sm font-bold text-[var(--ac-text)]">{text('كيف تُحسب الأرقام؟', 'How the numbers are worked out')}</h2>
                                <ul className="list-disc space-y-1 ps-5">
                                    <li>{text('المبيعات: فواتير البيع المصدرة بتاريخ الفاتورة، بعد الخصم وقبل الضريبة. المسودات والفواتير الملغاة أو المصحَّحة لا تُحسب.', 'Sales: issued sales invoices by invoice date, after discount and before tax. Drafts and voided or corrected invoices are left out.')}</li>
                                    <li>{text('الخصومات بعد البيع: الخصم على فاتورة، وقيد الفروقات الذي يخفض ما على العميل.', 'Discounts after the sale: a discount on an invoice, and a difference entry that lowers what the customer owes.')}</li>
                                    <li>{text('كلفة المواد: مواد الوصفة فقط للكمية المباعة، حتى لا تُحسب الأجور والمصاريف مرتين.', 'Cost of materials: the recipe materials of the quantity sold only, so wages and bills are not counted twice.')}</li>
                                    <li>{text('المصاريف: المدفوعة فعلاً بتاريخ الدفع (كهرباء، إيجار، صيانة…)، دون دفعات الموردين وشراء المواد.', 'Expenses: paid out on the payment date (utilities, rent, maintenance…), without supplier payments and material purchases.')}</li>
                                    <li>{text('الأجور: ما استحقه الموظفون في الشهر، لا ما دُفع لهم.', 'Wages: what staff earned in the month, not what was paid to them.')}</li>
                                </ul>
                            </div>
                            <div className="rounded-[16px] border border-amber-200 bg-amber-50 p-4 text-amber-900">
                                <h2 className="mb-1 text-sm font-bold">{text('ملاحظات على الدقة', 'Notes on accuracy')}</h2>
                                <ul className="list-disc space-y-1 ps-5">
                                    {data.notes.lines_without_cost > 0 && <li>{text(data.notes.lines_without_cost + ' من بنود البيع بلا كلفة مسجّلة، فكلفتها صفر والربح قد يكون أعلى من الواقع.', data.notes.lines_without_cost + ' sales lines have no recorded cost, so their cost is zero and profit may be overstated.')}</li>}
                                    <li>{text('لا يوجد مستند مرتجع في النظام: تصحيح الفاتورة يستبدلها، فالمبيعات هنا هي النسخة الأخيرة فقط.', 'There is no return document in the system: correcting an invoice replaces it, so sales here are the latest version only.')}</li>
                                    {(data.notes.other_adjustments.customer_extra > 0 || data.notes.other_adjustments.supplier_discount > 0 || data.notes.other_adjustments.supplier_extra > 0) && (
                                        <li>{text('قيود فروقات أخرى لا تدخل في صافي الربح (لأنها تصحيح أرصدة غالباً): على العملاء ' + formatAmount(data.notes.other_adjustments.customer_extra) + '، خصم من الموردين ' + formatAmount(data.notes.other_adjustments.supplier_discount) + '، زيادة للموردين ' + formatAmount(data.notes.other_adjustments.supplier_extra) + '.', 'Other difference entries are not in net profit (they are mostly balance corrections): charged to customers ' + formatAmount(data.notes.other_adjustments.customer_extra) + ', discounts from suppliers ' + formatAmount(data.notes.other_adjustments.supplier_discount) + ', extra owed to suppliers ' + formatAmount(data.notes.other_adjustments.supplier_extra) + '.')}</li>
                                    )}
                                    <li>{text('كلفة المواد تعتمد على أسعار المواد المسجّلة في المنتجات.', 'The cost of materials relies on the material prices recorded on the products.')}</li>
                                </ul>
                            </div>
                        </section>
                    </>
            )}
        </ReportShell>
    );
}
