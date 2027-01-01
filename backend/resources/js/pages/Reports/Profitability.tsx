import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import type { AppPageProps } from '@/types/app';
import { Link, usePage } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useMemo, useState } from 'react';

type Row = {
    id: number;
    name: string;
    quantity: number | null;
    unit: string | null;
    revenue: number;
    discounts: number;
    cost: number | null;
    profit: number | null;
    production_cost: number | null;
    production_profit: number | null;
    margin: number | null;
};

type Profitability = {
    currency: string;
    dimension: 'product' | 'customer' | 'order';
    rows: Row[];
    totals: { quantity: number | null; revenue: number; cost: number | null; discounts: number; profit: number | null };
    lines_without_cost: number;
};

export default function ProfitabilityReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const fallbackCurrency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? '';
    const fmt = (v: number | null) => v === null ? '—' : formatAmount(v);

    const [dimension, setDimension] = useState<'product' | 'customer' | 'order'>('product');
    const [search, setSearch] = useState('');
    const [sort, setSort] = useState<'profit' | 'revenue' | 'margin'>('profit');
    const report = useReport<Profitability>('/api/reports/profitability?dimension=' + dimension, text('تعذّر تحميل التقرير.', 'The report could not be loaded.'));
    const data = report.data && report.data.dimension === dimension ? report.data : null;
    const currency = data?.currency ?? fallbackCurrency;

    const rows = useMemo(() => {
        const needle = search.trim().toLowerCase();

        return [...(data?.rows ?? [])]
            .filter((row) => needle === '' || row.name.toLowerCase().includes(needle))
            .sort((a, b) => (b[sort] ?? -Infinity) - (a[sort] ?? -Infinity));
    }, [data, search, sort]);

    const losing = (data?.rows ?? []).filter((row) => row.profit !== null && row.profit < 0);
    const lossTotal = losing.reduce((sum, row) => sum + (row.profit ?? 0), 0);
    const margin = data && data.totals.profit !== null && data.totals.revenue > 0 ? (data.totals.profit / data.totals.revenue) * 100 : null;
    const widest = Math.max(1, ...rows.map((row) => Math.abs(row.margin ?? 0)));
    const noun = dimension === 'product' ? text('منتج', 'product') : dimension === 'order' ? text('طلبية', 'order') : text('عميل', 'customer');

    function exportCsv(): void {
        if (! data) {
            return;
        }

        downloadCsv('profitability-' + dimension + '-' + report.range.from + '-' + report.range.to + '.csv', [
            [dimension === 'product' ? text('المنتج', 'Product') : dimension === 'order' ? text('الطلبية', 'Order') : text('العميل', 'Customer'), text('الكمية', 'Quantity'), text('الوحدة', 'Unit'), text('المبيعات', 'Sales') + ' (' + currency + ')', text('كلفة المواد', 'Material cost'), text('خصومات بعد البيع', 'Discounts after sale'), text('الربح', 'Profit'), text('الهامش %', 'Margin %'), text('تكلفة الإنتاج', 'Production cost'), text('بعد تكلفة الإنتاج', 'After production cost')],
            ...rows.map((row) => [row.name, row.quantity, row.unit, row.revenue, row.cost, row.discounts, row.profit, row.margin, row.production_cost, row.production_profit]),
        ]);
    }

    return (
        <ReportShell
            ar={ar}
            title={text('ربحية المنتجات والعملاء والطلبيات', 'Product, customer and order profitability')}
            question={text('أي منتج وأي عميل يربّحني أكثر؟ وأين أبيع بخسارة؟', 'Which product and customer earn me the most? Where do I sell at a loss?')}
            period={report.period}
            range={report.range}
            onChange={report.change}
            onExport={exportCsv}
            exportDisabled={! data}
            error={report.error}
            loading={report.loading}
            hasData={data !== null}
        >
            <div className="mt-4 inline-flex overflow-hidden rounded-[12px] border border-[var(--ac-line)] print:hidden">
                {(['product', 'customer', 'order'] as const).map((key) => (
                    <button
                        key={key}
                        type="button"
                        onClick={() => setDimension(key)}
                        className={'px-5 py-2 text-xs font-bold ' + (dimension === key ? 'bg-[var(--ac-accent)] text-white' : 'bg-[var(--ac-surface)]')}
                    >
                        {key === 'product' ? text('حسب المنتج', 'By product') : key === 'order' ? text('حسب الطلبية', 'By order') : text('حسب العميل', 'By customer')}
                    </button>
                ))}
            </div>

            {dimension === 'order' && <p className="mt-3 text-sm">{text('هامش الطلبيات من الفواتير المرتبطة والمرتجعات المرحّلة خلال الفترة بعد تكلفة المواد، قبل المصاريف العامة وخصومات العميل غير المرتبطة بطلبية.', 'Order margin on linked invoices and posted returns in the period, after material cost and before overhead and unallocated customer discounts.')}</p>}
            {data && (
                <>
                    <details className="mt-4 rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 text-sm">
                        <summary className="cursor-pointer font-bold">{text('الربحية بعد تكلفة التصنيع والأعباء الموزعة', 'Margin after manufacturing costs and allocated overhead')}</summary>
                        <p className="my-3 text-xs leading-6">{text('بحسب تكلفة الإنتاج المحفوظة للشهر أو أقرب شهر سابق. لا تُخصم الأجور والمصاريف الموزعة مرة أخرى. الشرطة تعني عدم توفر تكلفة تصنيع متوافقة لكل البنود.', 'Uses saved production costs for the month or latest prior month. Do not subtract allocated costs again. A dash means full production cost was unavailable for one or more lines.')}</p>
                        <div className="overflow-x-auto"><table className="w-full whitespace-nowrap text-start">
                            <thead><tr>{[noun, text('المبيعات بعد الخصم', 'Net sales'), text('تكلفة الإنتاج', 'Production cost'), text('بعد التصنيع', 'After production cost')].map(label => <th key={label} className="p-2 text-start">{label}</th>)}</tr></thead>
                            <tbody>{rows.map(item => <tr className="border-t border-[var(--ac-line)]" key={item.id}>
                                <td className="p-2">{item.name}</td><td className="p-2"><bdi>{fmt(item.revenue - item.discounts)}</bdi></td>
                                <td className="p-2"><bdi>{fmt(item.production_cost)}</bdi></td>
                                <td className="p-2"><bdi>{fmt(item.production_profit)}</bdi></td>
                            </tr>)}</tbody>
                        </table></div>
                    </details>
                    <section className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        {[
                            { label: text('المبيعات', 'Sales'), value: formatAmount(data.totals.revenue), tone: '' },
                            { label: text('كلفة المواد', 'Material cost'), value: fmt(data.totals.cost), tone: '' },
                            { label: text('الربح', 'Profit'), value: fmt(data.totals.profit), tone: data.totals.profit === null ? '' : data.totals.profit >= 0 ? 'text-emerald-700' : 'text-red-700' },
                            { label: text('الهامش', 'Margin'), value: margin === null ? '—' : formatAmount(margin) + '%', tone: margin !== null && margin < 0 ? 'text-red-700' : '' },
                        ].map((card) => (
                            <div key={card.label} className="rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 shadow-[var(--ac-shadow-soft)]">
                                <div className="text-[11px] font-semibold text-[var(--ac-text-muted)]">{card.label}</div>
                                <div className={'mt-1 text-2xl font-bold tabular-nums ' + card.tone} dir="ltr">{card.value}{card.label !== text('الهامش', 'Margin') && <span className="ms-1 text-xs font-semibold text-[var(--ac-text-muted)]">{currency}</span>}</div>
                            </div>
                        ))}
                    </section>

                    {losing.length > 0 && (
                        <p className="mt-4 flex items-start gap-2 rounded-[16px] border border-amber-200 bg-amber-50 p-4 text-sm leading-7 text-amber-900">
                            <TriangleAlert size={18} className="mt-1 shrink-0" />
                            <span>
                                {text(
                                    losing.length + ' من ' + (dimension === 'product' ? 'المنتجات' : dimension === 'order' ? 'الطلبيات' : 'العملاء') + ' بعتَ لهم أو منها بخسارة، مجموعها ' + formatAmount(Math.abs(lossTotal)) + ' ' + currency + '. الأسوأ: ' + losing[losing.length - 1].name + '.',
                                    losing.length + ' ' + (dimension === 'product' ? 'products' : dimension === 'order' ? 'orders' : 'customers') + ' were sold at a loss, ' + formatAmount(Math.abs(lossTotal)) + ' ' + currency + ' in all. Worst: ' + losing[losing.length - 1].name + '.',
                                )}
                            </span>
                        </p>
                    )}

                    <section className="mt-4 flex flex-wrap items-center gap-2 print:hidden">
                        <input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder={text('ابحث باسم ال' + noun, 'Search by ' + noun + ' name')}
                            className="h-10 min-w-[220px] flex-1 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-sm"
                        />
                        <span className="text-xs text-[var(--ac-text-muted)]">{text('رتّب حسب', 'Sort by')}</span>
                        {(['profit', 'revenue', 'margin'] as const).map((key) => (
                            <button key={key} type="button" onClick={() => setSort(key)} className={'h-9 rounded-full border px-3 text-xs font-semibold ' + (sort === key ? 'border-[var(--ac-accent)] bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]' : 'border-[var(--ac-line)] bg-[var(--ac-surface)]')}>
                                {key === 'profit' ? text('الربح', 'Profit') : key === 'revenue' ? text('المبيعات', 'Sales') : text('الهامش', 'Margin')}
                            </button>
                        ))}
                    </section>

                    <section className="mt-3 overflow-x-auto rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-[var(--ac-shadow-soft)]">
                        <table className="w-full min-w-[720px] text-xs">
                            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                <tr>
                                    <th className="px-4 py-3 text-start font-semibold">{dimension === 'product' ? text('المنتج', 'Product') : dimension === 'order' ? text('الطلبية', 'Order') : text('العميل', 'Customer')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('الكمية', 'Quantity')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('المبيعات', 'Sales')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('كلفة المواد', 'Material cost')}</th>
                                    {dimension === 'customer' && <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('خصومات بعد البيع', 'Discounts after sale')}</th>}
                                    <th dir="ltr" className="px-3 py-3 text-end font-bold text-[var(--ac-text)]">{text('الربح', 'Profit')}</th>
                                    <th className="px-4 py-3 text-start font-semibold">{text('الهامش', 'Margin')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row) => (
                                    <tr key={row.id} className="border-t border-[var(--ac-line)]">
                                        <td className="px-4 py-2.5 text-start font-semibold">
                                            {dimension === 'customer' && row.id > 0
                                                ? <Link href={'/app/parties/' + String(row.id)} className="text-[var(--ac-accent)] hover:underline">{row.name}</Link>
                                                : (row.name || text('بدون اسم', 'No name'))}
                                        </td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{fmt(row.quantity) + (row.unit ? ' ' + row.unit : '')}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(row.revenue)}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{fmt(row.cost)}</td>
                                        {dimension === 'customer' && <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{row.discounts > 0 ? formatAmount(row.discounts) : '—'}</td>}
                                        <td dir="ltr" className={'px-3 py-2.5 text-end font-bold tabular-nums ' + (row.profit === null ? 'text-[var(--ac-text-muted)]' : row.profit < 0 ? 'text-red-700' : 'text-emerald-700')}>{fmt(row.profit)}</td>
                                        <td className="px-4 py-2.5">
                                            <div className="flex items-center gap-2">
                                                <div className="h-2 w-24 overflow-hidden rounded-full bg-[var(--ac-surface-soft)]">
                                                    <div className={'h-full rounded-full ' + ((row.margin ?? 0) < 0 ? 'bg-red-500' : 'bg-emerald-500')} style={{ width: Math.min(100, Math.abs(row.margin ?? 0) / widest * 100) + '%' }} />
                                                </div>
                                                <span dir="ltr" className={'tabular-nums ' + ((row.margin ?? 0) < 0 ? 'text-red-700' : '')}>{row.margin === null ? '—' : formatAmount(row.margin) + '%'}</span>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                                {rows.length === 0 && (
                                    <tr><td colSpan={7} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا مبيعات مطابقة في هذه الفترة.', 'No matching sales in this period.')}</td></tr>
                                )}
                            </tbody>
                            <tfoot className="border-t-2 border-[var(--ac-line)] bg-[var(--ac-surface-soft)] font-bold">
                                <tr>
                                    <td className="px-4 py-2.5 text-start">{text('المجموع', 'Total')}</td>
                                    <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{fmt(data.totals.quantity)}</td>
                                    <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(data.totals.revenue)}</td>
                                    <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{fmt(data.totals.cost)}</td>
                                    {dimension === 'customer' && <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(data.totals.discounts)}</td>}
                                    <td dir="ltr" className={'px-3 py-2.5 text-end tabular-nums ' + (data.totals.profit === null ? 'text-[var(--ac-text-muted)]' : data.totals.profit < 0 ? 'text-red-700' : 'text-emerald-700')}>{fmt(data.totals.profit)}</td>
                                    <td className="px-4 py-2.5" dir="ltr">{margin === null ? '—' : formatAmount(margin) + '%'}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </section>

                    <p className="mt-4 rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 text-xs leading-6 text-[var(--ac-text-muted)]">
                        {text('الربح هنا = المبيعات (بعد الخصم، قبل الضريبة) ناقص كلفة المواد للكمية المباعة. لا تدخل الأجور والمصاريف، فهي في «قائمة الدخل». لا تجمع الكميات عبر المنتجات أو الوحدات المختلفة.', 'Profit here = sales (after discount, before tax) less the cost of the materials sold. Wages and expenses are not in it; they are in the income statement. Quantities are not totaled across products or mixed units.')}
                        {data.lines_without_cost > 0 && <span className="mt-1 block font-semibold text-amber-800">{text(data.lines_without_cost + ' من البنود بلا تكلفة مثبتة؛ لا يعرض ربحها ولا مجموع الربح الناقص.', data.lines_without_cost + ' lines lack evidenced costs; their profit and incomplete total profit are unavailable.')}</span>}
                    </p>
                </>
            )}
        </ReportShell>
    );
}
