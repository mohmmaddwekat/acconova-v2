import { useLocale } from '@/lib/i18n';
import { cashCategoryLabel, downloadCsv } from '@/pages/Finance/shared';
import { LedgerLines } from '@/pages/Reports/LedgerLines';
import { formatAmount } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import { Fragment, useState } from 'react';

type Row = { category: string; amount: number };

type Statement = {
    from: string;
    to: string;
    revenue: number;
    sales_discounts: number;
    cost_of_goods: number;
    gross_profit: number;
    other_income: Row[];
    other_income_total: number;
    expenses: Row[];
    expenses_total: number;
    net_profit: number;
    compare: { revenue: number; cost_of_goods: number; expenses_total: number; wages: number; net_profit: number };
};

type Open = { account: string; category?: string };

export default function LedgerIncomeStatement() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);

    const report = useReport<Statement>('/api/reports/ledger/income-statement', text('تعذّر تحميل قائمة الدخل.', 'The income statement could not be loaded.'));
    const data = report.data;
    const [open, setOpen] = useState<string | null>(null);

    const toggle = (key: string) => setOpen(open === key ? null : key);

    type Line = { key: string; label: string; amount: number; kind: 'line' | 'sub' | 'total'; drill?: Open };

    const lines: Line[] = data
        ? [
            { key: 'revenue', label: text('المبيعات', 'Sales'), amount: data.revenue, kind: 'line', drill: { account: '4000' } },
            { key: 'discounts', label: text('خصومات المبيعات', 'Sales discounts'), amount: -data.sales_discounts, kind: 'line', drill: { account: '4200' } },
            { key: 'cogs', label: text('كلفة البضاعة المباعة', 'Cost of goods sold'), amount: -data.cost_of_goods, kind: 'line', drill: { account: '5000' } },
            { key: 'gross', label: text('الربح الإجمالي', 'Gross profit'), amount: data.gross_profit, kind: 'total' },
            ...data.other_income.map((row) => ({ key: 'inc-' + row.category, label: text('دخل آخر: ', 'Other income: ') + cashCategoryLabel(row.category, ar), amount: row.amount, kind: 'sub' as const, drill: { account: '4100', category: row.category } })),
            ...data.expenses.map((row) => ({ key: 'exp-' + row.category, label: cashCategoryLabel(row.category, ar), amount: -row.amount, kind: 'sub' as const, drill: { account: '5100', category: row.category } })),
            { key: 'net', label: text('صافي الربح', 'Net profit'), amount: data.net_profit, kind: 'total' },
        ]
        : [];

    function exportCsv(): void {
        if (data) {
            downloadCsv('ledger-income-statement-' + data.from + '-' + data.to + '.csv', [[text('البند', 'Item'), text('المبلغ', 'Amount')], ...lines.map((line) => [line.label, line.amount])]);
        }
    }

    const compare = data
        ? [
            [text('المبيعات', 'Sales'), data.revenue, data.compare.revenue],
            [text('كلفة البضاعة', 'Cost of goods'), data.cost_of_goods, data.compare.cost_of_goods],
            [text('المصاريف', 'Expenses'), data.expenses_total, data.compare.expenses_total],
            [text('صافي الربح', 'Net profit'), data.net_profit, data.compare.net_profit],
        ] as Array<[string, number, number]>
        : [];

    return (
        <ReportShell
            ar={ar}
            title={text('قائمة الدخل من دفتر الأستاذ', 'Income statement from the ledger')}
            question={text('الأرباح كما يراها دفتر الأستاذ. اضغط على أي بند لترى الفواتير والدفعات التي كوّنته.', 'Profit as the ledger sees it. Click any line to see the invoices and payments behind it.')}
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
                    <section className="mt-5 overflow-hidden rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-[var(--ac-shadow-soft)]">
                        <table className="w-full text-xs">
                            <tbody>
                                {lines.map((line) => (
                                    <Fragment key={line.key}>
                                        <tr className={'border-t border-[var(--ac-line)] first:border-0 ' + (line.kind === 'total' ? 'bg-[var(--ac-surface-soft)] font-bold' : '')}>
                                            <td className={'px-4 py-2.5 text-start ' + (line.kind === 'sub' ? 'ps-8 text-[var(--ac-text-muted)]' : '')}>{line.label}</td>
                                            <td dir="ltr" className={'px-4 py-2.5 text-end tabular-nums ' + (line.kind === 'total' ? (line.amount >= 0 ? 'text-emerald-700' : 'text-red-700') : '')}>
                                                {line.drill && line.amount !== 0
                                                    ? <button type="button" onClick={() => toggle(line.key)} className="underline-offset-2 hover:underline">{formatAmount(line.amount)}</button>
                                                    : formatAmount(line.amount)}
                                            </td>
                                        </tr>
                                        {open === line.key && line.drill && (
                                            <tr className="border-t border-[var(--ac-line)] bg-[var(--ac-surface-soft)]">
                                                <td colSpan={2} className="px-4 py-3"><LedgerLines account={line.drill.account} category={line.drill.category} from={report.range.from} to={report.range.to} /></td>
                                            </tr>
                                        )}
                                    </Fragment>
                                ))}
                            </tbody>
                        </table>
                    </section>

                    <section className="mt-5 rounded-[18px] border border-amber-200 bg-amber-50 p-4 text-xs leading-6 text-amber-900">
                        <h2 className="mb-2 text-sm font-bold">{text('مقارنة مع قائمة الدخل الحالية لنفس الفترة', 'Against the current income statement for the same dates')}</h2>
                        <table className="w-full max-w-xl">
                            <thead><tr className="text-start"><th className="text-start font-semibold"> </th><th className="text-end font-semibold">{text('الأستاذ', 'Ledger')}</th><th className="text-end font-semibold">{text('الحالية', 'Current')}</th></tr></thead>
                            <tbody>
                                {compare.map(([label, ledgerValue, currentValue]) => (
                                    <tr key={label}><td className="text-start">{label}</td><td dir="ltr" className="text-end tabular-nums">{formatAmount(ledgerValue)}</td><td dir="ltr" className="text-end tabular-nums">{formatAmount(currentValue)}</td></tr>
                                ))}
                            </tbody>
                        </table>
                        <ul className="mt-2 list-disc space-y-1 ps-5">
                            <li>{text('كلفة البضاعة هنا من التكلفة المحفوظة على بند الفاتورة، أما القائمة الحالية فتفضّل تكلفة مواد الوصفة.', 'Cost of goods here uses the cost saved on the invoice line; the current statement prefers recipe material costs.')}</li>
                            <li>{text('الأجور لا تُرحَّل بعد للأستاذ (' + formatAmount(data.compare.wages) + ' في القائمة الحالية)، فصافي الربح هنا أعلى منها بهذا القدر تقريباً.', 'Wages are not posted to the ledger yet (' + formatAmount(data.compare.wages) + ' in the current statement), so net profit here is higher by about that much.')}</li>
                            <li>{text('المبيعات هنا تشمل الشحن على الفاتورة.', 'Sales here include shipping charged on the invoice.')}</li>
                        </ul>
                    </section>
                </>
            )}
        </ReportShell>
    );
}
