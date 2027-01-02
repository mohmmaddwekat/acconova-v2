import { formatAmount } from '@/pages/Reports/periods';
import type { Statement } from './IncomeStatement';

export function ProfitSummary({ data, ar }: { data: Statement; ar: boolean }) {
    const monthName = (key: string): string => new Intl.DateTimeFormat(ar ? 'ar' : 'en', { month: 'short', year: '2-digit' }).format(new Date(Number(key.slice(0, 4)), Number(key.slice(5, 7)) - 1, 1));
    const { totals, currency, estimate, months } = data;
    const t = (arabic: string, english: string) => ar ? arabic : english;
    const complete = Object.values(months).filter(month => month.net_profit !== null);
    const incomplete = Object.keys(months).filter(key => months[key].net_profit === null);
    const preview = data.profit_preview;
    const estimated = preview?.kind === 'estimate' ? preview.net : null;
    const partial = preview?.kind === 'partial' ? preview.net : null;
    const result = totals.net_profit ?? preview?.net ?? null;
    const sales = totals.revenue - totals.sales_discounts;
    const gross = estimated === null ? totals.gross_profit : (preview?.gross ?? null);
    const cost = estimated === null || gross === null ? totals.cost_of_goods : sales - gross;
    const amount = (value: number) => <bdi dir="ltr" className="tabular-nums">{formatAmount(value)} {currency}</bdi>;
    const coverage = t(`الأشهر المكتملة فقط (${complete.length} من ${Object.keys(months).length})`, `Complete months only (${complete.length} of ${Object.keys(months).length})`);
    const label = result === null ? t('نتيجة الفترة', 'Period result')
        : result < 0 ? t('صافي الخسارة', 'Net loss') : t('صافي الربح', 'Net profit');

    return (
        <section className="mt-4 overflow-hidden rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] text-sm shadow-[var(--ac-shadow-soft)]">
            <div className="grid lg:grid-cols-[2fr_3fr]">
                <div className="flex flex-col justify-center gap-2 bg-[var(--ac-accent-soft)] p-5" aria-live="polite">
                    <h2 className="font-bold">{label} · {totals.net_profit !== null ? t('الفترة المحددة', 'Selected period')
                        : estimated !== null ? t('تقدير للفترة كاملة', 'Full period estimate') : partial !== null ? coverage : t('التكلفة غير مكتملة', 'Missing costs')}</h2>
                    {result !== null && <strong className={'text-3xl ' + (result < 0 ? 'text-red-700 dark:text-red-300' : 'text-emerald-700 dark:text-emerald-300')}>{amount(Math.abs(result))}</strong>}
                    {(totals.net_profit ?? estimated) !== null && sales > 0 && <p>{t('هامش الربح', 'Profit margin')} <bdi>{formatAmount((totals.net_profit ?? estimated ?? 0) / sales * 100)}%</bdi></p>}
                    {totals.net_profit === null && <>
                        <p>{t('تكلفة البيع ناقصة في', 'Missing costs in')} {incomplete.map(monthName).join(ar ? '، ' : ', ')}.</p>
                        {estimated === null && <p className="font-semibold">{t('لا يمكن تحديد ربح الفترة كاملة قبل استكمال التكلفة.', 'Complete costs to see the full period result.')}</p>}
                        {estimated !== null && <p>{t('تقدير آلي من التكاليف المتاحة. راجع المصادر قبل الاعتماد.', 'Automatic estimate from available costs. Review sources before confirming.')}</p>}
                    </>}
                </div>
                <div className="p-5">
                    <h3 className="mb-2 font-bold">{estimated === null ? t('حساب الفترة كاملة', 'Full period breakdown') : t('تقدير الفترة كاملة', 'Full period estimate')} · <bdi>{data.from} – {data.to}</bdi></h3>
                    {([
                        [t('صافي المبيعات', 'Net sales'), sales],
                        [t('تكلفة البضاعة المباعة', 'Cost of goods sold'), cost === null ? null : -cost],
                        [t('إجمالي الربح', 'Gross profit'), gross],
                        [t('مصاريف التشغيل', 'Operating expenses'), -totals.expenses_total],
                        [t('الأجور المستحقة', 'Earned wages'), -totals.wages],
                    ] as const).map(([title, value]) => <div key={title} className="flex flex-wrap justify-between gap-1 border-t border-[var(--ac-line)] py-2">
                        <span>{title}</span><strong>{value === null ? t('بانتظار التكلفة', 'Pending costs') : amount(value)}</strong>
                    </div>)}
                    <p className="text-xs text-[var(--ac-text-muted)]">{t('المبيعات قبل الضريبة', 'Sales before tax')} {amount(totals.revenue)} · {t('خصومات بعد البيع', 'Post-sale discounts')} {amount(totals.sales_discounts)}
                        {data.notes.returns > 0 && <> · {t('مرتجعات مخصومة مسبقًا', 'Returns already deducted')} {amount(data.notes.returns)}</>}
                    </p>
                </div>
            </div>
            {estimate && totals.net_profit === null && <div className="border-t border-[var(--ac-line)] p-4">
                <a className="font-bold text-[var(--ac-accent)] underline" href={'/app/reports/income-statement?from=' + data.from + '&to=' + data.to + '#cost-review'}>
                    {t('مراجعة واعتماد تكاليف البنود الناقصة', 'Review and confirm missing costs')} · {estimate.items.length}
                </a>
            </div>}
        </section>
    );
}
