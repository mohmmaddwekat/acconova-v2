import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { Note, StatCard, StatGrid, TableCard } from '@/pages/Reports/reportParts';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import { Link } from '@inertiajs/react';
import { useState } from 'react';

type Side = 'sales' | 'purchases';
type Row = { id: number; number: string; party: string | null; status: string; issue_date: string; expected_on: string | null; currency: string; line_count: number; awaiting_lines: number; uninvoiced_lines: number; ordered_value: number; awaiting_value: number; uninvoiced_value: number; overdue: boolean };
type Currency = { currency: string; ordered_value: number; awaiting_value: number; overdue_value: number; uninvoiced_value: number };
type Data = { from: string; to: string; as_of: string; statuses: Record<string, number>; totals: { active_orders: number; awaiting: number; overdue: number; without_expected_date: number; uninvoiced: number; missing_lines: number }; currencies: Currency[]; rows: Row[]; truncated: boolean };

export default function OrderFlow({ side }: { side: Side }) {
    const ar = useLocale() === 'ar';
    const t = (a: string, e: string) => ar ? a : e;
    const sales = side === 'sales';
    const report = useReport<Data>('/api/reports/order-flow/' + side, t('تعذر تحميل التقرير.', 'Could not load the report.'));
    const data = !report.loading && !report.error ? report.data : null;
    const [filter, setFilter] = useState('all');
    const [search, setSearch] = useState('');
    const statuses: Record<string, string> = {
        draft: t('مسودة', 'Draft'), cancelled: t('ملغى', 'Cancelled'), confirmed: t('مؤكد', 'Confirmed'),
        partial: t('منفذ جزئيًا', 'Partially fulfilled'), partial_invoiced: t('مفوتر جزئيًا', 'Partially invoiced'),
        fulfilled: t('منفذ', 'Fulfilled'), invoiced: t('مفوتر', 'Invoiced'),
    };
    const source = sales ? '/app/sales/orders' : '/app/purchases/orders';
    const awaiting = sales ? t('بانتظار التسليم', 'Awaiting delivery') : t('بانتظار الاستلام', 'Awaiting receipt');
    const title = sales ? t('تنفيذ وفوترة أوامر البيع', 'Sales order fulfillment & invoicing') : t('استلام وفوترة أوامر الشراء', 'Purchase order receiving & invoicing');
    const visible = (data?.rows ?? []).filter(row => {
        const matches = (row.number + ' ' + (row.party ?? '')).toLowerCase().includes(search.toLowerCase());
        return matches && (filter === 'all' || (filter === 'overdue' && row.overdue) || (filter === 'awaiting' && row.awaiting_lines > 0) || (filter === 'uninvoiced' && row.uninvoiced_lines > 0) || (filter === 'missing' && row.awaiting_lines > 0 && !row.expected_on));
    });
    const money = (value: number, currency: string) => formatAmount(value) + ' ' + currency;
    const headers = [t('رقم الأمر', 'Order'), sales ? t('العميل', 'Customer') : t('المورد', 'Supplier'), t('الحالة', 'Status'), t('تاريخ الإصدار', 'Issued'), t('موعد متوقع', 'Expected'), t('العملة', 'Currency'), t('قيمة الأمر', 'Ordered value'), awaiting, t('منفذ غير مفوتر', 'Fulfilled not invoiced'), t('بنود غير منفذة', 'Pending lines'), t('بنود غير مفوترة', 'Uninvoiced lines')];
    const exportData = () => {
        if (!data) return;
        downloadCsv('order-flow-' + side + '-' + data.from + '-' + data.to + '.csv', [
            [t('من', 'From'), data.from, t('إلى', 'To'), data.to, t('الحالة كما في', 'As of'), data.as_of],
            [t('العملة', 'Currency'), t('الأوامر', 'Ordered'), awaiting, t('متأخر', 'Overdue'), t('منفذ غير مفوتر', 'Fulfilled not invoiced')],
            ...data.currencies.map(c => [c.currency, c.ordered_value, c.awaiting_value, c.overdue_value, c.uninvoiced_value]),
            [],
            [t('تفاصيل المجموعة المعروضة', 'Displayed order details')], headers,
            ...visible.map(r => [r.number, r.party, statuses[r.status] ?? r.status, r.issue_date, r.expected_on, r.currency, r.ordered_value, r.awaiting_value, r.uninvoiced_value, r.awaiting_lines, r.uninvoiced_lines]),
        ]);
    };

    return <ReportShell ar={ar} title={title}
        question={t('اكتشف التأخير والالتزامات المفتوحة والتنفيذ غير المفوتر حتى لا تضيع المتابعة.', 'Find late orders, open commitments and fulfillment without invoices.')}
        period={report.period} range={report.range} onChange={report.change}
        onExport={exportData} exportDisabled={!data} loading={report.loading} error={report.error} hasData={data !== null}>
        {data && <>
            <StatGrid>
                <StatCard label={t('الأوامر المعتمدة/المنفذة', 'Confirmed or fulfilled orders')} value={String(data.totals.active_orders)} />
                <StatCard label={awaiting} value={String(data.totals.awaiting)} />
                <StatCard label={t('متأخر عن الموعد', 'Past expected date')} value={String(data.totals.overdue)} />
                <StatCard label={t('منفذ دون فوترة كاملة', 'Fulfilled not fully invoiced')} value={String(data.totals.uninvoiced)} />
            </StatGrid>
            <Note>{t('الفترة حسب تاريخ إصدار الأمر؛ الحالة الحالية كما في', 'Period uses order issue date; current position as of')} {data.as_of}. {t('تُستبعد المسودات والملغاة من الالتزامات. القيم حسب أسعار بنود الأمر، لا تعني مصروفًا فعليًا أو إيرادًا أو نقدًا. لا تُجمع كميات أصناف مختلفة أو عملات مختلفة.', 'Drafts and cancelled orders are excluded from commitments. Values use agreed order-line prices, not actual expenses, revenue or cash. Different product units and currencies are not added together.')}</Note>
            <div className="mt-4 flex flex-wrap gap-3">
                {Object.entries(statuses).map(([key, label]) => <div className="rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 py-2 text-xs" key={key}>{label}: <strong>{data.statuses[key] ?? 0}</strong></div>)}
            </div>
            <h2 className="mb-3 mt-6 text-base font-semibold">{t('الأرقام حسب العملة', 'Amounts by currency')}</h2>
            <TableCard><table className="w-full min-w-[650px] text-xs">
                <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]"><tr>{[t('العملة', 'Currency'), t('قيمة الأوامر', 'Ordered'), awaiting, t('قيمة متأخرة', 'Overdue value'), t('منفذ غير مفوتر', 'Fulfilled not invoiced')].map(h => <th key={h} className="p-3 text-start">{h}</th>)}</tr></thead>
                <tbody>{data.currencies.map(c => <tr key={c.currency} className="border-t border-[var(--ac-line)]">
                    <td className="p-3 font-semibold">{c.currency}</td>{[c.ordered_value, c.awaiting_value, c.overdue_value, c.uninvoiced_value].map((value, i) => <td key={i} className="p-3 tabular-nums">{money(value, c.currency)}</td>)}
                </tr>)}</tbody>
            </table>{!data.currencies.length && <p className="p-5 text-center text-sm">{t('لا توجد أوامر معتمدة في الفترة.', 'No confirmed orders in this period.')}</p>}</TableCard>
            {(data.totals.without_expected_date > 0 || data.totals.missing_lines > 0) && <Note>{t('جودة البيانات:', 'Data quality:')} {data.totals.without_expected_date} {t('أمر ينتظر التنفيذ دون تاريخ متوقع، و', 'pending orders without expected dates, and')} {data.totals.missing_lines} {t('أمر دون بنود. راجع السجلات قبل الاعتماد على التقرير.', 'orders without line records. Review records before relying on the report.')}</Note>}
            <div className="mb-3 mt-6 flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-base font-semibold">{t('تفاصيل الأوامر', 'Order details')}</h2>
                <Link href={source} className="text-xs font-semibold text-[var(--ac-accent)]">{t('فتح شاشة الأوامر', 'Open orders')}</Link>
            </div>
            <div className="mb-3 flex flex-wrap gap-2 print:hidden">
                <label className="flex items-center gap-2 text-xs">{t('التصفية', 'Filter')}
                    <select value={filter} onChange={e => setFilter(e.target.value)} className="rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] p-2">
                        {[['all', t('الكل', 'All')], ['overdue', t('متأخر', 'Overdue')], ['awaiting', awaiting], ['uninvoiced', t('منفذ غير مفوتر', 'Fulfilled not invoiced')], ['missing', t('بدون موعد', 'Without expected date')]].map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                    </select>
                </label>
                <input aria-label={t('بحث برقم الأمر أو الطرف', 'Search order or party')} value={search} onChange={e => setSearch(e.target.value)} placeholder={t('رقم الأمر أو الطرف', 'Order or party')} className="rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] p-2 text-xs"/>
            </div>
            <TableCard><table className="w-full min-w-[1200px] text-xs">
                <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]"><tr>{headers.map(h => <th key={h} className="p-3 text-start">{h}</th>)}</tr></thead>
                <tbody>{visible.map(r => <tr key={r.id} className="border-t border-[var(--ac-line)]">
                    <td className="p-3 font-semibold">{r.number}</td><td className="p-3">{r.party ?? '—'}</td>
                    <td className="p-3">{statuses[r.status] ?? r.status}{r.overdue && <span className="ms-1 rounded bg-red-500/10 px-1 text-red-600 dark:text-red-400">{t('متأخر', 'Overdue')}</span>}</td>
                    {[r.issue_date, r.expected_on ?? '—', r.currency, money(r.ordered_value, r.currency), money(r.awaiting_value, r.currency), money(r.uninvoiced_value, r.currency), r.awaiting_lines, r.uninvoiced_lines].map((v, i) => <td key={i} className="p-3">{v}</td>)}
                </tr>)}</tbody>
            </table>{!visible.length && <p className="p-6 text-center text-sm">{t('لا توجد أوامر مطابقة.', 'No matching orders.')}</p>}</TableCard>
            <Note>{t('تصدير CSV يتضمن ملخص جميع الأوامر وتفاصيل المجموعة المصفاة المعروضة.', 'CSV export contains full order totals and the displayed filtered details.')}{data.truncated && ' ' + t('يعرض التقرير أول 500 أمر حسب الأولوية؛ ضيّق الفترة لمراجعة باقي الأوامر.', 'Details are limited to the first 500 prioritized orders; narrow the period to inspect remaining orders.')}</Note>
        </>}
    </ReportShell>;
}
