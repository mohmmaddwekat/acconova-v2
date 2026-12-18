import { LedgerCurrency } from '@/pages/Reports/LedgerCurrency';
import { useLocale } from '@/lib/i18n';
import { cashCategoryLabel, downloadCsv } from '@/pages/Finance/shared';
import { LedgerLines } from '@/pages/Reports/LedgerLines';
import { formatAmount } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import { Fragment, useState } from 'react';

type Row = { category: string; amount: number };

type Statement = {
    currency: string;
    base_currency: string;
    currencies: string[];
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
    compare: null;
};

type Open = { account: string; category?: string };

export default function LedgerIncomeStatement() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);

    const [currency, setCurrency] = useState('');
    const report = useReport<Statement>('/api/reports/ledger/income-statement?currency='+encodeURIComponent(currency), text('تعذّر تحميل قائمة الدخل.', 'The income statement could not be loaded.'));
    const data = report.data;
    const [open, setOpen] = useState<string | null>(null);

    const toggle = (key: string) => setOpen(open === key ? null : key);

    type Line = { key: string; label: string; amount: number; kind: 'line' | 'sub' | 'total'; drill?: Open };

    const lines: Line[] = data
        ? [
            { key: 'revenue', label: text('المبيعات', 'Sales'), amount: data.revenue, kind: 'line', drill: { account: '4000' } },
            { key: 'discounts', label: text('خصومات المبيعات', 'Sales discounts'), amount: -data.sales_discounts, kind: 'line', drill: { account: '4200' } },
            { key: 'cogs', label: text('كلفة البضاعة المباعة', 'Cost of goods sold'), amount: -data.cost_of_goods, kind: 'line', drill: { account: '5000' } },
            { key: 'gross', label: text('الهامش المسجل في الأستاذ', 'Recorded ledger gross margin'), amount: data.gross_profit, kind: 'total' },
            ...data.other_income.map((row) => ({ key: 'inc-' + row.category, label: text('دخل آخر: ', 'Other income: ') + cashCategoryLabel(row.category, ar), amount: row.amount, kind: 'sub' as const, drill: { account: '4100', category: row.category } })),
            ...data.expenses.map((row) => ({ key: 'exp-' + row.category, label: cashCategoryLabel(row.category, ar), amount: -row.amount, kind: 'sub' as const, drill: { account: '5100', category: row.category } })),
            { key: 'net', label: text('النتيجة المسجلة في الأستاذ', 'Recorded ledger net result'), amount: data.net_profit, kind: 'total' },
        ]
        : [];

    function exportCsv(): void {
        if (data) {
            downloadCsv('ledger-income-statement-' + data.currency + '-' + data.from + '-' + data.to + '.csv', [[text('العملة','Currency'), text('البند', 'Item'), text('المبلغ', 'Amount')], ...lines.map((line) => [data.currency,line.label, line.amount])]);
        }
    }


    return (
        <ReportShell
            ar={ar}
            title={text('قائمة الدخل من دفتر الأستاذ', 'Income statement from the ledger')}
            question={text('الدخل والتكلفة والمصروفات المسجلة حسب عملة القيد. اضغط على البند لعرض القيود.', 'Recorded income, costs and expenses by posting currency. Click a line to view the entries.')}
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
                    <LedgerCurrency currency={data.currency} currencies={data.currencies} base={data.base_currency} onChange={value=>{setCurrency(value);setOpen(null);}}/>
                    <p className="mt-3 rounded-lg border border-[var(--ac-line)] p-3 text-sm">{text('هذه نتيجة القيود المسجلة وليست ربحاً نهائياً: تكلفة البضاعة قد تكون محفوظة بعملة المؤسسة بينما القيد بعملة الفاتورة، وترحيل الأجور والإنتاج قد يكون ناقصاً. أُوقفت المقارنة مع القائمة القديمة حتى تدقيق العملات ومصادر التكلفة.','These are recorded ledger results, not validated full profit: item cost snapshots may use the workspace currency while the entry uses the invoice currency; payroll and production may not be fully posted. The legacy comparison is disabled pending currency and cost-source validation.')}</p>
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
                                                <td colSpan={2} className="px-4 py-3"><LedgerLines account={line.drill.account} category={line.drill.category} from={report.range.from} to={report.range.to} currency={data.currency} /></td>
                                            </tr>
                                        )}
                                    </Fragment>
                                ))}
                            </tbody>
                        </table>
                    </section>


                </>
            )}
        </ReportShell>
    );
}
