import { useState } from 'react';
import { summarizeProfit } from '@/lib/income-summary';
import { formatAmount } from '@/pages/Reports/periods';
import type { Statement } from './IncomeStatement';

export function ProfitSummary({ data, ar }: { data: Statement; ar: boolean }) {
    const monthName = (key: string): string => new Intl.DateTimeFormat(ar ? 'ar' : 'en', { month: 'short', year: '2-digit' }).format(new Date(Number(key.slice(0, 4)), Number(key.slice(5, 7)) - 1, 1));
    const { totals, currency, estimate, months } = data;
    const t = (arabic: string, english: string) => ar ? arabic : english;
    const [manual, setManual] = useState(false);
    const [prices, setPrices] = useState(() => estimate?.items.map(item => String(item.price ?? '')) ?? []);
    function sourceLabel(item: NonNullable<Statement['estimate']>['items'][number]) {
        switch (item.source) {
            case 'recipe': return t('تقدير من المواد الأساسية لوصفة التصنيع الحالية', 'Current recipe · required materials only');
            case 'production': return t('تكلفة المواد من فترة لاحقة للبيع ', 'Later production cost ') + item.material_period;
            case 'previous_invoice': return t('تكلفة الوحدة المحفوظة بفاتورة سابقة ', 'Cost recorded on earlier invoice ') + item.source_invoice;
            case 'product': return t('التكلفة الحالية في بطاقة المنتج', 'Current product cost');
            case 'unlinked': return t('راجع ربط بند الفاتورة بالمنتج. لم يُعثر على المنتج.', 'Check the invoice line. Linked product not found.');
            case 'unit_mismatch': return t('راجع وحدة الفاتورة. وحدة المنتج مختلفة ', 'Check the invoice unit. Product unit differs ') + (item.product_unit || '—');
            case 'incomplete_recipe': return t('راجع كميات المواد الأساسية وأسعارها في وصفة التصنيع.', 'Check required ingredient quantities and costs.');
            case 'missing_materials': return t('تكلفة المواد غير متوفرة في سجل الإنتاج.', 'Production history lacks material costs.');
            default: return t('لا توجد تكلفة متاحة للمنتج أو فاتورة سابقة متوافقة. راجع بطاقة المنتج.', 'No usable product cost or matching prior invoice. Check the product.');
        }
    }
    const { complete, incomplete, missing, estimated, partial, result } = summarizeProfit(data, prices);
    const sales = totals.revenue - totals.sales_discounts;
    const gross = estimated === null ? totals.gross_profit : estimated + totals.expenses_total + totals.wages;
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
                        {estimated !== null && <p>{t('التقدير مؤقت ولا يغيّر الفواتير.', 'Temporary estimate. Invoices are unchanged.')}</p>}
                        {estimated !== null && partial !== null && <p>{coverage} · {amount(partial)}</p>}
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
            {estimate && totals.net_profit === null && <details className="space-y-3 border-t border-[var(--ac-line)] p-4">
                <summary className="cursor-pointer font-bold text-[var(--ac-accent)]">
                    {missing ? t(`مراجعة مصادر التكلفة · تعذّر تقدير ${missing} من ${prices.length}`, `Review cost sources · ${missing} of ${prices.length} unresolved`)
                        : t('مراجعة التكاليف التقديرية', 'Review estimated costs')}
                </summary>
                <p>{t('يعرض النظام مصدر التكلفة أو سبب غيابها لكل بند. يمكنك تجربة تكلفة مؤقتة دون تعديل الفواتير أو التقارير الأخرى.', 'Each line shows its cost source or why it is missing. Manual estimates do not affect invoices or other reports.')}</p>
                <button type="button" aria-expanded={manual} className="me-4 text-sm font-bold text-[var(--ac-accent)] underline print:hidden" onClick={() => setManual(!manual)}>{manual ? t('إخفاء الحقول', 'Hide inputs') : t('تجربة تكلفة يدوية', 'Try manual costs')}</button>
                {manual && <p>{t('أدخل تكلفة المواد للوحدة دون الأجور والمصاريف.', 'Enter materials per unit excluding wages and overhead.')}</p>}
                {manual && <button type="button" className="text-xs font-bold text-[var(--ac-accent)] underline print:hidden" onClick={() => setPrices(estimate.items.map(item => String(item.price ?? '')))}>{t('استعادة القيم المقترحة', 'Restore suggested costs')}</button>}
                {estimate.items.map((item, i) => (
                    <label key={i} className="flex flex-wrap items-center justify-between gap-2 border-t border-[var(--ac-line)] pt-2">
                        <span><bdi>{item.month}</bdi> · <bdi>{item.number}</bdi> · {item.name} · <bdi>{item.quantity} {item.unit}</bdi>
                            <small className="block text-sm">{prices[i] && prices[i] !== String(item.price ?? '') ? t('تقدير يدوي مؤقت', 'Temporary manual estimate') : sourceLabel(item)}</small>
                        </span>
                        {Number(prices[i]) > 0 && Number.isFinite(Number(prices[i])) && <span>{t('تكلفة البند', 'Line cost')} {amount(Number(prices[i]) * item.quantity)}</span>}
                        {manual ? <span>{ar ? 'تكلفة الوحدة' : 'Unit cost'} ({currency}) <input type="number" min="0" step="any" dir="ltr"
                            className="w-32 rounded-lg border border-[var(--ac-line)] bg-transparent p-2"
                            value={prices[i]} onChange={event => {
                                const next = [...prices];
                                next[i] = event.target.value;
                                setPrices(next);
                            }} /></span> : Number(prices[i]) > 0 && <span>{t('تكلفة الوحدة', 'Unit cost')} {amount(Number(prices[i]))}</span>}
                    </label>
                ))}
            </details>}
        </section>
    );
}
