import { StocktakeSummary, type Position } from '@/features/inventory/components/StocktakeSummary';
import { requestConfirmation } from '@/lib/confirmation';
import { stocktakeBalances } from '@/lib/stocktake-position';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { formatAmount, periodRange } from '@/pages/Reports/periods';
import { Chip, StatCard, StatGrid, TableCard } from '@/pages/Reports/reportParts';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { AccountingReview, StocktakeProfit } from '@/pages/Reports/AccountingReview';
import { useReport } from '@/pages/Reports/useReport';
import type { AppPageProps } from '@/types/app';
import { usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

type Line = {
    product_id: number;
    warehouse_id: number;
    name: string;
    sku: string | null;
    unit: string | null;
    warehouse: string;
    system_quantity: number;
    counted_quantity: number | null;
    difference: number | null;
    unit_cost: number;
    system_value: number;
    difference_value: number | null;
};

type Totals = { lines: number; counted_lines: number; with_difference: number; system_value: number; counted_value: number; difference_value: number };
type Header = { id: number; status: 'draft' | 'approved'; count_date: string; warehouse: string | null; note: string | null; difference_value: number | null; approved_at: string | null };
type Sheet = { stocktake: Header | null; lines: Line[]; totals: Totals };
type Tab = 'summary' | 'stock' | 'customers' | 'suppliers' | 'staff' | 'obligations' | 'accounts' | 'archive';
type Filter = 'all' | 'uncounted' | 'counted' | 'difference' | 'empty';
type Warehouse = { id: number; name: string };
const today = (): string => periodRange('this_month').to;
const quantity = (value: number | null): string => (value === null ? '—' : formatAmount(value));

export default function StocktakeReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const props = usePage<AppPageProps>().props.workspace.activeOrganization;
    const currency = props?.currency ?? '';

    const [warehouses, setWarehouses] = useState<Warehouse[]>([]);
    const [warehouseId, setWarehouseId] = useState('');
    const [countDate, setCountDate] = useState(today());
    const [note, setNote] = useState('');
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState<Filter>('all');
    const [tab, setTab] = useState<Tab>('summary');
    const [sheet, setSheet] = useState<Sheet | null>(null);
    const [counts, setCounts] = useState<Record<string, string>>({});
    const [archive, setArchive] = useState<Header[]>([]);
    const [revision, setRevision] = useState(0);
    const { data: position, period, range, change, error: positionError } = useReport<Position>(
        '/api/reports/stocktake/position?revision=' + revision,
        text('تعذّر تحميل الأرصدة. أعد المحاولة.', 'Could not load balances. Try again.'),
    );
    const canReview = props?.permissions?.includes('reports.ledger_activity.view') ?? ['owner', 'admin', 'manager', 'accountant'].includes(props?.role ?? '');
    const canSeeProfit = ['reports.view', 'finance.sales.view', 'finance.purchases.view', 'finance.cash.view', 'inventory.view', 'staff.view']
        .every(permission => props?.permissions?.includes(permission) ?? canReview);
    const [viewing, setViewing] = useState<Sheet | null>(null);
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [message, setMessage] = useState('');

    const key = (line: Line): string => String(line.product_id) + ':' + String(line.warehouse_id);

    const load = useCallback(async (): Promise<void> => {
        setLoading(true);
        setError('');
        try {
            const response = await apiRequest<{ data: Sheet }>('/api/reports/stocktake' + (warehouseId ? '?warehouse_id=' + warehouseId : ''));
            setSheet(response.data);
            const next: Record<string, string> = {};
            response.data.lines.forEach((line) => { if (line.counted_quantity !== null) next[key(line)] = String(line.counted_quantity); });
            setCounts(next);
            if (response.data.stocktake) {
                setCountDate(response.data.stocktake.count_date);
                setNote(response.data.stocktake.note ?? '');
            }
            setArchive((await apiRequest<{ data: Header[] }>('/api/reports/stocktakes')).data);
        } catch {
            setError(text('تعذّر تحميل الجرد.', 'The stocktake could not be loaded.'));
        } finally {
            setLoading(false);
        }
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [warehouseId]);

    useEffect(() => { void load(); }, [load]);
    useEffect(() => { setCountDate(range.to); }, [range.to]);
    useEffect(() => {
        apiRequest<{ data: Warehouse[] }>('/api/warehouses?status=active').then((response) => setWarehouses(response.data)).catch(() => {});
    }, []);

    const rows = (sheet?.lines ?? [])
        .map((line) => {
            const raw = counts[key(line)];
            const counted = raw === undefined || raw === '' || Number.isNaN(Number(raw)) ? null : Number(raw);
            const difference = counted === null ? null : counted - line.system_quantity;

            return { ...line, counted_quantity: counted, difference, difference_value: difference === null ? null : difference * line.unit_cost };
        })
        .filter((line) => search.trim().split(/\s+/).every((word) => (line.name + ' ' + (line.sku ?? '') + ' ' + line.warehouse).toLowerCase().includes(word.toLowerCase())))
        .filter((line) => filter === 'all' || (filter === 'uncounted' && line.counted_quantity === null) || (filter === 'counted' && line.counted_quantity !== null) || (filter === 'difference' && (line.difference ?? 0) !== 0) || (filter === 'empty' && line.system_quantity === 0));

    const all = (sheet?.lines ?? []).map((line) => {
        const raw = counts[key(line)];
        const counted = raw === undefined || raw === '' || Number.isNaN(Number(raw)) ? null : Number(raw);

        return { line, counted };
    });
    const systemValue = all.reduce((sum, row) => sum + row.line.system_value, 0);
    const differenceValue = all.reduce((sum, row) => sum + (row.counted === null ? 0 : (row.counted - row.line.system_quantity) * row.line.unit_cost), 0);
    const countedLines = all.filter((row) => row.counted !== null).length;
    const withDifference = all.filter((row) => row.counted !== null && row.counted !== row.line.system_quantity).length;
    const draft = sheet?.stocktake ?? null;

    async function save(): Promise<number | null> {
        if (! sheet) {
            return null;
        }
        setBusy(true);
        setError('');
        setMessage('');
        try {
            const response = await apiRequest<{ data: Sheet }>('/api/reports/stocktake', {
                method: 'PUT',
                body: JSON.stringify({
                    warehouse_id: warehouseId ? Number(warehouseId) : null,
                    count_date: countDate,
                    note: note.trim() || null,
                    counts: sheet.lines.map((line) => ({ product_id: line.product_id, warehouse_id: line.warehouse_id, counted: counts[key(line)] === undefined || counts[key(line)] === '' ? null : counts[key(line)] })),
                }),
            });
            setSheet(response.data);
            setMessage(text('تم حفظ العد كمسودة.', 'The count was saved as a draft.'));

            return response.data.stocktake?.id ?? null;
        } catch (failure) {
            setError(failure instanceof Error ? failure.message : text('تعذّر الحفظ.', 'Could not save.'));

            return null;
        } finally {
            setBusy(false);
        }
    }

    async function approve(): Promise<void> {
        if (! (await requestConfirmation(text('سيُعدَّل المخزون ليساوي الكميات المعدودة، ولا يمكن التراجع عن الاعتماد. متابعة؟', 'Stock will be adjusted to the counted quantities and approval cannot be undone. Continue?')))) {
            return;
        }
        const id = await save();
        if (id === null) {
            return;
        }
        setBusy(true);
        try {
            const response = await apiRequest<{ data: Sheet }>('/api/reports/stocktakes/' + String(id) + '/approve', { method: 'POST' });
            setViewing(response.data);
            setRevision(value => value + 1);
            setTab('archive');
            setMessage(text('تم اعتماد الجرد وتسجيل التسويات.', 'The stocktake was approved and the adjustments recorded.'));
            await load();
        } catch (failure) {
            setError(failure instanceof Error ? failure.message : text('تعذّر الاعتماد.', 'Could not approve.'));
        } finally {
            setBusy(false);
        }
    }

    async function open(id: number): Promise<void> {
        try {
            setViewing((await apiRequest<{ data: Sheet }>('/api/reports/stocktakes/' + String(id))).data);
        } catch {
            setError(text('تعذّر فتح الجرد.', 'The stocktake could not be opened.'));
        }
    }

    function exportCsv(): void {
        if (tab !== 'stock' && tab !== 'archive') {
            if (!position) return;
            const { customers, suppliers, staff, obligations, current_balances_date: current, as_of: date } = position;
            const exportDate = tab === 'staff' || tab === 'obligations' ? current : date;
            const filename = 'stocktake-' + tab + '-' + exportDate + '.csv';
            const amount = text('المبلغ', 'Amount') + ' (' + currency + ')';
            const name = text('الاسم', 'Name');
            if (tab === 'customers' || tab === 'suppliers') {
                downloadCsv(filename, [[name, amount], ...position[tab].top.map(row => [row.name, row.amount])]);
            } else if (tab === 'staff') {
                downloadCsv(filename, [[name, text('مستحق له', 'Due'), text('عليه', 'Advance'), text('العملة', 'Currency')],
                    ...staff.rows.map(row => [row.name, row.due, row.debt, currency])]);
            } else if (tab === 'obligations') {
                downloadCsv(filename, [[name, text('الجهة', 'Authority'), text('الاستحقاق', 'Due date'), amount],
                    ...obligations.rows.map(row => [row.name, row.authority, row.due_date, row.amount])]);
            } else if (tab === 'accounts') {
                downloadCsv(filename, [[text('المجموعة', 'Group'), text('الحساب', 'Account'), name, amount],
                    ...position.assets.map(row => [text('الأصول', 'Assets'), row.code, row.name, row.amount]),
                    ...position.liabilities.map(row => [text('الالتزامات', 'Liabilities'), row.code, row.name, row.amount]),
                    ...position.equity.map(row => [text('حقوق الملكية', 'Equity'), row.code, row.name, row.amount])]);
            } else {
                const balances = stocktakeBalances(position);
                downloadCsv(filename, [[text('البند', 'Item'), amount, text('التاريخ', 'As of')],
                    [text('صافي ذمم العملاء ناقص الموردين', 'Customers less suppliers'), balances.netTrade, date],
                    [text('ذمم العملاء في الأستاذ', 'Ledger receivables'), balances.ledgerCustomers, date],
                    [text('فرق العملاء بين الأستاذ والسجل', 'Receivables difference'), balances.customerDifference, date],
                    [text('ذمم الموردين في الأستاذ', 'Ledger payables'), balances.ledgerSuppliers, date],
                    [text('فرق الموردين بين الأستاذ والسجل', 'Payables difference'), balances.supplierDifference, date],
                    [text('إجمالي الأصول', 'Total assets'), position.assets_total, date],
                    [text('إجمالي الالتزامات', 'Total liabilities'), position.liabilities_total, date],
                    [text('حقوق الملكية', 'Equity'), position.equity_total, date],
                    [text('رصيد التسويات', 'Settlement balance'), position.cash, date],
                    [position.stock_source === 'ledger' ? text('المخزون حسب الأستاذ', 'Ledger inventory') : text('المخزون بالتكلفة', 'Inventory at cost'), position.stock_value, date],
                    [text('لنا عند العملاء', 'Receivables'), customers.total, date],
                    [text('علينا للموردين', 'Payables'), suppliers.total, date],
                    [text('مستحقات الموظفين', 'Unpaid wages'), staff.due_total, current],
                    [text('سلف الموظفين', 'Advances'), staff.debt_total, current],
                    [text('ضرائب ورسوم', 'Taxes and fees'), obligations.total, current]]);
            }
            return;
        }
        const archived = tab === 'archive' ? viewing : null;
        const source = archived?.lines ?? rows;
        downloadCsv('stocktake-' + (archived?.stocktake?.count_date ?? countDate) + '.csv', [
            [text('المنتج', 'Product'), text('المستودع', 'Warehouse'), text('حسب النظام', 'System'), text('المعدود', 'Counted'), text('الفرق', 'Difference'), text('تكلفة الوحدة', 'Unit cost'), text('قيمة المخزون', 'Stock value'), text('قيمة الفرق', 'Difference value')],
            ...source.map((line) => [line.name, line.warehouse, line.system_quantity, line.counted_quantity, line.difference, line.unit_cost, line.system_value ?? line.system_quantity * line.unit_cost, line.difference_value]),
        ]);
    }

    const tabs: Array<{ id: Tab; label: string; badge?: string }> = [
        { id: 'summary', label: text('الملخص', 'Summary') },
        { id: 'stock', label: text('المخزون', 'Stock'), badge: String(countedLines) + '/' + String(all.length) },
        { id: 'customers', label: text('العملاء', 'Customers'), badge: position ? String(position.customers.count) : undefined },
        { id: 'suppliers', label: text('الموردون', 'Suppliers'), badge: position ? String(position.suppliers.count) : undefined },
        { id: 'staff', label: text('الموظفون', 'Staff'), badge: position ? String(position.staff.count) : undefined },
        { id: 'obligations', label: text('التزامات حكومية', 'Tax and fees'), badge: position ? String(position.obligations.count) : undefined },
        { id: 'accounts', label: text('الحسابات', 'Accounts') },
        { id: 'archive', label: text('الأرشيف', 'Archive'), badge: String(archive.length) },
    ];
    const [stockPage, setStockPage] = useState(0);
    const [partyPage, setPartyPage] = useState(0);
    useEffect(() => { setStockPage(0); }, [search, filter, warehouseId]);
    useEffect(() => { setPartyPage(0); }, [tab]);
    const stockPageSize = 15;
    const partyPageSize = 12;
    const pagedRows = rows.slice(stockPage * stockPageSize, (stockPage + 1) * stockPageSize);
    const pager = (total: number, page: number, size: number, go: (next: number) => void) => total <= size ? null : (
        <div className="flex items-center justify-between gap-3 border-t border-[var(--ac-line)] px-4 py-2 text-xs text-[var(--ac-text-muted)] print:hidden">
            <span dir="ltr" className="tabular-nums">{page * size + 1}–{Math.min(total, (page + 1) * size)} / {total}</span>
            <div className="flex gap-2">
                <button type="button" disabled={page === 0} onClick={() => go(page - 1)} className="h-8 rounded-[10px] border border-[var(--ac-line)] px-3 font-semibold disabled:opacity-40">{text('السابق', 'Previous')}</button>
                <button type="button" disabled={(page + 1) * size >= total} onClick={() => go(page + 1)} className="h-8 rounded-[10px] border border-[var(--ac-line)] px-3 font-semibold disabled:opacity-40">{text('التالي', 'Next')}</button>
            </div>
        </div>
    );
    const intro = (title: string, body: string) => (
        <div className="mb-3">
            <h2 className="text-base font-bold text-[var(--ac-text)]">{title}</h2>
            <p className="mt-1 max-w-3xl text-xs leading-6 text-[var(--ac-text-muted)]">{body}</p>
        </div>
    );
    const partyTable = (rowsList: Position['customers']['top'], total: number) => {
        const slice = rowsList.slice(partyPage * partyPageSize, (partyPage + 1) * partyPageSize);

        return (
            <TableCard>
                <table className="w-full text-xs">
                    <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                        <tr>
                            <th className="w-12 px-4 py-2 text-start font-semibold">#</th>
                            <th className="px-3 py-2 text-start font-semibold">{text('الاسم', 'Name')}</th>
                            <th dir="ltr" className="px-3 py-2 text-end font-semibold">{text('المبلغ', 'Amount')}</th>
                            <th dir="ltr" className="px-4 py-2 text-end font-semibold">{text('من الإجمالي', 'Share')}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {slice.map((row, index) => (
                            <tr key={row.id} className="border-t border-[var(--ac-line)]">
                                <td className="px-4 py-2 text-start text-[var(--ac-text-muted)]">{partyPage * partyPageSize + index + 1}</td>
                                <td className="px-3 py-2 text-start font-semibold">{row.name}</td>
                                <td dir="ltr" className="px-3 py-2 text-end font-bold tabular-nums">{formatAmount(row.amount)}</td>
                                <td dir="ltr" className="px-4 py-2 text-end tabular-nums text-[var(--ac-text-muted)]">{total > 0 ? formatAmount((row.amount / total) * 100) + '%' : '—'}</td>
                            </tr>
                        ))}
                        {rowsList.length === 0 && <tr><td colSpan={4} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا شيء.', 'Nothing.')}</td></tr>}
                    </tbody>
                </table>
                {pager(rowsList.length, partyPage, partyPageSize, setPartyPage)}
            </TableCard>
        );
    };
    const tone = (value: number | null): string => (value === null || value === 0 ? '' : value < 0 ? 'text-red-600' : 'text-emerald-600');
    const table = (lines: Line[], editable: boolean) => (
        <div className="overflow-x-auto"><table className="w-full min-w-[820px] text-xs">
            <thead className="sticky top-0 z-[1] bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                <tr>
                    <th className="px-4 py-2 text-start font-semibold">{text('المنتج', 'Product')}</th>
                    <th className="px-3 py-2 text-start font-semibold">{text('المستودع', 'Warehouse')}</th>
                    <th dir="ltr" className="px-3 py-2 text-end font-semibold">{text('حسب النظام', 'System')}</th>
                    <th dir="ltr" className="px-3 py-2 text-end font-semibold">{text('المعدود فعلياً', 'Counted')}</th>
                    <th dir="ltr" className="px-3 py-2 text-end font-semibold">{text('الفرق', 'Difference')}</th>
                    <th dir="ltr" className="px-3 py-2 text-end font-semibold">{text('تكلفة الوحدة', 'Unit cost')}</th>
                    <th dir="ltr" className="px-3 py-2 text-end font-semibold">{text('قيمة المخزون', 'Stock value')}</th>
                    <th dir="ltr" className="px-4 py-2 text-end font-bold text-[var(--ac-text)]">{text('قيمة الفرق', 'Difference value')}</th>
                </tr>
            </thead>
            <tbody>
                {lines.map((line) => (
                    <tr key={key(line)} className="border-t border-[var(--ac-line)]">
                        <td className="px-4 py-1.5 text-start font-semibold">{line.name}{line.sku ? <span className="ms-2 text-[var(--ac-text-muted)]">{line.sku}</span> : null}</td>
                        <td className="px-3 py-2.5 text-start text-[var(--ac-text-muted)]">{line.warehouse}</td>
                        <td dir="ltr" className={'px-3 py-2.5 text-end tabular-nums ' + (line.system_quantity < 0 ? 'text-red-600' : '')}>{quantity(line.system_quantity)}</td>
                        <td dir="ltr" className="px-3 py-2.5 text-end">
                            {editable ? (
                                <input type="number" min="0" step="any" inputMode="decimal" dir="ltr" value={counts[key(line)] ?? ''} onChange={(event) => setCounts((current) => ({ ...current, [key(line)]: event.target.value }))} className="h-8 w-28 rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-2 text-end text-xs tabular-nums" />
                            ) : <span className="tabular-nums">{quantity(line.counted_quantity)}</span>}
                        </td>
                        <td dir="ltr" className={'px-3 py-2.5 text-end font-semibold tabular-nums ' + tone(line.difference)}>{quantity(line.difference)}</td>
                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(line.unit_cost)}</td>
                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(line.system_value ?? line.system_quantity * line.unit_cost)}</td>
                        <td dir="ltr" className={'px-4 py-2.5 text-end font-bold tabular-nums ' + tone(line.difference_value)}>{line.difference_value === null ? '—' : formatAmount(line.difference_value)}</td>
                    </tr>
                ))}
                {lines.length === 0 && <tr><td colSpan={8} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا مواد متتبَّعة المخزون بعد.', 'No stock-tracked items yet.')}</td></tr>}
            </tbody>
        </table></div>
    );

    return (
        <ReportShell
            ar={ar}
            title={text('الجرد السنوي', 'Annual stocktake')}
            question={text('اعدّ المخزون فعلياً وقارنه بما في النظام، ثم اعتمد الفروقات لتُسجَّل تسويات.', 'Count the stock, compare it with the system, then approve the differences to record adjustments.')}
            onExport={exportCsv}
            period={period}
            range={range}
            onChange={(nextPeriod, nextRange) => { setPartyPage(0); change(nextPeriod, nextRange); }}
            periods={['this_month', 'last_month', 'last_3_months', 'this_year', 'last_year']}
            maxDate={today()}
            exportDisabled={!sheet || (tab === 'archive' ? !viewing : tab !== 'stock' && !position)}
            error={error}
            loading={loading && sheet === null}
            hasData={sheet !== null}
        >
            {sheet && (
                <>
                    <nav className="my-5 flex gap-1 overflow-x-auto rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-surface-soft)] p-1 print:hidden" role="tablist">
                        {tabs.map((item) => (
                            <button key={item.id} type="button" role="tab" aria-selected={tab === item.id} onClick={() => setTab(item.id)} className={'h-10 shrink-0 grow rounded-[10px] px-3 text-xs font-semibold ' + (tab === item.id ? 'bg-[var(--ac-surface)] text-[var(--ac-accent)] shadow-sm' : 'text-[var(--ac-text-muted)] hover:text-[var(--ac-text)]')}>
                                {item.label}{item.badge !== undefined && <span dir="ltr" className="ms-2 inline-block rounded-full bg-[var(--ac-line)] px-2 py-0.5 text-[10px] tabular-nums">{item.badge}</span>}
                            </button>
                        ))}
                    </nav>

                    {message && <p role="status" className="mb-3 rounded-[10px] bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-700">{message}</p>}

                    {positionError && <div role="alert" className="my-3 flex gap-3 text-sm">{positionError}
                        <button type="button" className="font-bold underline" onClick={() => setRevision(value => value + 1)}>{text('تحديث', 'Retry')}</button>
                    </div>}
                    {tab === 'summary' && canSeeProfit && <StocktakeProfit key={range.from + ':' + range.to + ':' + revision} range={range} />}
                    {position && position.current_balances_date !== position.as_of && ['staff', 'obligations', 'stock'].includes(tab) && (
                        <p className="mb-4 rounded-xl bg-amber-500/10 p-3 text-sm leading-6">
                            {text('المخزون التاريخي من حساب الأستاذ 1200. ورقة العدّ وأرصدة الموظفين والرسوم تعرض الوضع الحالي بتاريخ ', 'Historical stock uses ledger account 1200. The count sheet, staff and fees reflect current balances on ')}
                            <bdi>{position.current_balances_date}</bdi>
                        </p>
                    )}
                    {tab === 'summary' && !positionError && (
                        position ? (
                            <StocktakeSummary
                                position={position}
                                text={text}
                                currency={currency}
                                counted={countedLines}
                                total={all.length}
                                withDifference={withDifference}
                                differenceValue={differenceValue}
                                warehouse={warehouses.find(item => String(item.id) === warehouseId)?.name ?? text('كل المستودعات', 'All warehouses')}
                                onOpen={setTab}
                                review={canReview && <AccountingReview range={{ from: range.from, to: position.as_of }} showProfit={!canSeeProfit} />}
                            />
                        ) : <p role="status" className="p-8 text-center text-sm text-[var(--ac-text-muted)]">{text('جارٍ تحميل الأرصدة…', 'Loading balances…')}</p>
                    )}

                    {tab === 'stock' && (
                        <>
                            {intro(text('جرد المخزون', 'Stock count'), text('اكتب الكمية المعدودة فعلياً لكل بند. «حسب النظام» هو الرصيد الحالي، و«الفرق» = المعدود − النظام، و«قيمة الفرق» = الفرق × تكلفة الوحدة. البند الفارغ لا يتغير. عند الاعتماد تُسجَّل تسوية مخزون لكل فرق ولا يمكن التراجع.', 'Enter the physically counted quantity per item. "System" is the current balance, "Difference" = counted − system, and "Difference value" = difference × unit cost. Empty items stay unchanged. Approval records a stock adjustment per difference and cannot be undone.'))}
                            <StatGrid>
                                <StatCard label={text('قيمة المخزون حسب النظام', 'Stock value per system')} value={formatAmount(systemValue)} currency={currency} />
                                <StatCard label={text('قيمة المخزون حسب الجرد', 'Stock value per count')} value={formatAmount(systemValue + differenceValue)} currency={currency} />
                                <StatCard label={text('إجمالي الفروقات', 'Total difference')} value={formatAmount(differenceValue)} currency={currency} tone={tone(differenceValue)} />
                                <StatCard label={text('بنود معدودة', 'Items counted')} value={String(countedLines) + ' / ' + String(all.length)} hint={String(withDifference) + ' ' + text('فيها فرق', 'with a difference')} />
                            </StatGrid>

                            <section className="mt-3 flex flex-wrap items-end gap-2 rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-3 print:hidden">
                                <label className="flex min-w-[220px] flex-[2] flex-col gap-1 text-[11px] text-[var(--ac-text-muted)]">
                                    {text('بحث', 'Search')}
                                    <span className="relative">
                                        <Search size={14} className="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2" />
                                        <input type="search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder={text('ابحث بالاسم أو الرمز أو المستودع…', 'Search by name, code or warehouse…')} className="h-9 w-full rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-surface)] ps-9 pe-2 text-xs" />
                                    </span>
                                </label>
                                <label className="flex flex-col gap-1 text-[11px] text-[var(--ac-text-muted)]">
                                    {text('المستودع', 'Warehouse')}
                                    <select value={warehouseId} onChange={(event) => { setViewing(null); setWarehouseId(event.target.value); }} className="h-9 rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-2 text-xs">
                                        <option value="">{text('كل المستودعات', 'All warehouses')}</option>
                                        {warehouses.map((warehouse) => <option key={warehouse.id} value={warehouse.id}>{warehouse.name}</option>)}
                                    </select>
                                </label>
                                <label className="flex flex-col gap-1 text-[11px] text-[var(--ac-text-muted)]">
                                    {text('عرض', 'Show')}
                                    <select value={filter} onChange={(event) => setFilter(event.target.value as Filter)} className="h-9 rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-2 text-xs">
                                        <option value="all">{text('كل البنود', 'All items')}</option>
                                        <option value="uncounted">{text('لم تُعدّ بعد', 'Not counted yet')}</option>
                                        <option value="counted">{text('المعدودة', 'Counted')}</option>
                                        <option value="difference">{text('فيها فرق', 'With a difference')}</option>
                                        <option value="empty">{text('رصيدها صفر', 'Zero balance')}</option>
                                    </select>
                                </label>
                                <label className="flex min-w-[160px] flex-1 flex-col gap-1 text-[11px] text-[var(--ac-text-muted)]">
                                    {text('ملاحظة', 'Note')}
                                    <input value={note} onChange={(event) => setNote(event.target.value)} maxLength={1000} className="h-9 rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-2 text-xs" />
                                </label>
                                <div className="flex gap-2">
                                    <button type="button" disabled={busy || countedLines === 0} onClick={() => void save()} className="h-9 rounded-[10px] border border-[var(--ac-line)] px-4 text-xs font-semibold text-[var(--ac-accent)] disabled:opacity-40">{text('حفظ مسودة', 'Save draft')}</button>
                                    <button type="button" disabled={busy || countedLines === 0} onClick={() => void approve()} className="h-9 rounded-[10px] bg-[var(--ac-accent)] px-4 text-xs font-semibold text-white disabled:opacity-40">{text('اعتماد', 'Approve')}</button>
                                </div>
                            </section>

                            <div className="mt-3">
                                <TableCard title={(draft ? text('مسودة الجرد', 'Draft count') : text('ورقة الجرد', 'Count sheet')) + ' · ' + String(rows.length) + ' / ' + String(all.length)}>
                                    {table(pagedRows, true)}
                                    {pager(rows.length, stockPage, stockPageSize, setStockPage)}
                                </TableCard>
                            </div>
                        </>
                    )}

                    {tab === 'customers' && (
                        <>
                            {intro(text('العملاء — ما لنا عندهم', 'Customers — what they owe us'), text('كل عميل عليه رصيد غير مسدد حتى نهاية الفترة، مرتّب من الأكبر. «من الإجمالي» هو نسبة رصيده من مجموع ذمم العملاء.', 'Every customer with an unpaid balance at the end of the period, largest first. "Share" is the customer\'s part of all customer balances.'))}
                            {position ? partyTable(position.customers.top, position.customers.total) : null}
                        </>
                    )}

                    {tab === 'suppliers' && (
                        <>
                            {intro(text('الموردون — ما علينا لهم', 'Suppliers — what we owe them'), text('كل مورد لنا عليه التزام غير مسدد حتى نهاية الفترة، مرتّب من الأكبر. «من الإجمالي» هو نسبة رصيده من مجموع ذمم الموردين.', 'Every supplier we still owe at the end of the period, largest first. "Share" is the supplier\'s part of all supplier balances.'))}
                            {position ? partyTable(position.suppliers.top, position.suppliers.total) : null}
                        </>
                    )}

                    {tab === 'staff' && (
                        <>
                            {intro(text('الموظفون — مستحقاتهم وسلفهم', 'Staff — dues and advances'), text('لكل موظف: «مستحق له» = ما كسبه ولم يُدفع له بعد (بعد خصم السلف والخصومات)، و«عليه» = ما أخذه أكثر من استحقاقه. الموظف الذي رصيده صفر لا يظهر.', 'Per employee: "Owed to them" = what they earned and has not been paid (after advances and deductions); "They owe" = what they took beyond what they earned. Employees at zero are not shown.'))}
                            {position ? (
                                <TableCard>
                                    <table className="w-full text-xs">
                                        <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]"><tr>
                                            <th className="px-4 py-2 text-start font-semibold">{text('الموظف', 'Employee')}</th>
                                            <th className="px-3 py-2 text-start font-semibold">{text('الوظيفة', 'Job')}</th>
                                            <th dir="ltr" className="px-3 py-2 text-end font-semibold">{text('مستحق له', 'Owed to them')}</th>
                                            <th dir="ltr" className="px-4 py-2 text-end font-semibold">{text('عليه', 'They owe')}</th>
                                        </tr></thead>
                                        <tbody>
                                            {position.staff.rows.map((row) => (
                                                <tr key={row.id} className="border-t border-[var(--ac-line)]">
                                                    <td className="px-4 py-2 text-start font-semibold">{row.name}</td>
                                                    <td className="px-3 py-2 text-start text-[var(--ac-text-muted)]">{row.job_title ?? '—'}</td>
                                                    <td dir="ltr" className="px-3 py-2 text-end font-bold tabular-nums">{row.due > 0 ? formatAmount(row.due) : '—'}</td>
                                                    <td dir="ltr" className={'px-4 py-2 text-end font-bold tabular-nums ' + (row.debt > 0 ? 'text-red-600' : '')}>{row.debt > 0 ? formatAmount(row.debt) : '—'}</td>
                                                </tr>
                                            ))}
                                            {position.staff.rows.length === 0 && <tr><td colSpan={4} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا مستحقات على الموظفين.', 'Nothing owed to or by staff.')}</td></tr>}
                                        </tbody>
                                    </table>
                                </TableCard>
                            ) : null}
                        </>
                    )}

                    {tab === 'obligations' && (
                        <>
                            {intro(text('التزامات حكومية', 'Taxes and government fees'), text('ضرائب ورسوم ودفعات للجهات الرسمية ما زال عليها رصيد غير مسدد، مرتبة بتاريخ الاستحقاق.', 'Taxes, fees and payments to authorities that still have an unpaid balance, by due date.'))}
                            {position ? (
                                <TableCard>
                                    <table className="w-full text-xs">
                                        <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]"><tr>
                                            <th className="px-4 py-2 text-start font-semibold">{text('البند', 'Item')}</th>
                                            <th className="px-3 py-2 text-start font-semibold">{text('الجهة', 'Authority')}</th>
                                            <th dir="ltr" className="px-3 py-2 text-end font-semibold">{text('الاستحقاق', 'Due')}</th>
                                            <th dir="ltr" className="px-4 py-2 text-end font-semibold">{text('المتبقي', 'Remaining')}</th>
                                        </tr></thead>
                                        <tbody>
                                            {position.obligations.rows.map((row) => (
                                                <tr key={row.id} className="border-t border-[var(--ac-line)]">
                                                    <td className="px-4 py-2 text-start font-semibold">{row.name}</td>
                                                    <td className="px-3 py-2 text-start text-[var(--ac-text-muted)]">{row.authority}</td>
                                                    <td dir="ltr" className="px-3 py-2 text-end tabular-nums">{row.due_date ?? '—'}</td>
                                                    <td dir="ltr" className="px-4 py-2 text-end font-bold tabular-nums">{formatAmount(row.amount)}</td>
                                                </tr>
                                            ))}
                                            {position.obligations.rows.length === 0 && <tr><td colSpan={4} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا التزامات مفتوحة.', 'No open obligations.')}</td></tr>}
                                        </tbody>
                                    </table>
                                </TableCard>
                            ) : null}
                        </>
                    )}

                    {tab === 'accounts' && (
                        <>
                            {intro(text('الحسابات — الأصول والالتزامات', 'Accounts — assets and liabilities'), text('هذه أرصدة دفتر الأستاذ حتى نهاية الفترة، وفيها أيضاً ما ليس له تبويب: الشركاء والقروض والأصول الثابتة والجمعيات المالية والضرائب. الأصول = ما تملكه (نقد، ذمم، مخزون…). الالتزامات = ما عليك للغير. حقوق الملكية = رأس المال والأرباح. الرصيد السالب (بالأحمر) يعني أن المسجَّل خرج أكثر مما دخل، وغالباً سببه أن الرصيد الافتتاحي لم يُدخل بعد.', 'These are ledger balances at the end of the period, including what has no tab of its own: partners, loans, fixed assets, savings groups and taxes. Assets = what you own (cash, receivables, stock…). Liabilities = what you owe others. Equity = capital and profits. A negative balance (red) means more went out than came in on record, usually because the opening balance was not entered yet.'))}
                            {position ? (
                                <div className="grid gap-4 lg:grid-cols-3">
                                    {[{ title: text('الأصول', 'Assets'), rows: position.assets, total: position.assets_total }, { title: text('الالتزامات', 'Liabilities'), rows: position.liabilities, total: position.liabilities_total }, { title: text('حقوق الملكية', 'Equity'), rows: position.equity, total: position.equity_total }].map((group) => (
                                        <TableCard key={group.title} title={group.title}>
                                            <table className="w-full text-xs"><tbody>
                                                {group.rows.map((row) => <tr key={row.code + row.name} className="border-t border-[var(--ac-line)] first:border-t-0"><td className="px-4 py-2 text-start">{row.name}</td><td dir="ltr" className={'px-4 py-2 text-end tabular-nums ' + (row.amount < 0 ? 'text-red-600' : '')}>{formatAmount(row.amount)}</td></tr>)}
                                                <tr className="border-t border-[var(--ac-line)] bg-[var(--ac-surface-soft)] font-bold"><td className="px-4 py-2 text-start">{text('الإجمالي', 'Total')}</td><td dir="ltr" className="px-4 py-2 text-end tabular-nums">{formatAmount(group.total)}</td></tr>
                                            </tbody></table>
                                        </TableCard>
                                    ))}
                                </div>
                            ) : null}
                        </>
                    )}

                    {tab === 'archive' && (
                        <>
                            {intro(text('أرشيف الجرد المعتمد', 'Approved stocktake archive'), text('كل جرد مخزون اعتُمد سابقاً مع فروقاته. اضغط «عرض» لترى بنوده.', 'Every stock count approved before, with its differences. Press "View" to see its items.'))}
                            <TableCard>
                                <table className="w-full text-xs">
                                    <tbody>
                                        {archive.map((item) => (
                                            <tr key={item.id} className="border-t border-[var(--ac-line)] first:border-t-0">
                                                <td dir="ltr" className="px-4 py-2.5 text-start font-semibold">{item.count_date}</td>
                                                <td className="px-3 py-2.5 text-start">{item.warehouse ?? text('كل المستودعات', 'All warehouses')}</td>
                                                <td dir="ltr" className={'px-3 py-2.5 text-end font-bold tabular-nums ' + tone(item.difference_value)}>{formatAmount(item.difference_value ?? 0)} {currency}</td>
                                                <td className="px-4 py-2.5 text-end"><button type="button" onClick={() => void open(item.id)} className="font-semibold text-[var(--ac-accent)] hover:underline">{text('عرض', 'View')}</button></td>
                                            </tr>
                                        ))}
                                        {archive.length === 0 && <tr><td className="p-6 text-center text-[var(--ac-text-muted)]">{text('لا جرد معتمد بعد.', 'No approved stocktake yet.')}</td></tr>}
                                    </tbody>
                                </table>
                            </TableCard>

                            {viewing?.stocktake && (
                                <div className="mt-4">
                                    <TableCard title={text('جرد معتمد بتاريخ ', 'Approved stocktake on ') + viewing.stocktake.count_date}>
                                        <div className="flex items-center justify-between gap-3 px-4 py-3 text-xs">
                                            <Chip tone="good">{text('معتمد', 'Approved')}</Chip>
                                            <span dir="ltr" className="tabular-nums">{text('الفرق: ', 'Difference: ')}{formatAmount(viewing.totals.difference_value)} {currency}</span>
                                            <button type="button" onClick={() => setViewing(null)} className="font-semibold text-[var(--ac-accent)]">{text('إغلاق', 'Close')}</button>
                                        </div>
                                        {table(viewing.lines, false)}
                                    </TableCard>
                                </div>
                            )}
                        </>
                    )}
                </>
            )}
        </ReportShell>
    );
}
