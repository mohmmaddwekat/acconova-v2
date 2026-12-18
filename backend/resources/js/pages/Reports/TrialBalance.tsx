import { LedgerCurrency } from '@/pages/Reports/LedgerCurrency';
import { useLocale } from '@/lib/i18n';
import { apiRequest } from '@/lib/http';
import { downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import { Link } from '@inertiajs/react';
import { Fragment, useEffect, useState } from 'react';

type Account = { code: string; name: string; type: string; opening: number; debit: number; credit: number; closing: number };

type TrialBalanceData = {
    from: string;
    to: string;
    currencies: string[];
    currency: string;
    base_currency: string;
    balanced: boolean;
    accounts: Account[];
    totals: { opening: number; debit: number; credit: number; closing: number };
};

type Line = {
    entry_id: number;
    date: string;
    reference: string;
    event: string;
    source_type: string;
    source_url: string | null;
    party_name: string | null;
    debit: number;
    credit: number;
};

export default function TrialBalance() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);

    const [currency, setCurrency] = useState('');
    const report = useReport<TrialBalanceData>('/api/reports/ledger/trial-balance?currency='+encodeURIComponent(currency), text('تعذّر تحميل ميزان المراجعة.', 'The trial balance could not be loaded.'));
    const data = report.data;
    const [open, setOpen] = useState<string | null>(null);
    const [lines, setLines] = useState<Line[] | null>(null);
    const [lineError, setLineError] = useState(false);

    useEffect(() => {
        setOpen(null);
    }, [report.range.from, report.range.to, currency]);

    useEffect(() => {
        if (! open || ! data) {
            setLines(null);

            return;
        }

        let cancelled = false;
        setLines(null);
        setLineError(false);

        apiRequest<{ data: Line[] }>('/api/reports/ledger/entries?account=' + open + '&from=' + report.range.from + '&to=' + report.range.to + '&currency=' + encodeURIComponent(data.currency))
            .then((response) => ! cancelled && setLines(response.data))
            .catch(() => {if (!cancelled) {setLineError(true);setLines([]);}});

        return () => {
            cancelled = true;
        };
    }, [open, report.range.from, report.range.to, data?.currency]);

    const sourceName: Record<string, [string, string]> = {
        document: ['فاتورة', 'Invoice'],
        cash: ['حركة نقدية', 'Cash movement'],
        adjustment: ['قيد فروقات', 'Difference entry'],
        settlement: ['مقاصة', 'Settlement'],
        opening: ['رصيد افتتاحي', 'Opening balance'],
    };

    const side = (value: number): string => (value === 0 ? '0' : formatAmount(Math.abs(value)) + (value > 0 ? (ar ? ' مدين' : ' Dr') : (ar ? ' دائن' : ' Cr')));

    function exportCsv(): void {
        if (! data) {
            return;
        }

        downloadCsv('trial-balance-' + data.currency + '-' + data.from + '-' + data.to + '.csv', [
            [text('العملة','Currency'), text('الحساب', 'Account'), text('الاسم', 'Name'), text('افتتاحي', 'Opening'), text('مدين', 'Debit'), text('دائن', 'Credit'), text('ختامي', 'Closing')],
            ...data.accounts.map((account) => [data.currency, account.code, account.name, account.opening, account.debit, account.credit, account.closing]),
        ]);
    }

    const amountButton = (account: Account, value: number) => (
        <button type="button" disabled={value === 0} onClick={() => setOpen(open === account.code ? null : account.code)} className="tabular-nums underline-offset-2 hover:underline disabled:no-underline disabled:opacity-40">
            {formatAmount(value)}
        </button>
    );

    return (
        <ReportShell
            ar={ar}
            title={text('ميزان المراجعة', 'Trial balance')}
            question={text('الرصيد الافتتاحي والحركة والرصيد الختامي لكل حساب. اضغط على أي مبلغ لترى القيود التي كوّنته.', 'Opening balance, movement and closing balance for every account. Click any amount to see the entries behind it.')}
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
                    <LedgerCurrency currency={data.currency} currencies={data.currencies} base={data.base_currency} onChange={setCurrency}/>
                    <p className={'mt-5 rounded-[16px] p-4 text-sm leading-7 ' + (data.balanced ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-700')}>
                        {data.balanced
                            ? text('الميزان متوازن: مجموع المدين يساوي مجموع الدائن.', 'The trial balance is balanced: total debit equals total credit.')
                            : text('الميزان غير متوازن. هذا لا يجب أن يحدث، راجع القيود.', 'The trial balance does not balance. This should never happen: check the entries.')}
                    </p>

                    {data.accounts.length === 0 ? (
                        <p className="mt-5 rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-6 text-center text-sm text-[var(--ac-text-muted)]">
                            {text('لا قيود بعد. شغّل الأمر app:backfill-ledger لترحيل البيانات القديمة، أو أصدر فاتورة جديدة.', 'No entries yet. Run app:backfill-ledger to post the existing data, or issue a new invoice.')}
                        </p>
                    ) : (
                        <section className="mt-5 overflow-x-auto rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-[var(--ac-shadow-soft)]">
                            <table className="w-full min-w-[720px] text-xs">
                                <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                    <tr>
                                        <th className="px-4 py-3 text-start font-semibold">{text('الحساب', 'Account')}</th>
                                        <th className="px-3 py-3 text-end font-semibold">{text('رصيد أول الفترة', 'Opening')}</th>
                                        <th className="px-3 py-3 text-end font-semibold">{text('مدين', 'Debit')}</th>
                                        <th className="px-3 py-3 text-end font-semibold">{text('دائن', 'Credit')}</th>
                                        <th className="px-4 py-3 text-end font-semibold">{text('رصيد آخر الفترة', 'Closing')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.accounts.map((account) => (
                                        <Fragment key={account.code}>
                                            <tr className="border-t border-[var(--ac-line)]">
                                                <td className="px-4 py-2.5 text-start"><bdi className="text-[var(--ac-text-muted)]">{account.code}</bdi> {account.name}</td>
                                                <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{side(account.opening)}</td>
                                                <td dir="ltr" className="px-3 py-2.5 text-end">{amountButton(account, account.debit)}</td>
                                                <td dir="ltr" className="px-3 py-2.5 text-end">{amountButton(account, account.credit)}</td>
                                                <td dir="ltr" className="px-4 py-2.5 text-end font-semibold tabular-nums">{side(account.closing)}</td>
                                            </tr>
                                            {open === account.code && (
                                                <tr className="border-t border-[var(--ac-line)] bg-[var(--ac-surface-soft)]">
                                                    <td colSpan={5} className="px-4 py-3">
                                                        {lineError ? <span role="alert">{text('تعذر تحميل القيود.','Entries could not be loaded.')}</span> : lines === null ? (
                                                            <span className="text-[var(--ac-text-muted)]">{text('جارٍ التحميل…', 'Loading…')}</span>
                                                        ) : lines.length === 0 ? (
                                                            <span className="text-[var(--ac-text-muted)]">{text('لا قيود في هذه الفترة.', 'No entries in this period.')}</span>
                                                        ) : (
                                                            <><p className="text-[11px] text-[var(--ac-text-muted)]">{text('الحركة فقط، حتى 500 قيد أولاً.','Period movement only, first 500 lines at most.')}</p><table className="w-full text-[11px]">
                                                                <tbody>
                                                                    {lines.map((line, index) => (
                                                                        <tr key={line.entry_id + '-' + index} className="border-t border-[var(--ac-line)] first:border-0">
                                                                            <td dir="ltr" className="whitespace-nowrap py-1.5 pe-3 text-start text-[var(--ac-text-muted)]">{line.date}</td>
                                                                            <td className="py-1.5 pe-3 text-start">
                                                                                {line.source_url ? <Link href={line.source_url} className="font-semibold text-[var(--ac-accent)]">{line.reference}</Link> : line.reference}
                                                                                <span className="ms-2 text-[var(--ac-text-muted)]">{sourceName[line.source_type]?.[ar ? 0 : 1] ?? line.source_type}{line.event.startsWith('reversed') && ' · ' + text('عكس', 'reversal')}</span>
                                                                            </td>
                                                                            <td className="py-1.5 pe-3 text-start text-[var(--ac-text-muted)]">{line.party_name}</td>
                                                                            <td dir="ltr" className="py-1.5 text-end tabular-nums">{line.debit > 0 ? formatAmount(line.debit) + (ar ? ' مدين' : ' Dr') : formatAmount(line.credit) + (ar ? ' دائن' : ' Cr')}</td>
                                                                        </tr>
                                                                    ))}
                                                                </tbody>
                                                            </table></>
                                                        )}
                                                    </td>
                                                </tr>
                                            )}
                                        </Fragment>
                                    ))}
                                    <tr className="border-t border-[var(--ac-line)] bg-[var(--ac-surface-soft)] font-bold">
                                        <td className="px-4 py-2.5 text-start">{text('المجموع', 'Total')}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(data.totals.opening)}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(data.totals.debit)}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(data.totals.credit)}</td>
                                        <td dir="ltr" className="px-4 py-2.5 text-end tabular-nums">{formatAmount(data.totals.closing)}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </section>
                    )}
                </>
            )}
        </ReportShell>
    );
}
