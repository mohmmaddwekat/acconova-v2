import { LedgerCurrency } from '@/pages/Reports/LedgerCurrency';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { LedgerLines } from '@/pages/Reports/LedgerLines';
import { formatAmount } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import { Fragment, useEffect, useState } from 'react';

type Row = { code: string; name: string; amount: number };

type Sheet = {
    as_of: string;
    currency: string;
    base_currency: string;
    currencies: string[];
    balanced: boolean;
    assets: Row[];
    assets_total: number;
    liabilities: Row[];
    liabilities_total: number;
    equity: Row[];
    equity_total: number;
    stock_check: { ledger: number; counted: number; difference: number } | null;
};

type Opening = { date: string | null; balances: Record<string, number>; can_manage: boolean };

const openingAccounts: Array<[string, string, string]> = [
    ['1000', 'النقد والبنوك', 'Cash and banks'],
    ['1200', 'المخزون', 'Stock'],
    ['1300', 'ضريبة المدخلات', 'Input tax'],
    ['1500', 'الأصول الثابتة', 'Fixed assets'],
    ['2100', 'ضريبة المخرجات', 'Output tax'],
    ['2200', 'القروض', 'Loans'],
];

export default function BalanceSheet() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);

    const [currency, setCurrency] = useState('');
    const report = useReport<Sheet>('/api/reports/ledger/balance-sheet?currency='+encodeURIComponent(currency), text('تعذّر تحميل الميزانية.', 'The balance sheet could not be loaded.'), 'this_year');
    const data = report.data;
    const [open, setOpen] = useState<string | null>(null);
    const [opening, setOpening] = useState<Opening | null>(null);
    const [date, setDate] = useState('');
    const [values, setValues] = useState<Record<string, string>>({});
    const [message, setMessage] = useState('');
    const [saving, setSaving] = useState(false);

    const applyOpening = (loaded: Opening) => {
        setOpening(loaded);
        setDate(loaded.date ?? report.range.from);
        setValues(Object.fromEntries(Object.entries(loaded.balances).map(([code, amount]) => [code, amount ? String(amount) : ''])));
    };

    useEffect(() => {
        apiRequest<{ data: Opening }>('/api/reports/ledger/account-opening').then((response) => applyOpening(response.data)).catch(() => undefined);
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    async function saveOpening(): Promise<void> {
        setSaving(true);
        setMessage('');

        try {
            const response = await apiRequest<{ data: Opening }>('/api/reports/ledger/account-opening', {
                method: 'PUT',
                body: JSON.stringify({ date, balances: Object.fromEntries(Object.entries(values).map(([code, value]) => [code, value === '' ? 0 : Number(value)])) }),
            });

            applyOpening(response.data);
            setMessage(text('تم حفظ الأرصدة الافتتاحية. أعد تحميل الصفحة لرؤية أثرها في الميزانية.', 'Opening balances saved. Reload the page to see them in the balance sheet.'));
        } catch (failure) {
            setMessage(failure instanceof Error ? failure.message : text('تعذّر الحفظ.', 'Could not save.'));
        } finally {
            setSaving(false);
        }
    }

    function exportCsv(): void {
        if (data) {
            downloadCsv('balance-sheet-' + data.currency + '-' + data.as_of + '.csv', [
                [text('العملة','Currency'), text('البند', 'Item'), text('المبلغ', 'Amount')],
                ...data.assets.map((row) => [data.currency, row.name, row.amount]),
                [data.currency, text('مجموع الأصول', 'Total assets'), data.assets_total],
                ...data.liabilities.map((row) => [data.currency, row.name, row.amount]),
                [data.currency, text('مجموع الالتزامات', 'Total liabilities'), data.liabilities_total],
                ...data.equity.map((row) => [data.currency, row.name, row.amount]),
                [data.currency, text('مجموع حقوق الملكية', 'Total equity'), data.equity_total],
            ]);
        }
    }

    const section = (title: string, rows: Row[], total: number, totalLabel: string) => (
        <section className="mt-5 overflow-hidden rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-[var(--ac-shadow-soft)]">
            <h2 className="bg-[var(--ac-surface-soft)] px-4 py-3 text-sm font-bold">{title}</h2>
            <table className="w-full text-xs">
                <tbody>
                    {rows.map((row) => (
                        <Fragment key={row.code}>
                            <tr className="border-t border-[var(--ac-line)]">
                                <td className="px-4 py-2.5 text-start">{row.name}</td>
                                <td dir="ltr" className="px-4 py-2.5 text-end tabular-nums">
                                    {row.code === 'earnings' ? formatAmount(row.amount) : <button type="button" onClick={() => setOpen(open === row.code ? null : row.code)} className="underline-offset-2 hover:underline">{formatAmount(row.amount)}</button>}
                                </td>
                            </tr>
                            {open === row.code && (
                                <tr className="border-t border-[var(--ac-line)] bg-[var(--ac-surface-soft)]">
                                    <td colSpan={2} className="px-4 py-3"><LedgerLines account={row.code} from="2000-01-01" to={report.range.to} currency={data?.currency} /></td>
                                </tr>
                            )}
                        </Fragment>
                    ))}
                    <tr className="border-t border-[var(--ac-line)] bg-[var(--ac-surface-soft)] font-bold">
                        <td className="px-4 py-2.5 text-start">{totalLabel}</td>
                        <td dir="ltr" className="px-4 py-2.5 text-end tabular-nums">{formatAmount(total)}</td>
                    </tr>
                </tbody>
            </table>
        </section>
    );

    return (
        <ReportShell
            ar={ar}
            title={text('الميزانية', 'Balance sheet')}
            question={text('ماذا تملك وماذا عليك في تاريخ محدد؟ اضغط على أي مبلغ لترى القيود التي كوّنته.', 'What do you own and owe on a date? Click any amount to see the entries behind it.')}
            period={report.period}
            range={report.range}
            onChange={report.change}
            periods={['this_year', 'last_year', 'last_month', 'this_month']}
            onExport={exportCsv}
            exportDisabled={! data}
            error={report.error}
            loading={report.loading}
            hasData={data !== null}
        >
            {data && (
                <>
                    <LedgerCurrency currency={data.currency} currencies={data.currencies} base={data.base_currency} onChange={value=>{setCurrency(value);setOpen(null);}}/>
                    <p className={'mt-5 rounded-[16px] p-4 text-sm leading-7 ' + (data.balanced ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-700')}>
                        {text('الميزانية بتاريخ ', 'Balance sheet on ')}<bdi dir="ltr">{data.as_of}</bdi>{' · '}
                        {data.balanced ? text('الأصول = الالتزامات + حقوق الملكية.', 'Assets = liabilities + equity.') : text('الميزانية غير متوازنة، راجع القيود.', 'The balance sheet does not balance. Check the entries.')}
                    </p>

                    {section(text('الأصول', 'Assets'), data.assets, data.assets_total, text('مجموع الأصول', 'Total assets'))}
                    {section(text('الالتزامات', 'Liabilities'), data.liabilities, data.liabilities_total, text('مجموع الالتزامات', 'Total liabilities'))}
                    {section(text('حقوق الملكية', 'Equity'), data.equity, data.equity_total, text('مجموع حقوق الملكية', 'Total equity'))}

                    {data.stock_check ? <p className={'mt-5 rounded-[16px] p-4 text-xs leading-6 ' + (Math.abs(data.stock_check.difference) < 0.01 ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900')}>
                        {text('فحص المخزون: ', 'Stock check: ')}
                        {text('في الأستاذ ' + formatAmount(data.stock_check.ledger) + '، وفي جرد المخزون بتكلفة المنتجات ' + formatAmount(data.stock_check.counted) + '، والفرق ' + formatAmount(data.stock_check.difference) + '. ', 'ledger ' + formatAmount(data.stock_check.ledger) + ', stock count at product cost ' + formatAmount(data.stock_check.counted) + ', difference ' + formatAmount(data.stock_check.difference) + '. ')}
                        {Math.abs(data.stock_check.difference) >= 0.01 && text('عادةً سببه رصيد افتتاحي للمخزون لم يُدخل بعد، أو الإنتاج الذي لا يُرحَّل للأستاذ.', 'Usually caused by a missing opening stock balance, or by production, which is not posted to the ledger.')}
                    </p> : <p className="mt-5 text-xs text-[var(--ac-text-muted)]">{text('فحص قيمة المخزون متاح فقط لتاريخ اليوم بعملة المؤسسة؛ لا يوجد تقييم تاريخي أو محول هنا.','Stock check is available only for today in the workspace currency; no historical or converted valuation here.')}</p>}
                    <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{text('تعكس الأرقام القيود المسجلة فقط، وقد تنقص ترحيلات الأجور والإنتاج وتختلف عملة تكلفة المخزون عن عملة الفاتورة.','Figures reflect recorded postings only; wage and production postings may be incomplete, and inventory cost currency may differ from invoice currency.')}</p>
                </>
            )}

            {opening && (!data || data.currency===data.base_currency) && (
                <section className="mt-6 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5 shadow-[var(--ac-shadow-soft)] print:hidden">
                    <h2 className="text-base font-bold">{text('الأرصدة الافتتاحية للحسابات', 'Opening balances of the accounts')}</h2>
                    <p className="mt-1 text-xs leading-6 text-[var(--ac-text-muted)]">{text('أدخل بعملة المؤسسة ما كان عندك يوم بدأت الدفاتر: النقد والمخزون والأصول والقروض. أرصدة العملاء والموردين تُؤخذ من أرصدتهم الافتتاحية، والفرق يُسجَّل تلقائياً في حقوق الملكية.', 'Enter the opening values in the workspace currency: cash, stock, assets and loans. Customer and supplier openings come from their own opening balances, and the difference goes to equity automatically.')}</p>

                    <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <label className="text-xs text-[var(--ac-text-muted)]">
                            {text('بتاريخ', 'As of')}
                            <input type="date" dir="ltr" value={date} onChange={(event) => setDate(event.target.value)} disabled={! opening.can_manage} className="mt-1 h-10 w-full rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-2 text-sm text-[var(--ac-text)]" />
                        </label>
                        {openingAccounts.map(([code, arabic, english]) => (
                            <label key={code} className="text-xs text-[var(--ac-text-muted)]">
                                {text(arabic, english)}
                                <input type="number" min="0" step="0.01" dir="ltr" value={values[code] ?? ''} onChange={(event) => setValues({ ...values, [code]: event.target.value })} disabled={! opening.can_manage} className="mt-1 h-10 w-full rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-2 text-sm text-[var(--ac-text)]" />
                            </label>
                        ))}
                    </div>

                    {opening.can_manage
                        ? <button type="button" disabled={saving || ! date} onClick={saveOpening} className="mt-4 h-10 rounded-[12px] bg-[var(--ac-accent)] px-5 text-sm font-semibold text-white disabled:opacity-40">{text('حفظ الأرصدة الافتتاحية', 'Save opening balances')}</button>
                        : <p className="mt-4 text-xs text-[var(--ac-text-muted)]">{text('إدخال الأرصدة الافتتاحية للمالك والمدير فقط.', 'Only an owner or admin can enter opening balances.')}</p>}
                    {message && <p className="mt-3 text-xs text-[var(--ac-text-muted)]">{message}</p>}
                </section>
            )}
        </ReportShell>
    );
}
