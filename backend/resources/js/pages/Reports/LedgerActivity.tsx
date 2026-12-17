import { useLocale } from '@/lib/i18n';
import { apiRequest } from '@/lib/http';
import { downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { Note, TableCard } from '@/pages/Reports/reportParts';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Amounts = { opening: number; closing: number };
type Equity = Amounts & { account: string; movement: number };
type Day = Amounts & { day: string; debit: number; credit: number; entries: number };
type Currency = Amounts & { currency: string; movement?: number; debit?: number; credit?: number; accounts?: Equity[]; days?: Day[] };
type Data = { from: string; to: string; account: string; currencies: Currency[] };
type Line = { entry_id: number; date: string; reference: string; event: string; source_type: string; source_url: string | null; debit: number; credit: number };
type Detail = { lines: Line[]; truncated: boolean };

const accounts: Record<string, [string, string]> = {
    '1000': ['النقد والبنوك', 'Cash and banks'], '1100': ['ذمم العملاء', 'Receivables'], '1200': ['المخزون', 'Inventory'],
    '1250': ['الجمعيات المالية', 'Savings groups'], '1300': ['ضريبة المدخلات', 'Input tax'], '1500': ['الأصول الثابتة', 'Fixed assets'],
    '2000': ['ذمم الموردين', 'Payables'], '2100': ['ضريبة المخرجات', 'Output tax'], '2200': ['القروض', 'Borrowings'],
    '2300': ['الحساب الجاري للشركاء', 'Partner current accounts'], '2900': ['حساب التسويات', 'Clearing account'],
    '3000': ['حقوق الملكية والأرصدة الافتتاحية', 'Equity and opening balances'], '3010': ['رأس مال الشركاء', 'Partner capital'],
    '3100': ['الأرباح الموزعة المعتمدة', 'Approved distributions'], '4000': ['إيرادات المبيعات', 'Sales revenue'],
    '4100': ['إيرادات أخرى', 'Other income'], '4200': ['خصومات المبيعات', 'Sales discounts'], '5000': ['تكلفة المبيعات', 'Cost of sales'],
    '5100': ['المصروفات', 'Expenses'], earnings: ['الأرباح المتراكمة في الأستاذ', 'Accumulated ledger earnings'],
};

export default function LedgerActivity({ kind }: { kind: 'equity' | 'daily' }) {
    const ar = useLocale() === 'ar';
    const t = (a: string, e: string) => ar ? a : e;
    const equity = kind === 'equity';
    const [account, setAccount] = useState(() => {
        const value = new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search).get('account') ?? '1000';
        return value !== 'earnings' && Object.prototype.hasOwnProperty.call(accounts, value) ? value : '1000';
    });
    const report = useReport<Data>('/api/reports/ledger-activity/' + kind + '?account=' + account, t('تعذر تحميل التقرير.', 'Could not load the report.'));
    const data = !report.loading && !report.error ? report.data : null;
    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        const from = params.get('from'); const to = params.get('to');
        if (from && to && /^\d{4}-\d{2}-\d{2}$/.test(from) && /^\d{4}-\d{2}-\d{2}$/.test(to) && from <= to) report.change('custom', { from, to });
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);
    const dailyHref = (key: string) => '/app/reports/ledger-activity/daily?' + new URLSearchParams({ account: key, from: report.range.from, to: report.range.to });
    const [selected, setSelected] = useState<{ day: string; currency: string } | null>(null);
    const [detail, setDetail] = useState<Detail | null>(null);
    const [failed, setFailed] = useState(false);
    useEffect(() => { setSelected(null); setDetail(null); }, [account, report.range.from, report.range.to]);
    useEffect(() => {
        if (!selected) return;
        const controller = new AbortController();
        setDetail(null); setFailed(false);
        apiRequest<{ data: Detail }>('/api/reports/ledger-activity/entries?' + new URLSearchParams({ account, day: selected.day, currency: selected.currency }), { signal: controller.signal })
            .then(response => { if (!controller.signal.aborted) setDetail(response.data); })
            .catch(() => { if (!controller.signal.aborted) setFailed(true); });
        return () => controller.abort();
    }, [selected, account]);
    const label = (key: string) => accounts[key]?.[ar ? 0 : 1] ?? key;
    const headers = equity ? [t('العملة', 'Currency'), t('البند', 'Component'), t('افتتاحي', 'Opening'), t('صافي التغير', 'Net change'), t('ختامي', 'Closing')]
        : [t('العملة', 'Currency'), t('اليوم', 'Date'), t('افتتاحي', 'Opening'), t('مدين', 'Debit'), t('دائن', 'Credit'), t('ختامي', 'Closing'), t('القيود', 'Entries')];
    function exportData() {
        if (!data) return;
        const rows = data.currencies.flatMap(c => equity
            ? [...(c.accounts ?? []).map(a => [c.currency, label(a.account), a.opening, a.movement, a.closing]), [c.currency, t('الإجمالي', 'Total'), c.opening, c.movement!, c.closing]]
            : [...(c.days ?? []).map(d => [c.currency, d.day, d.opening, d.debit, d.credit, d.closing, d.entries]), [c.currency, t('الإجمالي', 'Total'), c.opening, c.debit!, c.credit!, c.closing, '']]);
        downloadCsv('ledger-' + kind + '-' + data.from + '-' + data.to + '.csv', [[t('الفترة', 'Period'), data.from, data.to], ...(!equity ? [[t('الحساب', 'Account'), data.account, label(data.account)]] : []), headers, ...rows]);
    }
    const totalLabel = t('الإجمالي', 'Total');
    return <ReportShell ar={ar} title={equity ? t('التغيرات في حقوق الملكية', 'Changes in equity') : t('حركة الحسابات اليومية', 'Daily account activity')}
        question={equity ? t('كيف تغير رأس المال والأرباح والتوزيعات منذ بداية الفترة؟', 'How did capital, earnings and distributions change during the selected period?') : t('راجع الرصيد الافتتاحي والحركة اليومية والرصيد الختامي لكل عملة.', 'Review opening, daily movements and closing balances for each currency.')}
        period={report.period} range={report.range} onChange={report.change} onExport={exportData} exportDisabled={!data} loading={report.loading} error={report.error} hasData={data !== null}>
        <Note>{equity ? t('المصدر: قيود الأستاذ، لا رصيد البنك. افتتاحي = القيود قبل الفترة؛ التغير = صافي الدائن ناقص المدين داخل الفترة. حساب 3000 يشمل تسويات البداية، وليس رأس مال نقديًا فقط؛ الأرباح بحسب ما رُحّل فعليًا إلى الأستاذ. هذا ليس إثباتًا للامتثال القانوني.', 'Source: posted ledger, not bank balance. Opening precedes the period; change is credit less debit in the period. Account 3000 includes opening adjustments, not only cash capital; earnings reflect only postings present in the ledger. This does not certify legal compliance.') : t('المصدر: قيود الأستاذ، بما فيها قيود العكس التي تصحح المبالغ. الرصيد = المدين ناقص الدائن، والقيمة السالبة رصيد دائن. الأيام التي لا حركة فيها لا تظهر. لا تمثل الأرقام تسوية البنك الفعلية.', 'Source: posted ledger including correcting reversal entries. Balance is debit less credit, so a negative balance is a credit. Days without activity are omitted. Figures are not verified bank settlements.') } {t('تُعرض كل عملة منفصلة دون تحويل.', 'Currencies are displayed separately without conversion.')}</Note>
        {!equity && <label className="mt-4 flex items-center gap-3 text-sm print:hidden">{t('الحساب', 'Account')}<select value={account} onChange={event => setAccount(event.target.value)} className="rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] p-2">{Object.keys(accounts).filter(key => key !== 'earnings').map(key => <option key={key} value={key}>{key} — {label(key)}</option>)}</select></label>}
        {data && <><div className="mt-4"><TableCard><table className="w-full min-w-[720px] text-xs"><thead className="bg-[var(--ac-surface-soft)]"><tr>{headers.map(h => <th key={h} className="p-3 text-start">{h}</th>)}</tr></thead><tbody>
            {data.currencies.map(c => {
                const rows = equity ? (c.accounts ?? []).map(a => ({ key: a.account, name: label(a.account), values: [a.opening, a.movement, a.closing], entries: null })) : (c.days ?? []).map(d => ({ key: d.day, name: d.day, values: [d.opening, d.debit, d.credit, d.closing], entries: d.entries }));
                return [...rows.map(row => <tr key={c.currency + row.key} className="border-t border-[var(--ac-line)]"><td className="p-3">{c.currency}</td><td className="p-3 font-medium">{equity ? (row.key === 'earnings' ? <span>{row.name}<span className="mt-1 flex flex-wrap gap-2">{['4000', '4100', '4200', '5000', '5100'].map(key => <Link key={key} href={dailyHref(key)} className="text-[var(--ac-accent)] underline" title={label(key)}>{key}</Link>)}</span></span> : <Link href={dailyHref(row.key)} className="text-[var(--ac-accent)]">{row.key} — {row.name}</Link>) : <button type="button" className="text-[var(--ac-accent)] underline" onClick={() => setSelected({ day: row.key, currency: c.currency })}>{row.name}</button>}</td>{row.values.map((v,i)=><td key={i} dir="ltr" className="p-3 tabular-nums">{formatAmount(v)}</td>)}{!equity && <td className="p-3">{row.entries}</td>}</tr>),
                    <tr key={c.currency + '-total'} className="border-t border-[var(--ac-line)] bg-[var(--ac-surface-soft)] font-bold"><td className="p-3">{c.currency}</td><td className="p-3">{totalLabel}</td>{(equity ? [c.opening, c.movement!, c.closing] : [c.opening, c.debit!, c.credit!, c.closing]).map((v,i)=><td key={i} dir="ltr" className="p-3 tabular-nums">{formatAmount(v)}</td>)}{!equity && <td />}</tr>];
            })}</tbody></table>{!data.currencies.length && <p className="p-5 text-center text-sm">{t('لا توجد قيود لهذا التقرير حتى نهاية الفترة.', 'No ledger postings for this report through the end of the period.')}</p>}</TableCard></div></>}
        {!equity && selected && <section className="mt-6"><h2 className="mb-3 font-semibold">{t('قيود اليوم', 'Daily entries')} — {selected.day} · {selected.currency}</h2>
            {failed ? <p role="alert">{t('تعذر تحميل القيود.', 'Could not load entries.')}</p> : !detail ? <p>{t('جارٍ التحميل…', 'Loading…')}</p> : <><TableCard><table className="w-full min-w-[560px] text-xs"><thead><tr>{[t('المرجع', 'Reference'), t('نوع المصدر', 'Source type'), t('الحركة', 'Event'), t('مدين', 'Debit'), t('دائن', 'Credit')].map(h=><th key={h} className="p-3 text-start">{h}</th>)}</tr></thead><tbody>{detail.lines.map((line,i)=><tr key={line.entry_id + '-' + i} className="border-t border-[var(--ac-line)]"><td className="p-3">{line.source_url ? <Link href={line.source_url} className="text-[var(--ac-accent)]">{line.reference}</Link> : line.reference}</td><td className="p-3">{line.source_type}</td><td className="p-3">{line.event.startsWith('reversed') ? t('عكس', 'Reversal') : t('ترحيل', 'Posting')}</td><td className="p-3">{formatAmount(line.debit)}</td><td className="p-3">{formatAmount(line.credit)}</td></tr>)}</tbody></table></TableCard>{detail.truncated && <Note>{t('تُعرض أول 500 حركة من هذا اليوم فقط.', 'Only the first 500 lines for this day are displayed.')}</Note>}</>}
        </section>}
    </ReportShell>;
}
