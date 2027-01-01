import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { formatAmount, type PeriodRange } from '@/pages/Reports/periods';
import { Link } from '@inertiajs/react';
import { ArrowUpRight, CheckCircle2, CircleAlert, CircleHelp, RefreshCw } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { Statement } from './IncomeStatement';
import { ProfitSummary } from './ProfitSummary';

type Side = { matches: boolean; difference: number; differences: unknown[] };
type Reconciliation = { currency: string; receivables: Side | null; payables: Side | null; unavailable_reason: string | null };
type Balance = {
    currency: string; balanced: boolean; assets_total: number; liabilities_total: number; equity_total: number;
    stock_check: { difference: number } | null;
};
type Result = { net_profit: number; currency: string };
type Check = { title: string; detail: string; report: string; passed: boolean | null };

function useReportData<T>(report: string, query: string, refresh: number) {
    const [response, setResponse] = useState<{ refresh: number; data: T | null }>();
    useEffect(() => {
        const controller = new AbortController();
        const setData = (data: T | null) => setResponse({ refresh, data });
        const timer = window.setTimeout(() => {
            controller.abort();
            setData(null);
        }, 45000);
        apiRequest<{ data: T }>('/api/reports/' + report + query, { signal: controller.signal })
            .then(response => { if (!controller.signal.aborted) setData(response.data); })
            .catch(() => { if (!controller.signal.aborted) setData(null); })
            .finally(() => window.clearTimeout(timer));
        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [report, query, refresh]);
    return response?.refresh === refresh ? response.data : undefined;
}

export function StocktakeProfit({ range }: { range: PeriodRange }) {
    const ar = useLocale() === 'ar';
    const [refresh, setRefresh] = useState(0);
    const query = '?from=' + range.from + '&to=' + range.to;
    const statement = useReportData<Statement>('income-statement', query, refresh);
    return <section className="mb-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="font-bold">{ar ? 'كم ربحنا من التشغيل؟' : 'Operating result'}</h2>
            <Link className="text-sm font-bold text-[var(--ac-accent)] hover:underline" href={'/app/reports/income-statement' + query}>
                {ar ? 'عرض قائمة الدخل بالتفصيل' : 'Open income statement'}
            </Link>
        </div>
        {statement ? <ProfitSummary data={statement} ar={ar} /> : statement === undefined
            ? <p role="status" className="py-4 text-sm">{ar ? 'جارٍ حساب نتيجة الفترة…' : 'Calculating period result…'}</p>
            : <p role="alert" className="py-4 text-sm">
                {ar ? 'تعذّر تحميل قائمة الدخل.' : 'Could not load income statement.'}
                <button type="button" className="ms-3 underline" onClick={() => setRefresh(value => value + 1)}>{ar ? 'إعادة المحاولة' : 'Retry'}</button>
            </p>}
    </section>;
}

export function AccountingReview({ range, showProfit = false }: { range: PeriodRange; showProfit?: boolean }) {
    const [refresh, setRefresh] = useState(0);
    const query = '?from=' + range.from + '&to=' + range.to;
    return <ReviewResults key={query + ':' + refresh} query={query} date={range.to} showProfit={showProfit} refresh={refresh} retry={() => setRefresh(value => value + 1)} />;
}

function ReviewResults({ query, date, showProfit, refresh, retry }: { query: string; date: string; showProfit: boolean; refresh: number; retry: () => void }) {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string) => ar ? arabic : english;
    const balance = useReportData<Balance>('ledger/balance-sheet', query, refresh);
    const reconciliation = useReportData<Reconciliation>('ledger/reconciliation', query, refresh);
    const pending = text('جارٍ الفحص…', 'Checking…');
    const failed = text('تعذّر الفحص. أعد المحاولة.', 'Check failed. Try again.');
    const difference = (amount: number, currency: string) => text('الفرق ', 'Difference ') + '\u2066' + amount.toLocaleString('en', { maximumFractionDigits: 4 }) + ' ' + currency + '\u2069';
    const partyCheck = (title: string, side?: Side | null): Check => ({
        title, report: 'ledger-reconciliation', passed: side?.matches ?? null,
        detail: !reconciliation ? (reconciliation === undefined ? pending : failed)
            : !side ? (reconciliation.unavailable_reason === 'opening_after_date'
                ? text('رصيد افتتاحي بعد التاريخ المحدد', 'Opening balance after this date')
                : text('تعذّرت المطابقة لتعدد العملات', 'Multiple currencies prevent matching'))
            : side.matches ? text('الأرصدة مطابقة للأستاذ', 'Matches the ledger')
            : difference(side.difference, reconciliation.currency) + ' · ' + text('فروقات', 'Mismatches') + ' ' + side.differences.length,
    });
    const stock = balance?.stock_check;
    const checks: Check[] = [
        {
            title: text('توازن الميزانية', 'Balance sheet'), report: 'balance-sheet', passed: balance?.balanced ?? null,
            detail: !balance ? (balance === undefined ? pending : failed)
                : balance.balanced ? text('الأصول = الالتزامات + حقوق الملكية', 'Assets = liabilities + equity')
                : difference(balance.assets_total - balance.liabilities_total - balance.equity_total, balance.currency),
        },
        partyCheck(text('ذمم العملاء', 'Receivables'), reconciliation?.receivables),
        partyCheck(text('ذمم الموردين', 'Payables'), reconciliation?.payables),
        {
            title: text('المخزون مقابل الأستاذ', 'Stock vs ledger'), report: 'balance-sheet',
            passed: stock ? Math.abs(stock.difference) < 0.01 : null,
            detail: !balance ? (balance === undefined ? pending : failed)
                : stock ? difference(stock.difference, balance.currency) : text('المطابقة متاحة لليوم فقط', 'Available for today only'),
        },
    ];
    const issues = checks.filter(check => check.passed === false).length;
    return (
        <section className="my-4 break-inside-avoid rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 text-[var(--ac-text)]">
            <div className="flex flex-wrap items-center gap-3">
                <h2 className="text-base font-bold">{text('مراجعة الحسابات حتى', 'Account checks through')} <bdi>{date}</bdi></h2>
                {issues > 0 && <span role="status" className="rounded-lg bg-amber-500/15 px-2 py-1 text-xs font-semibold">{text('بحاجة لمراجعة', 'Needs review')} · {issues}</span>}
                <button type="button" onClick={retry} className="ms-auto flex items-center gap-1 text-xs font-semibold text-[var(--ac-accent)] print:hidden"><RefreshCw size={14} />{text('إعادة الفحص', 'Recheck')}</button>
            </div>
            <div className="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-4 print:grid-cols-2">
                {checks.map(check => {
                    const Icon = check.passed === null ? CircleHelp : check.passed ? CheckCircle2 : CircleAlert;
                    return (
                        <Link key={check.title} href={'/app/reports/' + check.report + query} className={'rounded-xl border p-3 hover:border-[var(--ac-accent)] ' + (check.passed === false ? 'border-amber-500/50 bg-amber-500/10' : 'border-[var(--ac-line)]')}>
                            <div className="flex items-center gap-2 text-sm font-semibold">
                                <Icon size={17} className={check.passed === null ? 'text-[var(--ac-text-muted)]' : check.passed ? 'text-[var(--ac-success)]' : 'text-[var(--ac-warning)]'} />
                                {check.title}<ArrowUpRight size={14} className="ms-auto rtl:-scale-x-100 print:hidden" />
                            </div>
                            <p className="mt-2 text-xs leading-5 text-[var(--ac-text-muted)]">{check.detail}</p>
                        </Link>
                    );
                })}
            </div>
            {showProfit && <LedgerProfit query={query} refresh={refresh} />}
            <p className="mt-3 text-xs leading-5 text-[var(--ac-text-muted)]">{text('الفرق هو رصيد الأستاذ ناقص رصيد السجل المقابل. افتح الفحص لمعرفة التفاصيل. توازن الميزانية وحده لا يثبت اكتمال القيود.', 'Differences show ledger less source balance. Open a check for details. A balanced sheet alone cannot confirm all entries were posted.')}</p>
        </section>
    );
}

function LedgerProfit({ query, refresh }: { query: string; refresh: number }) {
    const ar = useLocale() === 'ar';
    const result = useReportData<Result>('ledger/income-statement', query, refresh);
    return (
        <Link href={'/app/reports/ledger-income-statement' + query} className="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl bg-[var(--ac-accent-soft)] p-3 text-sm font-semibold">
            {ar ? 'نتيجة الفترة من القيود المرحّلة فقط' : 'Period result from posted entries only'}
            <span dir="ltr" className="font-bold tabular-nums">{result ? formatAmount(result.net_profit) + ' ' + result.currency : result === undefined ? '…' : (ar ? 'غير متاح' : 'Unavailable')}</span>
        </Link>
    );
}
