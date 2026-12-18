import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { changePercent, formatAmount } from '@/pages/Reports/periods';
import { Note, Sentence, TableCard } from '@/pages/Reports/reportParts';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import type { AppPageProps } from '@/types/app';
import { usePage } from '@inertiajs/react';
import { ArrowDownRight, ArrowUpRight, Minus } from 'lucide-react';
import { useState } from 'react';

type Mover = { id: number; name: string; value: number; previous: number; change: number };

type Comparison = {
    currency: string;
    from: string;
    to: string;
    previous_from: string;
    previous_to: string;
    metrics: Array<{ key: string; value: number | null; previous: number | null }>;
    products: { up: Mover[]; down: Mover[] };
    customers: { up: Mover[]; down: Mover[] };
};

export default function ComparisonReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const fallbackCurrency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? '';
    const fmt = (v: number | null) => v === null ? '—' : formatAmount(v);
    const [against, setAgainst] = useState<'previous' | 'last_year'>('previous');
    const report = useReport<Comparison>('/api/reports/comparison?against=' + against, text('تعذّر تحميل المقارنة.', 'The comparison could not be loaded.'), 'this_month');
    const data = report.data;
    const currency = data?.currency ?? fallbackCurrency;

    // good: which direction is better; null means neither is "good" (money out, purchases).
    const labels: Record<string, { label: string; good: 'up' | 'down' | null; money: boolean }> = {
        revenue: { label: text('المبيعات', 'Sales'), good: 'up', money: true },
        invoices: { label: text('عدد الفواتير', 'Invoices'), good: 'up', money: false },
        average_invoice: { label: text('متوسط الفاتورة', 'Average invoice'), good: 'up', money: true },
        gross_profit: { label: text('الربح الإجمالي', 'Gross profit'), good: 'up', money: true },
        expenses: { label: text('المصاريف والأجور', 'Expenses and wages'), good: 'down', money: true },
        net_profit: { label: text('صافي الربح', 'Net profit'), good: 'up', money: true },
        purchases: { label: text('المشتريات', 'Purchases'), good: null, money: true },
        money_in: { label: text('المقبوض المسجل (يشمل شيكات معلقة)', 'Recorded receipts (includes pending cheques)'), good: 'up', money: true },
        money_out: { label: text('المدفوع المسجل', 'Recorded payments'), good: null, money: true },
    };

    const revenue = data?.metrics.find((metric) => metric.key === 'revenue');
    const net = data?.metrics.find((metric) => metric.key === 'net_profit');
    const revenueChange = revenue && revenue.value !== null && revenue.previous !== null ? changePercent(revenue.value, revenue.previous) : null;
    const againstText = against === 'last_year' ? text('نفس الفترة من السنة الماضية', 'the same period last year') : text('الفترة السابقة', 'the previous period');

    function exportCsv(): void {
        if (! data) {
            return;
        }

        downloadCsv('comparison-' + data.from + '-' + data.to + '.csv', [
            [text('البند', 'Item') + ' (' + currency + ')', data.from + ' → ' + data.to, data.previous_from + ' → ' + data.previous_to, text('الفرق', 'Difference')],
            ...data.metrics.map((metric) => [labels[metric.key]?.label ?? metric.key, metric.value, metric.previous, metric.value === null || metric.previous === null ? null : metric.value - metric.previous]),
        ]);
    }

    const moverList = (title: string, rows: Mover[], tone: 'up' | 'down') => (
        <TableCard title={title}>
            <table className="w-full text-xs">
                <tbody>
                    {rows.map((row) => (
                        <tr key={row.id} className="border-t border-[var(--ac-line)] first:border-t-0">
                            <td className="px-4 py-2.5 text-start font-semibold">{row.name || text('بدون اسم', 'No name')}</td>
                            <td dir="ltr" className="px-3 py-2.5 text-end text-[var(--ac-text-muted)] tabular-nums">{formatAmount(row.previous)} → {formatAmount(row.value)}</td>
                            <td dir="ltr" className={'px-4 py-2.5 text-end font-bold tabular-nums ' + (tone === 'up' ? 'text-emerald-700' : 'text-red-700')}>{row.change > 0 ? '+' : ''}{formatAmount(row.change)}</td>
                        </tr>
                    ))}
                    {rows.length === 0 && <tr><td className="p-5 text-center text-[var(--ac-text-muted)]">{text('لا تغيّر.', 'No change.')}</td></tr>}
                </tbody>
            </table>
        </TableCard>
    );

    return (
        <ReportShell
            ar={ar}
            title={text('مقارنة الفترات', 'Period comparison')}
            question={text('هل هذه الفترة أحسن من التي قبلها؟ وما الذي تغيّر أكثر؟', 'Is this period better than the one before? What changed the most?')}
            period={report.period}
            range={report.range}
            onChange={report.change}
            periods={['this_month', 'last_month', 'last_3_months', 'this_year', 'last_year']}
            onExport={exportCsv}
            exportDisabled={! data}
            error={report.error}
            loading={report.loading}
            hasData={data !== null}
        >
            <div className="mt-4 inline-flex overflow-hidden rounded-[12px] border border-[var(--ac-line)] print:hidden">
                {(['previous', 'last_year'] as const).map((key) => (
                    <button key={key} type="button" onClick={() => setAgainst(key)} className={'px-5 py-2 text-xs font-bold ' + (against === key ? 'bg-[var(--ac-accent)] text-white' : 'bg-[var(--ac-surface)]')}>
                        {key === 'previous' ? text('مقابل الفترة السابقة', 'Against the previous period') : text('مقابل السنة الماضية', 'Against last year')}
                    </button>
                ))}
            </div>

            {data && (
                <>
                    <Sentence>
                        {revenue && revenue.value !== null && revenue.previous !== null && net && net.value !== null && net.previous !== null
                            ? text(
                                'مبيعاتك ' + (revenueChange === null ? 'هذه الفترة ' + formatAmount(revenue.value) + ' ' + currency + ' ولا مبيعات في ' + againstText : (revenueChange >= 0 ? 'ارتفعت ' : 'انخفضت ') + formatAmount(Math.abs(revenueChange)) + '% عن ' + againstText + ' (من ' + formatAmount(revenue.previous) + ' إلى ' + formatAmount(revenue.value) + ' ' + currency + ')') + '، وصافي الربح ' + formatAmount(net.value) + ' بعد أن كان ' + formatAmount(net.previous) + '.',
                                'Your sales ' + (revenueChange === null ? 'are ' + formatAmount(revenue.value) + ' ' + currency + ' and there were none in ' + againstText : (revenueChange >= 0 ? 'rose ' : 'fell ') + formatAmount(Math.abs(revenueChange)) + '% against ' + againstText + ' (from ' + formatAmount(revenue.previous) + ' to ' + formatAmount(revenue.value) + ' ' + currency + ')') + ', and net profit is ' + formatAmount(net.value) + ' after ' + formatAmount(net.previous) + '.',
                            )
                            : text('الربح غير متاح لإحدى الفترتين بسبب نقص تكلفة البيع؛ الأرقام المتاحة أدناه.', 'Profit is unavailable for at least one period because sale costs are missing; available figures appear below.')}
                    </Sentence>

                    <TableCard>
                        <table className="w-full min-w-[620px] text-xs">
                            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                <tr>
                                    <th className="px-4 py-3 text-start font-semibold">{text('البند', 'Item')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-bold text-[var(--ac-text)]"><bdi>{data.from}</bdi> → <bdi>{data.to}</bdi></th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold"><bdi>{data.previous_from}</bdi> → <bdi>{data.previous_to}</bdi></th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('الفرق', 'Difference')}</th>
                                    <th className="px-4 py-3 text-start font-semibold">{text('التغيّر', 'Change')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.metrics.map((metric) => {
                                    const meta = labels[metric.key];
                                    const known = metric.value !== null && metric.previous !== null;
                                    const difference = metric.value === null || metric.previous === null ? null : metric.value - metric.previous;
                                    const change = metric.value === null || metric.previous === null ? null : changePercent(metric.value, metric.previous);
                                    const better = meta.good === null || change === null ? null : (meta.good === 'up' ? change >= 0 : change <= 0);

                                    return (
                                        <tr key={metric.key} className="border-t border-[var(--ac-line)]">
                                            <td className="px-4 py-2.5 text-start font-semibold">{meta.label}</td>
                                            <td dir="ltr" className="px-3 py-2.5 text-end font-bold tabular-nums">{fmt(metric.value)}</td>
                                            <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums text-[var(--ac-text-muted)]">{fmt(metric.previous)}</td>
                                            <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{fmt(difference)}</td>
                                            <td className="px-4 py-2.5">
                                                <span className={'inline-flex items-center gap-1 font-semibold ' + (better === null ? 'text-[var(--ac-text-muted)]' : better ? 'text-emerald-700' : 'text-red-700')}>
                                                    {change === null ? <Minus size={12} /> : change >= 0 ? <ArrowUpRight size={13} /> : <ArrowDownRight size={13} />}
                                                    <span dir="ltr">{!known ? '—' : change === null ? text('جديد', 'New') : formatAmount(Math.abs(change)) + '%'}</span>
                                                </span>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </TableCard>

                    <div className="mt-2 grid gap-4 lg:grid-cols-2">
                        {moverList(text('منتجات ارتفعت مبيعاتها أكثر', 'Products whose sales rose most'), data.products.up, 'up')}
                        {moverList(text('منتجات انخفضت مبيعاتها أكثر', 'Products whose sales fell most'), data.products.down, 'down')}
                        {moverList(text('عملاء زاد شراؤهم أكثر', 'Customers who bought more'), data.customers.up, 'up')}
                        {moverList(text('عملاء قلّ شراؤهم أكثر', 'Customers who bought less'), data.customers.down, 'down')}
                    </div>

                    <Note>
                        {text('الأرقام (ما عدا المشتريات والمقبوض والمدفوع) من قائمة الدخل: المبيعات بعد الخصم وقبل الضريبة، وكلفة المواد، والمصاريف المسجلة، والأجور المستحقة. المقبوض والمدفوع المسجلان لا يمثلان النقد الفعلي. الأخضر تحسّن والأحمر تراجع؛ المشتريات والمدفوع بلا لون لأن الزيادة فيهما ليست خيراً ولا شراً بذاتها.', 'The figures (apart from purchases, money received and paid) come from the income statement: sales after discount and before tax, the cost of materials, recorded expenses and wages earned. Recorded receipts/payments are not actual cash flow. Green is better and red is worse; purchases and money paid have no colour, as more of them is neither good nor bad on its own.')}
                    </Note>
                </>
            )}
        </ReportShell>
    );
}
