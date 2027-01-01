import { ElectricityExpenses, type ElectricityData } from '@/pages/Reports/ElectricityExpenses';
import { useLocale } from '@/lib/i18n';
import { cashCategoryLabel, downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import type { AppPageProps } from '@/types/app';
import { Link, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { ProfitReview, type ProfitReviewData } from './ProfitReview';

type Month = {
    revenue: number;
    sales_discounts: number;
    cost_of_goods: number | null;
    gross_profit: number | null;
    expenses: Record<string, number>;
    expenses_total: number;
    wages: number;
    net_profit: number | null;
};

type Statement = ProfitReviewData & {
    estimate?: {
        before_missing_costs: number;
        items: { month: string; number: string | null; name: string; quantity: number; unit: string; price: number | null; material_period: string | null }[];
    } | null;
    currency: string;
    electricity?: ElectricityData;
    from: string;
    to: string;
    months: Record<string, Month>;
    totals: Month;
    business_position?: { as_of: string; receivables: number; payables: number; stock_value: number };
    sales_position: { as_of: string; invoice_total: number; outstanding: number };
    cash_position?: { closing: number; pending_in: number; pending_out: number; staff_paid: number; currency: string };
    notes: {
        returns: number;
        return_posting_available: boolean;
        lines_without_cost: number;
        other_adjustments: { customer_extra: number; supplier_discount: number; supplier_extra: number };
    };
};

function ProfitEstimate({ estimate, ar, currency, months }: {
    estimate: NonNullable<Statement['estimate']>; ar: boolean; currency: string; months: Month[];
}) {
    const [prices, setPrices] = useState(() => estimate.items.map(item => String(item.price ?? '')));
    const complete = months.filter(month => month.net_profit !== null);
    const missing = prices.filter(price => !Number.isFinite(Number(price)) || Number(price) <= 0).length;
    const net = estimate.items.reduce((sum, item, i) => sum - Number(prices[i]) * item.quantity, estimate.before_missing_costs);
    return (
        <section className="mt-4 space-y-3 rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 text-sm">
            <h2 className="text-lg font-bold" aria-live="polite">
                {missing ? (ar ? `أدخل تكلفة الوحدة لـ ${missing} من البنود لحساب التقدير` : `Enter ${missing} missing unit costs to estimate profit`)
                    : <>{ar ? 'صافي الربح التقديري للفترة' : 'Estimated net profit for the period'} <bdi dir="ltr">{formatAmount(net)} {currency}</bdi></>}
            </h2>
            {complete.length > 0 && <p>{ar ? 'صافي الأشهر المكتملة فقط' : 'Net for complete months only'} ({complete.length}/{months.length}) <bdi dir="ltr">{formatAmount(complete.reduce((sum, m) => sum + (m.net_profit ?? 0), 0))} {currency}</bdi></p>}
            <p>{ar ? 'قد يكون شهر تكلفة المواد المقترحة لاحقًا للبيع. راجع التكلفة دون الأجور والمصاريف. التعديلات مؤقتة ولا تغيّر الفواتير.' : 'Proposed materials may be from a later period. Exclude wages and overhead. Temporary edits do not change invoices.'}</p>
            {estimate.items.map((item, i) => (
                <label key={i} className="flex flex-wrap items-center justify-between gap-2 border-t border-[var(--ac-line)] pt-2">
                    <span><bdi>{item.month}</bdi> · <bdi>{item.number}</bdi> · {item.name} · <bdi>{item.quantity} {item.unit}</bdi>
                        <small className="block">{item.material_period ? (ar ? 'تكلفة مواد شهر ' : 'Materials from ') + item.material_period : item.price ? (ar ? 'تكلفة المنتج الحالية' : 'Current product cost') : (ar ? 'بحاجة لتكلفة الوحدة' : 'Unit cost needed')}</small>
                    </span>
                    <span>{ar ? 'تكلفة الوحدة' : 'Unit cost'} ({currency}) <input type="number" min="0" step="any" dir="ltr"
                        className="w-32 rounded-lg border border-[var(--ac-line)] bg-transparent p-2"
                        value={prices[i]} onChange={event => {
                            const next = [...prices];
                            next[i] = event.target.value;
                            setPrices(next);
                        }} /></span>
                </label>
            ))}
        </section>
    );
}

export default function IncomeStatement() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const fallbackCurrency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? '';
    const fmt = (v: number | null) => v === null ? '—' : formatAmount(v);

    const report = useReport<Statement>('/api/reports/income-statement', text('تعذّر تحميل قائمة الدخل.', 'The income statement could not be loaded.'));
    const data = report.data;
    const currency = data?.currency ?? fallbackCurrency;

    const monthKeys = useMemo(() => Object.keys(data?.months ?? {}), [data]);
    const categories = useMemo(() => {
        const names = new Set<string>();

        Object.values(data?.months ?? {}).forEach((month) => Object.keys(month.expenses).forEach((name) => names.add(name)));

        return [...names].sort((a, b) => (data?.totals.expenses[b] ?? 0) - (data?.totals.expenses[a] ?? 0));
    }, [data]);

    const currentMonth = new Date().toISOString().slice(0, 7);
    const monthName = (key: string): string => new Intl.DateTimeFormat(ar ? 'ar' : 'en', { month: 'short', year: '2-digit' }).format(new Date(Number(key.slice(0, 4)), Number(key.slice(5, 7)) - 1, 1));
    const totals = data?.totals;
    const netSales = totals ? totals.revenue - totals.sales_discounts : 0;
    const margin = totals && totals.net_profit !== null && netSales > 0 ? (totals.net_profit / netSales) * 100 : null;
    const grossMargin = totals && totals.gross_profit !== null && netSales > 0 ? (totals.gross_profit / netSales) * 100 : null;
    const best = monthKeys.reduce<string | null>((top, key) => (data && data.months[key].net_profit !== null && (top === null || data.months[key].net_profit! > (data.months[top].net_profit ?? -Infinity)) ? key : top), null);
    const worst = monthKeys.reduce<string | null>((low, key) => (data && data.months[key].net_profit !== null && (low === null || data.months[key].net_profit! < (data.months[low].net_profit ?? Infinity)) ? key : low), null);

    const rows: Array<{ key: string; label: string; kind: 'line' | 'sub' | 'total'; values: (month: Month) => number | null; indent?: boolean; negative?: boolean }> = [
        { key: 'revenue', label: text('المبيعات (بدون الضريبة)', 'Sales (before tax)'), kind: 'line', values: (month) => month.revenue },
        { key: 'discounts', label: text('خصومات أعطيتها للعملاء بعد البيع', 'Discounts given to customers after the sale'), kind: 'line', values: (month) => -month.sales_discounts, negative: true },
        { key: 'cogs', label: text('كلفة المواد للبضاعة المباعة', 'Cost of the materials sold'), kind: 'line', values: (month) => month.cost_of_goods === null ? null : -month.cost_of_goods, negative: true },
        { key: 'gross', label: text('الربح الإجمالي', 'Gross profit'), kind: 'total', values: (month) => month.gross_profit },
        ...categories.map((category) => ({
            key: 'exp-' + category,
            label: cashCategoryLabel(category, ar),
            kind: 'sub' as const,
            indent: true,
            negative: true,
            values: (month: Month) => -(month.expenses[category] ?? 0),
        })),
        { key: 'expenses', label: text('مصاريف التشغيل المسجلة', 'Recorded operating expenses'), kind: 'line', values: (month) => -month.expenses_total, negative: true },
        { key: 'wages', label: text('أجور الموظفين (المستحقة)', 'Staff wages (earned)'), kind: 'line', values: (month) => -month.wages, negative: true },
        { key: 'net', label: text('صافي الربح', 'Net profit'), kind: 'total', values: (month) => month.net_profit },
    ];

    function exportCsv(): void {
        if (! data) {
            return;
        }

        downloadCsv('income-statement-' + data.from + '-' + data.to + '.csv', [
            [text('البند', 'Item') + ' (' + currency + ')', ...monthKeys, text('المجموع', 'Total')],
            ...rows.map((row) => [row.label, ...monthKeys.map((key) => row.values(data.months[key])), row.values(data.totals)]),
        ]);
    }

    const cell = (value: number | null, kind: 'line' | 'sub' | 'total', negative?: boolean): string => {
        if (value === null) return 'text-[var(--ac-text-muted)]';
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
                                { label: text('الربح الإجمالي', 'Gross profit'), value: totals.gross_profit, tone: totals.gross_profit === null ? '' : totals.gross_profit >= 0 ? 'text-emerald-700' : 'text-red-700', hint: grossMargin !== null ? formatAmount(grossMargin) + '%' : '' },
                                { label: text('المصاريف والأجور', 'Expenses and wages'), value: totals.expenses_total + totals.wages, tone: '' },
                                { label: text('نتيجة التشغيل المسجلة', 'Recorded operating result'), value: totals.net_profit, tone: totals.net_profit === null ? '' : totals.net_profit >= 0 ? 'text-emerald-700' : 'text-red-700', hint: margin !== null ? formatAmount(margin) + '%' : text('راجع البنود أدناه', 'Review items below') },
                            ].map((card) => (
                                <div key={card.label} className="rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 shadow-[var(--ac-shadow-soft)]">
                                    <div className="text-[11px] font-semibold text-[var(--ac-text-muted)]">{card.label}</div>
                                    <div className={'mt-1 text-2xl font-bold tabular-nums ' + card.tone} dir="ltr">{fmt(card.value)} <span className="text-xs font-semibold text-[var(--ac-text-muted)]">{currency}</span></div>
                                    {card.hint && <div className="mt-1 text-[11px] text-[var(--ac-text-muted)]">{text('من المبيعات: ', 'Of sales: ')}<bdi>{card.hint}</bdi></div>}
                                </div>
                            ))}
                        </section>

                        {data.estimate && <ProfitEstimate key={JSON.stringify([data.from, data.to, data.estimate])} estimate={data.estimate} currency={currency} ar={ar} months={Object.values(data.months)} />}

                        <p className="mt-3 text-sm">{text('صافي المبيعات بعد الخصومات والمرتجعات المرحّلة', 'Net sales after discounts and posted returns')} <bdi>{fmt(netSales)} {currency}</bdi>
                            {data.notes.returns > 0 && <> · {text('مرتجعات مخصومة مسبقًا', 'Returns already deducted')} <bdi>{fmt(data.notes.returns)}</bdi></>}
                        </p>
                        {!data.notes.return_posting_available && <p className="mt-2 text-sm font-semibold">{text('لا يتوفر تاريخ ترحيل للمرتجعات في قاعدة البيانات. راجع أي مردودات غير مخصومة قبل اعتماد المبيعات.', 'Return posting dates unavailable. Check for unrecorded returns before using sales.')}</p>}
                        <ProfitReview key={JSON.stringify([data.from, data.to, data.currency, data.totals])} data={data} ar={ar} />
                        {data.electricity && <ElectricityExpenses data={data.electricity} ar={ar} />}

                        <p className="mt-4 rounded-[16px] bg-[var(--ac-accent-soft)] p-4 text-sm leading-7 text-[var(--ac-text)]">
                            {totals.net_profit === null || totals.gross_profit === null
                                ? text('صافي الربح النهائي بانتظار تثبيت التكاليف الناقصة. التقدير منفصل عن الأرقام المسجلة.', 'Final profit requires verified costs. Estimates are separate from recorded figures.')
                                : totals.revenue === 0
                                ? text('لا مبيعات في هذه الفترة.', 'No sales in this period.')
                                : text(
                                    'في هذه الفترة بعت بـ ' + formatAmount(totals.revenue) + ' ' + currency + '، وبقي بعد كلفة المواد ' + formatAmount(totals.gross_profit) + '، وبعد المصاريف والأجور ' + (totals.net_profit >= 0 ? 'ربحت ' : 'خسرت ') + formatAmount(Math.abs(totals.net_profit)) + '.'
                                    + (monthKeys.length > 1 && best && worst ? ' أفضل شهر ' + monthName(best) + '، وأضعف شهر ' + monthName(worst) + '.' : ''),
                                    'In this period you sold ' + formatAmount(totals.revenue) + ' ' + currency + ', kept ' + formatAmount(totals.gross_profit) + ' after the materials, and after expenses and wages you ' + (totals.net_profit >= 0 ? 'made ' : 'lost ') + formatAmount(Math.abs(totals.net_profit)) + '.'
                                    + (monthKeys.length > 1 && best && worst ? ' Best month ' + monthName(best) + ', weakest ' + monthName(worst) + '.' : ''),
                                )}
                        </p>

                        <section className="mt-5 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4">
                            <h2 className="text-base font-bold">{text('تفصيل الربح: ماذا يمثل الرقم؟', 'Profit explained: what does the number represent?')}</h2>
                            <div className="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                {[
                                    [text('المبيعات قبل الضريبة', 'Sales before tax'), totals.revenue],
                                    [text('خصومات بعد البيع', 'Post-sale discounts'), -totals.sales_discounts],
                                    [text('تكلفة البضاعة المباعة', 'Cost of goods sold'), totals.cost_of_goods === null ? null : -totals.cost_of_goods],
                                    [text('مصاريف التشغيل المسجلة', 'Recorded operating expenses'), -totals.expenses_total],
                                    [text('الأجور المستحقة', 'Earned wages'), -totals.wages],
                                    [text('صافي الربح المحسوب', 'Calculated net profit'), totals.net_profit],
                                ].map(([label, value]) => <div key={label} className="rounded-xl border border-[var(--ac-line)] p-3"><div className="text-xs text-[var(--ac-text-muted)]">{label}</div><b dir="ltr" className="text-lg tabular-nums">{fmt(typeof value === 'number' ? value : null)} {currency}</b></div>)}
                            </div>
                            <h3 className="mt-5 text-sm font-bold">{text('السيولة والذمم والمخزون — ليست أجزاء من الربح', 'Liquidity, debts and stock — not components of profit')}</h3>
                            <p className="mt-1 text-xs leading-6 text-[var(--ac-text-muted)]">{text('الربح ليس رصيد الصندوق. الذمم تشمل قيمة الفاتورة والضريبة، والشيكات المعلقة ليست نقداً متاحاً. لا تجمع هذه الأرقام مع الربح.', 'Profit is not the cash balance. Receivables include invoice value and tax; pending cheques are not available cash. Do not add these figures to profit.')}</p>
                            <div className="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                {data.sales_position && <div className="rounded-xl border border-[var(--ac-line)] p-3"><div className="text-xs text-[var(--ac-text-muted)]">{text('متبقي فواتير بيع الفترة حتى اليوم', 'Outstanding selected-period sales as of today')} · {data.sales_position.as_of}</div><b dir="ltr" className="text-lg tabular-nums">{formatAmount(data.sales_position.outstanding)} {currency}</b></div>}
                                {data.business_position && [
                                    { label: text('إجمالي ديون العملاء لنا اليوم', 'Total customer debts today'), value: data.business_position.receivables, href: '/app/reports/ar-aging' },
                                    { label: text('إجمالي ديوننا للموردين اليوم', 'Total supplier debts today'), value: data.business_position.payables, href: '/app/reports/ap-aging' },
                                    { label: text('قيمة المخزون اليوم بالتكلفة', 'Inventory value today at cost'), value: data.business_position.stock_value, href: '/app/inventory/intelligence' },
                                ].map(item => <Link key={item.href} href={item.href} className="rounded-xl border border-[var(--ac-line)] p-3 hover:border-[var(--ac-accent)]"><div className="text-xs text-[var(--ac-text-muted)]">{item.label} · {data.business_position?.as_of}</div><b dir="ltr" className="text-lg tabular-nums">{formatAmount(item.value)} {currency}</b></Link>)}
                                {data.cash_position && <>
                                    {[
                                        [text('رصيد التسويات المسجل بنهاية الفترة', 'Recorded settlement balance at period end'), data.cash_position.closing],
                                        [text('شيكات واردة معلقة', 'Pending incoming cheques'), data.cash_position.pending_in],
                                        [text('شيكات صادرة معلقة', 'Pending outgoing cheques'), data.cash_position.pending_out],
                                        [text('دفعات وسلف الموظفين', 'Staff payments and advances'), data.cash_position.staff_paid],
                                    ].map(([label, value]) => <div key={label} className="rounded-xl border border-[var(--ac-line)] p-3"><div className="text-xs text-[var(--ac-text-muted)]">{label}</div><b dir="ltr" className="text-lg tabular-nums">{formatAmount(Number(value))} {data.cash_position?.currency}</b></div>)}
                                    <Link className="rounded-xl border border-[var(--ac-line)] p-3 text-sm font-bold text-[var(--ac-accent)]" href={'/app/reports/cash-box?from=' + data.from + '&to=' + data.to}>{text('افتح كشف صندوق النقدية', 'Open cash box report')}</Link>
                                </>}
                            </div>
                            <div className="mt-3 flex flex-wrap gap-3 text-xs font-semibold text-[var(--ac-accent)]">
                                <Link href={'/app/reports/profitability?from=' + data.from + '&to=' + data.to}>{text('تفصيل الربح حسب المنتج والعميل', 'Profit by product and customer')}</Link>
                                <Link href="/app/reports/ar-aging">{text('ذمم العملاء اليوم', 'Customer debts today')}</Link>
                                <Link href="/app/reports/ap-aging">{text('ذمم الموردين اليوم', 'Supplier debts today')}</Link>
                                <Link href="/app/inventory/intelligence">{text('قيمة البضاعة الموجودة اليوم', 'Current inventory value')}</Link>
                            </div>
                        </section>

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

                                                return <td key={key} dir="ltr" className={'whitespace-nowrap px-3 py-2.5 text-end tabular-nums ' + cell(value, row.kind, row.negative)}>{value === 0 ? <span className="opacity-40">0</span> : fmt(value)}</td>;
                                            })}
                                            <td dir="ltr" className={'whitespace-nowrap px-4 py-2.5 text-end font-semibold tabular-nums ' + cell(row.values(totals), row.kind, row.negative)}>{fmt(row.values(totals))}</td>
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
                                    <li>{text('المصاريف: سندات تشغيل مسجلة غير معكوسة، وتستبعد الشيكات غير المصروفة. ليست إثباتاً مستقلاً لخروج النقد.', 'Expenses: recorded non-reversed operating vouchers, excluding uncleared cheques. Not independent evidence of cash outflow.')}</li>
                                    <li>{text('الأجور: ما استحقه الموظفون في الشهر، لا ما دُفع لهم.', 'Wages: what staff earned in the month, not what was paid to them.')}</li>
                                </ul>
                            </div>
                            <div className="rounded-[16px] border border-amber-200 bg-amber-50 p-4 text-amber-900">
                                <h2 className="mb-1 text-sm font-bold">{text('ملاحظات على الدقة', 'Notes on accuracy')}</h2>
                                <ul className="list-disc space-y-1 ps-5">
                                    {data.notes.lines_without_cost > 0 && <li>{text(data.notes.lines_without_cost + ' من بنود البيع بلا كلفة مثبتة، لذلك لا يعرض الربح أو الكلفة الكلية الناقصة.', data.notes.lines_without_cost + ' sale lines lack evidenced cost; incomplete total costs and profit are unavailable.')}</li>}
                                    <li>{text('لا يوجد مستند مرتجع في النظام: تصحيح الفاتورة يستبدلها، فالمبيعات هنا هي النسخة الأخيرة فقط.', 'There is no return document in the system: correcting an invoice replaces it, so sales here are the latest version only.')}</li>
                                    {(data.notes.other_adjustments.customer_extra > 0 || data.notes.other_adjustments.supplier_discount > 0 || data.notes.other_adjustments.supplier_extra > 0) && (
                                        <li>{text('قيود فروقات أخرى لا تدخل في صافي الربح (لأنها تصحيح أرصدة غالباً): على العملاء ' + formatAmount(data.notes.other_adjustments.customer_extra) + '، خصم من الموردين ' + formatAmount(data.notes.other_adjustments.supplier_discount) + '، زيادة للموردين ' + formatAmount(data.notes.other_adjustments.supplier_extra) + '.', 'Other difference entries are not in net profit (they are mostly balance corrections): charged to customers ' + formatAmount(data.notes.other_adjustments.customer_extra) + ', discounts from suppliers ' + formatAmount(data.notes.other_adjustments.supplier_discount) + ', extra owed to suppliers ' + formatAmount(data.notes.other_adjustments.supplier_extra) + '.')}</li>
                                    )}
                                    <li>{text('كلفة المواد تقديرية من تكلفة الفترة أو فترة سابقة أو لقطة الفاتورة، وتفترض عملة المؤسسة الحالية؛ لا تتوفر عملة مستقلة للقطة التاريخية أو تكلفة شاملة مدققة.', 'Material costs are estimates using same/prior period costs or invoice snapshots in the assumed organization currency; historical cost currency and audited full cost are unavailable.')}</li>
                                </ul>
                            </div>
                        </section>
                    </>
            )}
        </ReportShell>
    );
}
