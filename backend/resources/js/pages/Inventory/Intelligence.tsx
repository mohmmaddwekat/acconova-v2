import { AppShell } from '@/layouts/AppShell';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { formatAmount } from '@/pages/Reports/periods';
import type { AppPageProps } from '@/types/app';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeftRight, CircleAlert, Hourglass, PackageX, RefreshCw, ShoppingCart } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

type InventorySignal = {
    product_id: number;
    name: string;
    sku: string | null;
    unit: string | null;
    on_hand: string;
    available: string;
    cost_price: string | null;
    frozen_capital: string;
    daily_demand: string;
    reorder_quantity: string;
    stockout_days: number | null;
    last_outbound_at: string | null;
    dead_stock_days: number | null;
    inventory_age_days: number | null;
};

type IntelligenceResponse = {
    settings: { lead_days: number; safety_days: number };
    summary: { dead_stock_products: number; dead_stock_capital: string; reorder_products: number; stockout_30_days: number };
    dead_stock: InventorySignal[];
    reorder_suggestions: InventorySignal[];
    stockout_forecast: InventorySignal[];
    aging: InventorySignal[];
};

type Tab = 'reorder' | 'stockout' | 'dead' | 'aging';

export default function InventoryIntelligence() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const currency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? '';

    const [data, setData] = useState<IntelligenceResponse | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [tab, setTab] = useState<Tab>('reorder');
    const [search, setSearch] = useState('');

    async function load(): Promise<void> {
        setLoading(true);
        setError('');

        try {
            const response = await apiRequest<{ data: IntelligenceResponse }>('/api/inventory/intelligence');

            setData(response.data);
        } catch {
            setError(text('تعذّر تحميل حالة المخزون.', 'The stock status could not be loaded.'));
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => {
        void load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const rows = useMemo(() => {
        const source = tab === 'reorder' ? data?.reorder_suggestions : tab === 'stockout' ? data?.stockout_forecast : tab === 'dead' ? data?.dead_stock : data?.aging;
        const needle = search.trim().toLowerCase();

        return (source ?? []).filter((row) => needle === '' || (row.name + ' ' + (row.sku ?? '')).toLowerCase().includes(needle));
    }, [data, tab, search]);

    const qty = (value: string | number, unit: string | null): string => formatAmount(Number(value)) + (unit ? ' ' + unit : '');
    const value = (row: InventorySignal): string => formatAmount(Number(row.frozen_capital)) + (currency ? ' ' + currency : '');
    const days = (count: number | null): string => (count === null ? '—' : formatAmount(Math.round(count)) + ' ' + text('يوم', 'days'));

    const urgency = (stockoutDays: number | null): { label: string; tone: string } => {
        if (stockoutDays === null) {
            return { label: text('لا استهلاك', 'No usage'), tone: 'bg-slate-100 text-slate-600' };
        }

        if (stockoutDays <= 7) {
            return { label: text('ينفد خلال ', 'Runs out in ') + days(stockoutDays), tone: 'bg-red-100 text-red-700' };
        }

        if (stockoutDays <= 14) {
            return { label: text('ينفد خلال ', 'Runs out in ') + days(stockoutDays), tone: 'bg-amber-100 text-amber-700' };
        }

        return { label: text('يكفي ', 'Lasts ') + days(stockoutDays), tone: 'bg-emerald-100 text-emerald-700' };
    };

    const tabs: Array<{ key: Tab; title: string; count: number | null; hint: string; icon: typeof CircleAlert; tone: string }> = [
        {
            key: 'reorder',
            title: text('اطلب هذه', 'Order these'),
            count: data?.summary.reorder_products ?? null,
            hint: text('كميتها لا تكفي حتى يصل التوريد (' + String(data?.settings.lead_days ?? 14) + ' يوماً توريد + ' + String(data?.settings.safety_days ?? 7) + ' أيام أمان)', 'Not enough until a delivery arrives (' + String(data?.settings.lead_days ?? 14) + ' days delivery + ' + String(data?.settings.safety_days ?? 7) + ' days safety)'),
            icon: ShoppingCart,
            tone: 'text-blue-700 bg-blue-50',
        },
        {
            key: 'stockout',
            title: text('ستنفد قريباً', 'Running out soon'),
            count: data?.summary.stockout_30_days ?? null,
            hint: text('تنفد خلال 30 يوماً بحسب استهلاكها الأخير', 'Run out within 30 days at the recent rate of use'),
            icon: CircleAlert,
            tone: 'text-red-700 bg-red-50',
        },
        {
            key: 'dead',
            title: text('راكدة', 'Not moving'),
            count: data?.summary.dead_stock_products ?? null,
            hint: text('لم تتحرك 30 يوماً أو أكثر، ومالها المجمّد ' + formatAmount(Number(data?.summary.dead_stock_capital ?? 0)) + ' ' + currency, 'No movement for 30+ days; money tied up ' + formatAmount(Number(data?.summary.dead_stock_capital ?? 0)) + ' ' + currency),
            icon: PackageX,
            tone: 'text-amber-700 bg-amber-50',
        },
        {
            key: 'aging',
            title: text('أقدم مخزون', 'Oldest stock'),
            count: null,
            hint: text('كم مضى على دخول المخزون الذي عندك', 'How long the stock you hold has been there'),
            icon: Hourglass,
            tone: 'text-slate-700 bg-slate-100',
        },
    ];

    const active = tabs.find((item) => item.key === tab) ?? tabs[0];

    return (
        <AppShell>
            <Head title={text('حالة المخزون', 'Stock status')} />

            <main dir={ar ? 'rtl' : 'ltr'} className="mx-auto w-full max-w-[1500px] px-3 py-5 sm:px-5 lg:px-8">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-[var(--ac-text)]">{text('حالة المخزون', 'Stock status')}</h1>
                        <p className="mt-1 max-w-2xl text-sm leading-6 text-[var(--ac-text-muted)]">
                            {text('ماذا أطلب؟ وماذا سينفد؟ وماذا لا يتحرك؟ بحسب مبيعاتك واستهلاك إنتاجك الفعلي.', 'What should I order, what will run out, and what is not moving? Based on your real sales and production use.')}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Link href="/app/inventory/transfers" className="inline-flex h-10 items-center gap-2 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-xs font-semibold">
                            <ArrowLeftRight size={14} />{text('طلبات النقل', 'Transfers')}
                        </Link>
                        <button type="button" onClick={() => void load()} className="inline-flex h-10 items-center gap-2 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-xs font-semibold">
                            <RefreshCw size={14} className={loading ? 'animate-spin' : ''} />{text('تحديث', 'Refresh')}
                        </button>
                    </div>
                </header>

                {error && <div role="alert" className="mt-4 rounded-[14px] border border-red-200 bg-red-50 p-4 text-sm text-red-700">{error}</div>}

                <section className="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {tabs.map((item) => {
                        const Icon = item.icon;

                        return (
                            <button
                                key={item.key}
                                type="button"
                                onClick={() => setTab(item.key)}
                                className={'rounded-[18px] border p-4 text-start shadow-[var(--ac-shadow-soft)] transition ' + (tab === item.key ? 'border-[var(--ac-accent)] bg-[var(--ac-accent-soft)]' : 'border-[var(--ac-line)] bg-[var(--ac-surface)] hover:border-[var(--ac-line-strong)]')}
                            >
                                <div className="flex items-center justify-between">
                                    <span className="text-sm font-bold text-[var(--ac-text)]">{item.title}</span>
                                    <span className={'flex size-8 items-center justify-center rounded-[10px] ' + item.tone}><Icon size={16} /></span>
                                </div>
                                {item.count !== null && <div className="mt-2 text-3xl font-bold tabular-nums" dir="ltr">{loading && ! data ? '…' : item.count}</div>}
                                <p className="mt-1 text-[11px] leading-5 text-[var(--ac-text-muted)]">{item.hint}</p>
                            </button>
                        );
                    })}
                </section>

                <section className="mt-5 overflow-hidden rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-[var(--ac-shadow-soft)]">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--ac-line)] p-4">
                        <h2 className="text-base font-bold text-[var(--ac-text)]">{active.title}</h2>
                        <input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder={text('ابحث باسم المنتج', 'Search by product name')}
                            className="h-10 min-w-[220px] rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-bg)] px-3 text-sm"
                        />
                    </div>

                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[640px] text-xs">
                            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                <tr>
                                    <th className="px-4 py-3 text-start font-semibold">{text('المنتج', 'Product')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('المتوفر', 'In stock')}</th>
                                    {tab === 'reorder' && <>
                                        <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('استهلاك يومي', 'Daily use')}</th>
                                        <th className="px-3 py-3 text-start font-semibold">{text('يكفي', 'Lasts')}</th>
                                        <th dir="ltr" className="px-4 py-3 text-end font-bold text-[var(--ac-text)]">{text('الكمية المقترحة للطلب', 'Suggested order')}</th>
                                    </>}
                                    {tab === 'stockout' && <>
                                        <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('استهلاك يومي', 'Daily use')}</th>
                                        <th className="px-4 py-3 text-start font-semibold">{text('متى ينفد', 'Runs out')}</th>
                                    </>}
                                    {tab === 'dead' && <>
                                        <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('قيمته', 'Worth')}</th>
                                        <th className="px-4 py-3 text-start font-semibold">{text('لم يتحرك منذ', 'Not moved for')}</th>
                                    </>}
                                    {tab === 'aging' && <>
                                        <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('قيمته', 'Worth')}</th>
                                        <th className="px-4 py-3 text-start font-semibold">{text('مخزّن منذ', 'In stock for')}</th>
                                    </>}
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row) => (
                                    <tr key={row.product_id} className="border-t border-[var(--ac-line)]">
                                        <td className="px-4 py-2.5 text-start">
                                            <span className="font-semibold text-[var(--ac-text)]">{row.name}</span>
                                            {row.sku && <span className="ms-2 text-[10px] text-[var(--ac-text-muted)]">{row.sku}</span>}
                                        </td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{qty(row.available, row.unit)}</td>
                                        {tab === 'reorder' && <>
                                            <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(Number(row.daily_demand))}</td>
                                            <td className="px-3 py-2.5"><span className={'rounded-full px-2.5 py-1 text-[11px] font-semibold ' + urgency(row.stockout_days).tone}>{urgency(row.stockout_days).label}</span></td>
                                            <td dir="ltr" className="px-4 py-2.5 text-end font-bold tabular-nums text-[var(--ac-accent)]">{qty(row.reorder_quantity, row.unit)}</td>
                                        </>}
                                        {tab === 'stockout' && <>
                                            <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(Number(row.daily_demand))}</td>
                                            <td className="px-4 py-2.5"><span className={'rounded-full px-2.5 py-1 text-[11px] font-semibold ' + urgency(row.stockout_days).tone}>{urgency(row.stockout_days).label}</span></td>
                                        </>}
                                        {tab === 'dead' && <>
                                            <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{value(row)}</td>
                                            <td className="px-4 py-2.5"><span className={'rounded-full px-2.5 py-1 text-[11px] font-semibold ' + ((row.dead_stock_days ?? 0) >= 90 ? 'bg-red-100 text-red-700' : (row.dead_stock_days ?? 0) >= 60 ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-600')}>{days(row.dead_stock_days)}</span></td>
                                        </>}
                                        {tab === 'aging' && <>
                                            <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{value(row)}</td>
                                            <td className="px-4 py-2.5"><span className={'rounded-full px-2.5 py-1 text-[11px] font-semibold ' + ((row.inventory_age_days ?? 0) >= 180 ? 'bg-red-100 text-red-700' : (row.inventory_age_days ?? 0) >= 90 ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-600')}>{days(row.inventory_age_days)}</span></td>
                                        </>}
                                    </tr>
                                ))}
                                {rows.length === 0 && (
                                    <tr><td colSpan={6} className="p-10 text-center text-sm text-[var(--ac-text-muted)]">
                                        {loading ? text('جارٍ التحميل…', 'Loading…') : tab === 'reorder' ? text('لا شيء يحتاج طلباً الآن.', 'Nothing needs ordering now.') : tab === 'stockout' ? text('لا شيء سينفد خلال 30 يوماً.', 'Nothing runs out within 30 days.') : tab === 'dead' ? text('لا مخزون راكد.', 'No stock is stuck.') : text('لا بيانات.', 'No data.')}
                                    </td></tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <p className="border-t border-[var(--ac-line)] px-4 py-3 text-[11px] leading-5 text-[var(--ac-text-muted)]">
                        {text('الاستهلاك اليومي = المبيعات واستهلاك الإنتاج في آخر 30 و90 يوماً. تُعرض أول 80 مادة في كل قائمة. المنتجات المؤرشفة لا تظهر هنا.', 'Daily use = sales and production use over the last 30 and 90 days. The first 80 items of each list are shown. Archived products are not shown.')}
                    </p>
                </section>
            </main>
        </AppShell>
    );
}
