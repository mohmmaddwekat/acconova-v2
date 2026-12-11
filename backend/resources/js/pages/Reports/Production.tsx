import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { Note, Sentence, StatCard, StatGrid, TableCard } from '@/pages/Reports/reportParts';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import type { AppPageProps } from '@/types/app';
import { Link, usePage } from '@inertiajs/react';

type Production = {
    totals: { runs: number; quantity: number; material_cost: number; unit_cost: number; products: number };
    products: Array<{ id: number; name: string; unit: string | null; quantity: number; runs: number; material_cost: number; unit_cost: number }>;
    materials: Array<{ id: number; name: string; unit: string | null; quantity: number; cost: number }>;
    months: Array<{ month: string; runs: number; quantity: number; material_cost: number }>;
};

export default function ProductionReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const currency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? '';
    const report = useReport<Production>('/api/reports/production', text('تعذّر تحميل التقرير.', 'The report could not be loaded.'));
    const data = report.data;
    const monthName = (key: string): string => new Intl.DateTimeFormat(ar ? 'ar' : 'en', { month: 'short', year: '2-digit' }).format(new Date(Number(key.slice(0, 4)), Number(key.slice(5, 7)) - 1, 1));
    const highest = Math.max(1, ...(data?.months ?? []).map((month) => month.quantity));

    function exportCsv(): void {
        if (! data) {
            return;
        }

        downloadCsv('production-' + report.range.from + '-' + report.range.to + '.csv', [
            [text('المنتج', 'Product'), text('الكمية المنتجة', 'Quantity produced'), text('عدد التشغيلات', 'Runs'), text('تكلفة المواد', 'Material cost'), text('تكلفة الوحدة', 'Unit cost')],
            ...data.products.map((product) => [product.name, product.quantity, product.runs, product.material_cost, product.unit_cost]),
        ]);
    }

    return (
        <ReportShell
            ar={ar}
            title={text('تقرير الإنتاج', 'Production report')}
            question={text('كم أنتجت؟ وما المواد التي استُهلكت؟ وكم كلّفتني الوحدة؟', 'How much did I produce, which materials were used, and what did each unit cost?')}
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
                    <StatGrid>
                        <StatCard label={text('الكمية المنتجة', 'Quantity produced')} value={formatAmount(data.totals.quantity)} hint={String(data.totals.products) + ' ' + text('منتج', 'products')} />
                        <StatCard label={text('عدد التشغيلات', 'Production runs')} value={String(data.totals.runs)} />
                        <StatCard label={text('تكلفة المواد المستهلكة', 'Material cost used')} value={formatAmount(data.totals.material_cost)} currency={currency} />
                        <StatCard label={text('متوسط تكلفة الوحدة', 'Average unit cost')} value={formatAmount(data.totals.unit_cost)} currency={currency} hint={text('تكلفة المواد ÷ الكمية', 'Material cost ÷ quantity')} />
                    </StatGrid>

                    <Sentence>
                        {data.totals.runs === 0
                            ? text('لا إنتاج معتمد في هذه الفترة.', 'No posted production in this period.')
                            : text('أنتجت ' + formatAmount(data.totals.quantity) + ' وحدة في ' + String(data.totals.runs) + ' تشغيلة، واستهلكت مواد بـ ' + formatAmount(data.totals.material_cost) + ' ' + currency + (data.products[0] ? '. أكثر منتج إنتاجاً: ' + data.products[0].name + '.' : '.'), 'You produced ' + formatAmount(data.totals.quantity) + ' units in ' + String(data.totals.runs) + ' runs, using materials worth ' + formatAmount(data.totals.material_cost) + ' ' + currency + (data.products[0] ? '. Most produced: ' + data.products[0].name + '.' : '.'))}
                    </Sentence>

                    <TableCard title={text('ما أُنتج (حسب المنتج)', 'What was produced (by product)')}>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[640px] text-xs">
                                <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                    <tr>
                                        <th className="px-4 py-2 text-start font-semibold">{text('المنتج', 'Product')}</th>
                                        <th dir="ltr" className="px-3 py-2 text-end font-semibold">{text('الكمية', 'Quantity')}</th>
                                        <th dir="ltr" className="px-3 py-2 text-end font-semibold">{text('التشغيلات', 'Runs')}</th>
                                        <th dir="ltr" className="px-3 py-2 text-end font-semibold">{text('تكلفة المواد', 'Material cost')}</th>
                                        <th dir="ltr" className="px-4 py-2 text-end font-bold text-[var(--ac-text)]">{text('تكلفة الوحدة', 'Unit cost')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.products.map((product) => (
                                        <tr key={product.id} className="border-t border-[var(--ac-line)]">
                                            <td className="px-4 py-2 text-start font-semibold">{product.name}</td>
                                            <td dir="ltr" className="px-3 py-2 text-end tabular-nums">{formatAmount(product.quantity)}{product.unit ? ' ' + product.unit : ''}</td>
                                            <td dir="ltr" className="px-3 py-2 text-end tabular-nums">{product.runs}</td>
                                            <td dir="ltr" className="px-3 py-2 text-end tabular-nums">{formatAmount(product.material_cost)}</td>
                                            <td dir="ltr" className="px-4 py-2 text-end font-bold tabular-nums">{formatAmount(product.unit_cost)}</td>
                                        </tr>
                                    ))}
                                    {data.products.length === 0 && <tr><td colSpan={5} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا إنتاج في هذه الفترة.', 'No production in this period.')}</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </TableCard>

                    <div className="mt-2 grid gap-4 lg:grid-cols-2">
                        <TableCard title={text('المواد المستهلكة', 'Materials used')}>
                            <div className="max-h-[360px] overflow-auto">
                                <table className="w-full text-xs">
                                    <tbody>
                                        {data.materials.map((material) => (
                                            <tr key={material.id} className="border-t border-[var(--ac-line)] first:border-t-0">
                                                <td className="px-4 py-2 text-start font-semibold">{material.name}</td>
                                                <td dir="ltr" className="px-3 py-2 text-end tabular-nums text-[var(--ac-text-muted)]">{formatAmount(material.quantity)}{material.unit ? ' ' + material.unit : ''}</td>
                                                <td dir="ltr" className="px-4 py-2 text-end font-bold tabular-nums">{formatAmount(material.cost)}</td>
                                            </tr>
                                        ))}
                                        {data.materials.length === 0 && <tr><td className="p-6 text-center text-[var(--ac-text-muted)]">{text('لا شيء.', 'Nothing.')}</td></tr>}
                                    </tbody>
                                </table>
                            </div>
                        </TableCard>

                        <TableCard title={text('الإنتاج شهراً بشهر', 'Production by month')}>
                            <div className="space-y-2 p-4">
                                {data.months.map((month) => (
                                    <div key={month.month} className="flex items-center gap-3 text-xs">
                                        <span className="w-14 shrink-0 text-[var(--ac-text-muted)]">{monthName(month.month)}</span>
                                        <div className="h-4 flex-1 overflow-hidden rounded-md bg-[var(--ac-surface-soft)]"><div className="h-full rounded-md bg-[var(--ac-accent)]" style={{ width: (month.quantity / highest) * 100 + '%' }} /></div>
                                        <span dir="ltr" className="w-20 shrink-0 text-end font-semibold tabular-nums">{formatAmount(month.quantity)}</span>
                                    </div>
                                ))}
                                {data.months.length === 0 && <div className="py-3 text-center text-xs text-[var(--ac-text-muted)]">{text('لا بيانات.', 'No data.')}</div>}
                            </div>
                        </TableCard>
                    </div>

                    <Note>
                        {text('يُحتسب فقط الإنتاج المعتمد، ويُستثنى ما عُكس. تكلفة المواد = الكمية المستهلكة فعلياً × تكلفة المادة الحالية، ولا تشمل الأجور والمصاريف. لتسجيل إنتاج جديد أو تعديله افتح ', 'Only posted production counts; reversed output is left out. Material cost = quantity actually used × the material\'s current cost, and excludes wages and running costs. To record or edit production open ')}
                        <Link href="/app/inventory/production" className="font-semibold text-[var(--ac-accent)] hover:underline">{text('صفحة الإنتاج', 'the Production page')}</Link>.
                    </Note>
                </>
            )}
        </ReportShell>
    );
}
