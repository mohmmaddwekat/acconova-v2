import { apiRequest, ApiError } from '@/lib/http';
import { AppShell } from '@/layouts/AppShell';
import { FinancialActions } from './FinancialActions';
import { AccountingReview } from '@/pages/Reports/AccountingReview';
import { useLocale } from '@/lib/i18n';
import { changePercent, formatAmount, periodLabels, periodRange, reportRangeFromUrl, type PeriodKey, type PeriodRange } from '@/pages/Reports/periods';
import type { AppPageProps } from '@/types/app';
import { Head, usePage } from '@inertiajs/react';
import {
    ArrowDownRight,
    ArrowRight,
    ArrowUpRight,
    Banknote,
    BarChart3,
    Boxes,
    CalendarClock,
    Factory,
    HandCoins,
    Landmark,
    Minus,
    Package,
    PieChart,
    Receipt,
    ShoppingBag,
    Sparkles,
    TrendingUp,
    Users,
    Wallet,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useState } from 'react';

type Figure = { value: number | null; previous: number | null };

type Overview = {
    lines_without_cost: number;
    profit_breakdown?: { net_sales: number; cost_of_goods: number | null; operating_expenses: number; wages: number };
    profit_preview?: { kind: 'estimate' | 'partial'; net: number; gross: number; complete?: number; total?: number } | null;
    currency: string;
    from: string;
    to: string;
    previous_from: string;
    previous_to: string;
    period: { revenue: Figure; gross_profit: Figure; expenses: Figure; net_profit: Figure; net_cash: Figure };
    today: { receivables: number; payables: number; stock_value: number };
};

type ReportLink = { title: string; question: string; href: string; visible?: boolean };
type ReportGroup = { title: string; icon: LucideIcon; links: ReportLink[] };

const readyPeriods: Exclude<PeriodKey, 'custom'>[] = ['this_month', 'last_month', 'last_3_months', 'this_year', 'last_year'];

export default function ReportsIndex() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const organization = usePage<AppPageProps>().props.workspace.activeOrganization;
    const fallbackCurrency = organization?.currency ?? '';
    const permissions = organization?.permissions;
    const builtInAccess = ['owner', 'admin', 'manager', 'accountant'].includes(organization?.role ?? '');
    const allowed = (permission: string): boolean => (permissions ? permissions.includes(permission) : builtInAccess);

    const canViewReports = allowed('reports.view');
    const canReview = canViewReports && allowed('reports.ledger_activity.view');
    const canSales = allowed('finance.sales.view');
    const canPurchases = allowed('finance.purchases.view');
    const canCash = allowed('finance.cash.view');
    const canViewLedgerActivity = canViewReports && canCash && canSales && canPurchases && allowed('reports.ledger_activity.view');
    const canLegacyCombined = canViewReports && canSales && canPurchases && canCash && allowed('inventory.view') && allowed('staff.view');
    const canTenders = allowed('finance.tenders.view');

    const initialRange = reportRangeFromUrl(usePage().url);
    const [period, setPeriod] = useState<PeriodKey>(initialRange ? readyPeriods.find(key => {
        const preset = periodRange(key);
        return preset.from === initialRange.from && preset.to === initialRange.to;
    }) ?? 'custom' : 'this_month');
    const [range, setRange] = useState<PeriodRange>(() => initialRange ?? periodRange('this_month'));
    const [cash, setCash] = useState<{ today: number; closing: number; currency: string; physical?: { net_if_staff_cash: number } } | null>(null);
    const rangeQuery = '?from=' + range.from + '&to=' + range.to;
    const [overview, setOverview] = useState<Overview | null>(null);
    const currency = overview?.currency ?? fallbackCurrency;
    const [loading, setLoading] = useState(true);
    const [checkedRange, setCheckedRange] = useState('');
    const [failed, setFailed] = useState(false);
    const [status, setStatus] = useState(0);
    const [retry, setRetry] = useState(0);
    const [currencyUnavailable, setCurrencyUnavailable] = useState(false);

    useEffect(() => {
        if (! canViewReports) {
            setLoading(false);

            return;
        }

        const controller = new AbortController();
        if (!range.from || !range.to || range.from > range.to) return;
        setCash(null);
        setCheckedRange('');
        const requests: Promise<unknown>[] = [];
        if (canCash) {
            requests.push(apiRequest<{ data: { today: number; closing: number; currency: string; physical?: { net_if_staff_cash: number } } }>('/api/reports/cash-box' + rangeQuery, { signal: controller.signal })
                .then((response) => { if (!controller.signal.aborted) setCash(response.data); })
                .catch((error) => {
                    if (!controller.signal.aborted && error instanceof ApiError && error.status === 404) {
                        setStatus(404);
                        setFailed(true);
                    }
                }));
        }

        setLoading(true);
        setFailed(false);
        setCurrencyUnavailable(false);
        setOverview(null);

        if (!canLegacyCombined) setLoading(false);
        else requests.push(apiRequest<{ data: Overview }>('/api/reports/overview?from=' + range.from + '&to=' + range.to, { signal: controller.signal })
            .then((response) => { if (!controller.signal.aborted) setOverview(response.data); })
            .catch((error) => {
                if (! controller.signal.aborted) {
                    setFailed(true);
                    setStatus(error instanceof ApiError ? error.status : 0);
                    setCurrencyUnavailable(Boolean(error instanceof ApiError && error.fieldErrorCodes.currency?.includes('legacy_report_currency_unavailable')));
                }
            })
            .finally(() => {
                if (! controller.signal.aborted) {
                    setLoading(false);
                }
            }));

        void Promise.allSettled(requests).then(() => {
            if (!controller.signal.aborted) setCheckedRange(rangeQuery);
        });
        return () => controller.abort();
    }, [rangeQuery, canViewReports, canCash, canLegacyCombined, retry]);

    const groups: ReportGroup[] = [
        {
            title: text('الأرباح', 'Profit'),
            icon: TrendingUp,
            links: [
                { title: text('قائمة الدخل الشهرية', 'Monthly income statement'), question: text('كم ربحت شهراً بشهر؟', 'How much did I make, month by month?'), href: '/app/reports/income-statement', visible: canLegacyCombined },
                { title: text('ربحية المنتجات والعملاء والطلبيات', 'Product, customer and order profitability'), question: text('أي منتج وأي عميل يربّحني أكثر؟', 'Which product and customer earn me the most?'), href: '/app/reports/profitability', visible: canLegacyCombined },
                { title: text('ما أبيعه بخسارة', 'What I sell at a loss'), question: text('أي منتج أو عميل يخسّرني؟', 'Which product or customer loses me money?'), href: '/app/reports/profitability', visible: canLegacyCombined },
                { title: text('مقارنة الفترات', 'Period comparison'), question: text('هل أنا أحسن من الشهر الماضي أو من السنة الماضية؟', 'Am I doing better than last month or last year?'), href: '/app/reports/comparison', visible: canLegacyCombined },
            ],
        },
        {
            title: text('المبيعات', 'Sales'),
            icon: ShoppingBag,
            links: [
                { title: text('تنفيذ وفوترة أوامر البيع', 'Sales order fulfillment & invoicing'), question: text('أي أوامر بيع متأخرة أو منفذة ولم تُفوتر؟', 'Which sales orders are overdue or fulfilled but not invoiced?'), href: '/app/reports/order-flow/sales', visible: canViewReports && allowed('operations.sales_orders.view') },
                { title: text('تقرير المبيعات', 'Sales report'), question: text('كم بعت؟ ولمن؟ وكم أعطيت من خصم؟', 'How much did I sell, to whom, and how much discount did I give?'), href: '/app/reports/sales', visible: canViewReports },
                { title: text('الخصومات', 'Discounts'), question: text('كم أعطيت من خصم؟ ولمن؟', 'How much discount did I give, and to whom?'), href: '/app/reports/discounts', visible: canViewReports },
                { title: text('فواتير البيع', 'Sales invoices'), question: text('كل فواتير البيع وحالة دفعها', 'Every sales invoice and whether it is paid'), href: '/app/invoices', visible: canSales },
            ],
        },
        {
            title: text('الذمم والتحصيل', 'Receivables and payables'),
            icon: HandCoins,
            links: [
                { title: text('من عليه لي؟', 'Who owes me?'), question: text('ديون العملاء مرتبة بعمرها، ومن تأخّر أكثر من 60 يوماً', 'Customer debts by age, and who is over 60 days late'), href: '/app/reports/ar-aging', visible: canSales && canPurchases && canCash },
                { title: text('لمن عليّ؟', 'Whom do I owe?'), question: text('ما عليك للموردين مرتباً بعمره، وما الأولى بالدفع', 'What you owe suppliers by age, and what to pay first'), href: '/app/reports/ap-aging', visible: canSales && canPurchases && canCash },
                { title: text('من يدفع في موعده؟', 'Who pays on time?'), question: text('كم يوماً يستغرق كل عميل ليدفع؟', 'How many days does each customer take to pay?'), href: '/app/reports/payment-behavior', visible: canSales },
                { title: text('التحصيل ووعود الدفع', 'Collections and promises'), question: text('من وعد بالدفع ومن تأخّر؟', 'Who promised to pay, and who is late?'), href: '/app/finance/collections', visible: canSales },
                { title: text('الإقفال الشهري والسنوي وإهلاك الأصول', 'Closing and depreciation'), question: text('راجع الشهر ثم أقفله، وإعادة فتحه تحتاج صلاحية وسبباً', 'Review the month and close it; reopening needs permission and a reason'), href: '/app/reports/month-close', visible: canViewReports },
                { title: text('قائمة الدخل من الأستاذ', 'Income statement from the ledger'), question: text('الأرباح كما يراها دفتر الأستاذ، ومن كل بند إلى فواتيره ودفعاته', 'Profit as the ledger sees it, and from each line down to its invoices and payments'), href: '/app/reports/ledger-income-statement', visible: canReview },
                { title: text('الميزانية', 'Balance sheet'), question: text('ماذا تملك وماذا عليك، مع الأرصدة الافتتاحية للحسابات', 'What you own and owe, with the opening balances of the accounts'), href: '/app/reports/balance-sheet', visible: canReview },
                { title: text('التغيرات في حقوق الملكية', 'Changes in equity'), question: text('كيف تغير رأس المال والأرباح والتوزيعات؟', 'How did capital, earnings and distributions change?'), href: '/app/reports/ledger-activity/equity', visible: canViewLedgerActivity },
                { title: text('حركة الحسابات اليومية', 'Daily account activity'), question: text('ما رصيد الحساب وحركته اليومية حسب العملة؟', 'What is the daily account balance and movement by currency?'), href: '/app/reports/ledger-activity/daily', visible: canViewLedgerActivity },
                { title: text('ميزان المراجعة', 'Trial balance'), question: text('الرصيد الافتتاحي والحركة والختامي لكل حساب، ومنه إلى القيود والمستندات', 'Opening, movement and closing for every account, down to the entries and documents'), href: '/app/reports/trial-balance', visible: canReview },
                { title: text('فحص تطابق الذمم مع الأستاذ', 'Receivables against the ledger'), question: text('هل أرصدة العملاء والموردين تساوي حساباتهم في الأستاذ؟', 'Do customer and supplier balances match their ledger accounts?'), href: '/app/reports/ledger-reconciliation', visible: canReview },
            ],
        },
        {
            title: text('المشتريات والمناقصات', 'Procurement & tenders'),
            icon: ShoppingBag,
            links: [
                { title: text('استلام وفوترة أوامر الشراء', 'Purchase order receiving & invoicing'), question: text('ما الالتزامات المفتوحة والطلبات المتأخرة والمستلمة دون فواتير؟', 'What is still awaiting receipt, overdue, or received but not invoiced?'), href: '/app/reports/order-flow/purchases', visible: canViewReports && allowed('operations.purchase_orders.view') },
                { title: text('العقود والالتزامات والتجديد', 'Contracts, obligations & renewal'), question: text('أي عقود تنتهي أو التزامات تتأخر؟', 'Which contracts expire or have overdue obligations?'), href: '/app/reports/procurement-contracts', visible: canViewReports && allowed('finance.contracts.view') && allowed('reports.contracts.view') },
                { title: text('أداء المناقصات والموردين', 'Tender & supplier participation'), question: text('كم طلباً ترسّى؟ وما نسبة استجابة الموردين والفرق عن الميزانية؟', 'How many tenders were awarded, supplier response rates and budget variances?'), href: '/app/reports/procurement', visible: canViewReports && canTenders },
            ],
        },
        {
            title: text('المخزون', 'Stock'),
            icon: Boxes,
            links: [
                { title: text('ذكاء المخزون', 'Stock insights'), question: text('كم قيمة مخزوني؟ وما الراكد وما الناقص؟', 'What is my stock worth? What is stuck or running low?'), href: '/app/inventory/intelligence' },
                { title: text('أسعار الشراء', 'Purchase prices'), question: text('هل اشتريت المادة بسعر أغلى هذه المرة؟', 'Did I pay more for a material this time?'), href: '/app/reports/purchase-prices', visible: canPurchases },
                { title: text('الموردون', 'Suppliers'), question: text('من أشتري منه أكثر؟ وهل يرفع أسعاره؟', 'Whom do I buy from most, and are they raising prices?'), href: '/app/reports/suppliers', visible: canPurchases },
                { title: text('الجرد السنوي', 'Annual stocktake'), question: text('عدّ المخزون فعلياً وقارنه بالنظام واعتمد الفروقات', 'Count the stock, compare with the system and approve the differences'), href: '/app/reports/stocktake', visible: canViewReports && allowed('inventory.view') },
                { title: text('المخزون والمستودعات', 'Stock and warehouses'), question: text('الكميات الحالية في كل مستودع', 'Current quantities in every warehouse'), href: '/app/inventory' },
            ],
        },
        {
            title: text('النقد والمصاريف', 'Cash and expenses'),
            icon: Wallet,
            links: [
                { title: text('كشف الشيكات والاستحقاقات', 'Cheque register and maturities'), question: text('ما الشيكات المعلقة والمصروفة والراجعة حسب الاستحقاق والعملة؟', 'Which cheques are pending, cleared or returned by maturity and currency?'), href: '/app/finance/returned-cheques?report=1', visible: canCash && canViewReports && allowed('reports.cheque_register.view') },
                { title: text('التدفقات النقدية المثبتة', 'Evidenced cash flows'), question: text('ما النقد المسجل والحركات البنكية المثبتة؟ وما المستبعد؟', 'Which recorded cash and evidenced bank movements occurred, and what is excluded?'), href: '/app/reports/actual-cash-flow', visible: canViewReports && canCash && allowed('finance.reconciliation.view') && allowed('reports.actual_cash_flow.view') },
                { title: text('صندوق النقدية', 'Cash box'), question: text('مطابقة النقد مع الرصيد الفعلي وفصل الشيكات', 'Reconcile cash and separate cheques'), href: '/app/reports/cash-box', visible: canCash && canViewReports },
                { title: text('توقع السيولة', 'Cash forecast'), question: text('كم سيبقى معي في الأسابيع القادمة؟', 'How much will I have in the coming weeks?'), href: '/app/reports/cash-forecast', visible: canLegacyCombined },
                { title: text('المصاريف النثرية', 'Petty expenses'), question: text('أين ذهبت المصاريف الصغيرة؟', 'Where did the small expenses go?'), href: '/app/reports/petty-expenses', visible: canCash },
                { title: text('الميزانيات', 'Budgets'), question: text('هل التزمت بالميزانية؟', 'Did I stay within the budget?'), href: '/app/finance/budgets', visible: canCash },
            ],
        },
        {
            title: text('الموظفون', 'Staff'),
            icon: Users,
            links: [
                { title: text('كشف الرواتب', 'Payroll'), question: text('كم استحق كل موظف وكم دفعت له؟', 'What did each employee earn and what was paid?'), href: '/app/staff/payroll' },
                { title: text('الحضور والغياب', 'Attendance'), question: text('من حضر ومن غاب هذا الشهر؟', 'Who was present or absent this month?'), href: '/app/staff/attendance' },
            ],
        },
        {
            title: text('الإنتاج', 'Production'),
            icon: Factory,
            links: [
                { title: text('تقرير الإنتاج', 'Production report'), question: text('كم أنتجت وما المواد التي استُهلكت وكم كلّفت الوحدة؟', 'How much did I produce, which materials were used and what did a unit cost?'), href: '/app/reports/production', visible: canViewReports },
            ],
        },
    ];

    const preview = overview?.profit_preview;
    const scope = preview?.kind === 'estimate' ? text('تقديري للفترة', 'Period estimate')
        : preview?.kind === 'partial' ? text(`فقط ${preview.complete} من ${preview.total} أشهر`, `Only ${preview.complete} of ${preview.total} months`) : '';
    const net = preview ? { value: preview.net, previous: null } : overview?.period.net_profit;
    const gross = preview ? { value: preview.gross, previous: null } : overview?.period.gross_profit;
    const cards: Array<{ label: string; figure: Figure | undefined; icon: LucideIcon; goodWhenUp: boolean; href?: string }> = [
        { label: text('المبيعات', 'Sales'), figure: overview?.period.revenue, icon: Receipt, goodWhenUp: true },
        { label: text('الربح الإجمالي', 'Gross profit'), figure: gross, href: '/app/reports/income-statement', icon: PieChart, goodWhenUp: true },
        { label: text('المصاريف والأجور', 'Expenses and wages'), figure: overview?.period.expenses, icon: Banknote, goodWhenUp: false },
        { label: (net?.value ?? 0) < 0 ? text('صافي الخسارة', 'Net loss') : text('صافي الربح', 'Net profit'), figure: net, icon: TrendingUp, goodWhenUp: true, href: '/app/reports/income-statement' },
        { label: text('صافي حركة السندات المسجلة', 'Net recorded voucher movement'), figure: overview?.period.net_cash, icon: Landmark, goodWhenUp: true },
    ];

    return (
        <AppShell>
            <Head title={text('التقارير', 'Reports')} />

            <main dir={ar ? 'rtl' : 'ltr'} className="mx-auto w-full max-w-[1500px] px-3 py-5 sm:px-5 lg:px-8">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-[var(--ac-text)]">{text('التقارير', 'Reports')}</h1>
                        <p className="mt-1 text-sm text-[var(--ac-text-muted)]">{text('اختر الفترة لترى أرقامك، ثم افتح التقرير الذي يجيب عن سؤالك.', 'Pick a period to see your numbers, then open the report that answers your question.')}</p>
                    </div>
                    {canViewReports && (
                        <div className="flex flex-wrap gap-2">
                            {readyPeriods.map((key) => (
                                <button
                                    key={key}
                                    type="button"
                                    onClick={() => { const dates = periodRange(key); window.location.assign('/app/reports?from=' + dates.from + '&to=' + dates.to); }}
                                    className={'h-9 rounded-full border px-4 text-xs font-semibold ' + (period === key ? 'border-[var(--ac-accent)] bg-[var(--ac-accent)] text-white' : 'border-[var(--ac-line)] bg-[var(--ac-surface)] text-[var(--ac-text)]')}
                                >
                                    {periodLabels[key][ar ? 0 : 1]}
                                </button>
                            ))}
                            <label className="flex items-center gap-2 text-xs text-[var(--ac-text-muted)]">{text('من', 'From')}<input type="date" dir="ltr" value={range.from} max={range.to} onChange={(e) => { if (e.target.value && e.target.value <= range.to) { setPeriod('custom'); setRange({ ...range, from: e.target.value }); } }} className="h-9 rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] px-2" /></label>
                            <label className="flex items-center gap-2 text-xs text-[var(--ac-text-muted)]">{text('إلى', 'To')}<input type="date" dir="ltr" value={range.to} min={range.from} max={periodRange('this_month').to} onChange={(e) => { if (e.target.value && e.target.value >= range.from && e.target.value <= periodRange('this_month').to) { setPeriod('custom'); setRange({ ...range, to: e.target.value }); } }} className="h-9 rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] px-2" /></label>
                        </div>
                    )}
                </header>

                {canViewReports && (
                    <section className="mt-5">
                        {!canLegacyCombined && <p className="mb-3 text-sm text-[var(--ac-text-muted)]">{text('تحتاج الأرقام المجمعة إلى صلاحيات البيع والشراء والنقد والمخزون والموظفين. تبقى التقارير المصرح بها متاحة أدناه.', 'The combined figures require sales, purchases, cash, inventory and staff permissions. Authorized individual reports remain available below.')}</p>}
                        {failed && <div role="alert" className="rounded-[14px] border border-red-200 bg-red-50 p-4 text-sm text-red-700">{currencyUnavailable ? text('الملخص القديم غير متاح بسبب عملات مختلفة أو تكاليف/أرصدة تاريخية بلا تحويل موثوق. استخدم تقارير الأستاذ بحسب العملة.', 'Legacy summary is unavailable because records have different currencies without reliable historical conversion. Use the currency-specific ledger reports.') : <>
                            {status === 401 || status === 419 ? text('انتهت الجلسة. سجّل الدخول مجددًا.', 'Session expired. Sign in again.')
                                : status === 403 ? text('صلاحيات عرض التقرير غير كافية.', 'Report access denied.')
                                : status === 429 ? text('طلبات كثيرة. انتظر دقيقة قبل المحاولة.', 'Too many requests. Wait a minute before retrying.')
                                : text('تعذّر تحميل ملخص الفترة.', 'Period summary unavailable.')}
                            {status > 0 && <bdi> (HTTP {status})</bdi>}
                            <button type="button" className="mx-3 font-bold underline" onClick={() => status === 404 ? window.location.replace('/app/reports' + rangeQuery) : setRetry(n => n + 1)}>{text('إعادة المحاولة', 'Retry')}</button>
                        </>}</div>}

                        {canCash && <a href={'/app/reports/cash-box' + rangeQuery} className="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4"><div><h2 className="font-bold">{text('صافي النقد المسجل للفترة', 'Recorded period cash net')}</h2><p className="text-xs text-[var(--ac-text-muted)]">{text('رصيد التسويات (ليس النقد): ', 'Settlement closing (not cash): ')}{cash ? formatAmount(cash.closing) + ' ' + cash.currency : '—'}</p></div><b dir="ltr" className="text-2xl tabular-nums text-[var(--ac-accent)]">{cash?.physical ? formatAmount(cash.physical.net_if_staff_cash) + ' ' + cash.currency : '—'}</b></a>}
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                            {cards.map((card) => {
                                const Icon = card.icon;
                                const change = card.figure && card.figure.value !== null && card.figure.previous !== null ? changePercent(card.figure.value, card.figure.previous) : null;
                                const good = change === null ? null : (card.goodWhenUp ? change >= 0 : change <= 0);
                                const body = (
                                    <>
                                        <div className="flex items-center justify-between text-[var(--ac-text-muted)]">
                                            <span className="text-[11px] font-semibold">{card.label}</span>
                                            <Icon size={15} />
                                        </div>
                                        {card.href && scope && <div className="mt-1 text-xs font-bold text-[var(--ac-accent)]">{scope}</div>}
                                        {loading
                                            ? <div className="mt-3 h-8 w-28 animate-pulse rounded-lg bg-[var(--ac-surface-soft)]" />
                                            : !card.figure || card.figure.value === null ? <div className="mt-2 text-sm text-[var(--ac-text-muted)]">{card.href && overview?.lines_without_cost ? text('تكلفة ناقصة', 'Missing costs') : text('غير متاح','Unavailable')}</div> : <div className={'mt-1 text-2xl font-bold tabular-nums ' + (card.href ? (card.figure.value >= 0 ? 'text-emerald-700' : 'text-red-700') : 'text-[var(--ac-text)]')} dir="ltr">{formatAmount(card.figure.value)} <span className="text-xs font-semibold text-[var(--ac-text-muted)]">{currency}</span></div>}
                                        {card.figure && card.figure.value !== null && card.figure.previous !== null && ! loading && (
                                            <div className={'mt-2 flex items-center gap-1 text-[11px] font-semibold ' + (change === null ? 'text-[var(--ac-text-muted)]' : good ? 'text-emerald-700' : 'text-red-700')}>
                                                {change === null ? <Minus size={12} /> : change >= 0 ? <ArrowUpRight size={12} /> : <ArrowDownRight size={12} />}
                                                {change === null
                                                    ? text('لا فترة سابقة للمقارنة', 'Nothing to compare with')
                                                    : <span dir="ltr">{formatAmount(Math.abs(change))}%</span>}
                                                {change !== null && <span className="font-normal text-[var(--ac-text-muted)]">{text('عن الفترة السابقة', 'vs the previous period')}</span>}
                                            </div>
                                        )}
                                    </>
                                );

                                return card.href ? (
                                    <a key={card.label} href={card.href + rangeQuery} className="rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 shadow-[var(--ac-shadow-soft)] transition hover:border-[var(--ac-line-strong)]">{body}</a>
                                ) : (
                                    <div key={card.label} className="rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 shadow-[var(--ac-shadow-soft)]">{body}</div>
                                );
                            })}
                        </div>

                        {!loading && overview?.profit_breakdown && overview.period.net_profit.value !== null && overview.profit_breakdown.cost_of_goods !== null && (
                            <section className="mt-3 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h2 className="font-bold">{text('كيف وصلنا إلى صافي الربح؟', 'How was net profit calculated?')}</h2>
                                    <a href={'/app/reports/income-statement' + rangeQuery} className="text-xs font-bold text-[var(--ac-accent)] underline">{text('افتح تفاصيل التكلفة والمصاريف', 'Open cost and expense details')}</a>
                                </div>
                                <dl className="mt-3 grid grid-cols-2 gap-2 lg:grid-cols-5">
                                    {([
                                        [text('صافي المبيعات', 'Net sales'), overview.profit_breakdown.net_sales],
                                        [text('تكلفة البضاعة', 'Cost of goods'), -overview.profit_breakdown.cost_of_goods],
                                        [text('مصاريف التشغيل', 'Operating expenses'), -overview.profit_breakdown.operating_expenses],
                                        [text('الأجور المستحقة', 'Earned wages'), -overview.profit_breakdown.wages],
                                        [text('صافي الربح / الخسارة', 'Net profit / loss'), overview.period.net_profit.value],
                                    ] as const).map(([name, value], i) => <div key={name} className="rounded-xl bg-[var(--ac-surface-soft)] p-3">
                                        <dt className="text-xs text-[var(--ac-text-muted)]">{name}</dt>
                                        <dd className={'mt-1 font-bold tabular-nums ' + (i === 4 ? (value < 0 ? 'text-red-700 dark:text-red-300' : 'text-emerald-700 dark:text-emerald-300') : '')}><bdi dir="ltr">{formatAmount(value)}</bdi> <span className="text-xs">{currency}</span></dd>
                                    </div>)}
                                </dl>
                                {overview.profit_breakdown.net_sales > 0 && <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{text('هامش صافي الربح من صافي المبيعات', 'Net margin on net sales')}: <bdi className="font-bold">{formatAmount(overview.period.net_profit.value / overview.profit_breakdown.net_sales * 100)}%</bdi> · {text('الذمم والمقبوضات ليست أرباحًا إضافية.', 'Receivables and receipts are not additional profit.')}</p>}
                            </section>
                        )}
                        {overview && overview.lines_without_cost > 0 && (
                            <a href={'/app/reports/income-statement' + rangeQuery} className="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-500/40 bg-amber-500/10 p-4 text-sm">
                                <span>{text('بنود بدون تكلفة موثّقة في الفترة', 'Lines without documented costs')} · <b>{overview.lines_without_cost}</b></span>
                                <span className="font-bold underline">{text('راجع الفواتير والتكاليف', 'Review invoices and costs')}</span>
                            </a>
                        )}
                        {checkedRange === rangeQuery && <FinancialActions key={retry} query={rangeQuery} overview={overview} cash={canCash} forecast={canLegacyCombined}
                            advisor={allowed('ai.assistant.use') && allowed('ai.business_data.use')}
                            actual={canCash && allowed('finance.reconciliation.view') && allowed('reports.actual_cash_flow.view')} />}
                        {checkedRange === rangeQuery && canReview && range.to <= periodRange('this_month').to && <AccountingReview range={range} />}
                        <div className="mt-3 grid gap-3 sm:grid-cols-3">
                            {[
                                { label: text('عليهم لي (ذمم العملاء)', 'Owed to me (customers)'), value: overview?.today.receivables, href: '/app/reports/ar-aging', visible: canSales },
                                { label: text('عليّ لهم (ذمم الموردين)', 'I owe (suppliers)'), value: overview?.today.payables, href: '/app/reports/ap-aging', visible: canPurchases },
                                { label: text('قيمة المخزون', 'Stock value'), value: overview?.today.stock_value, href: '/app/inventory/intelligence', visible: true },
                            ].filter((item) => item.visible).map((item) => (
                                <a key={item.label} href={item.href} className="flex items-center justify-between rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-4 py-3 text-sm hover:border-[var(--ac-line-strong)]">
                                    <span className="text-xs font-semibold text-[var(--ac-text-muted)]">{item.label}<span className="ms-2 font-normal">{text('الآن', 'now')}</span></span>
                                    <b className="tabular-nums" dir="ltr">{item.value === undefined || loading ? '…' : formatAmount(item.value)} <span className="text-[10px] font-semibold text-[var(--ac-text-muted)]">{currency}</span></b>
                                </a>
                            ))}
                        </div>
                    </section>
                )}

                <section className="mt-8 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {groups.map((group) => {
                        const Icon = group.icon;
                        const links = group.links.filter((link) => link.visible !== false);

                        if (links.length === 0) {
                            return null;
                        }

                        return (
                            <div key={group.title} className="rounded-[20px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 shadow-[var(--ac-shadow-soft)]">
                                <div className="mb-2 flex items-center gap-2">
                                    <span className="flex size-9 items-center justify-center rounded-[12px] bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]"><Icon size={17} /></span>
                                    <h2 className="text-base font-bold text-[var(--ac-text)]">{group.title}</h2>
                                </div>
                                <ul className="divide-y divide-[var(--ac-line)]">
                                    {links.map((link) => (
                                        <li key={link.title}>
                                            <a href={['/app/reports/actual-cash-flow', '/app/reports/stocktake', '/app/reports/ledger-income-statement', '/app/reports/balance-sheet', '/app/reports/trial-balance', '/app/reports/ledger-reconciliation', '/app/reports/cash-box', '/app/reports/income-statement', '/app/reports/profitability', '/app/reports/sales', '/app/reports/comparison', '/app/reports/discounts', '/app/reports/petty-expenses', '/app/reports/production', '/app/reports/purchase-prices', '/app/reports/suppliers', '/app/reports/payment-behavior'].includes(link.href) ? link.href + rangeQuery : link.href} className="group flex items-center justify-between gap-3 py-2.5">
                                                <span className="min-w-0">
                                                    <span className="block text-sm font-semibold text-[var(--ac-text)] group-hover:text-[var(--ac-accent)]">{link.title}</span>
                                                    <span className="block text-xs text-[var(--ac-text-muted)]">{link.question}</span>
                                                </span>
                                                <ArrowRight size={14} className={'shrink-0 text-[var(--ac-text-muted)] ' + (ar ? 'rotate-180' : '')} />
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        );
                    })}
                </section>

                <details className="mt-6 rounded-[20px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4">
                    <summary className="flex cursor-pointer items-center gap-2 text-sm font-bold text-[var(--ac-text)]">
                        <Package size={16} />
                        {text('أدوات متقدمة (للمحاسب)', 'Advanced tools (for the accountant)')}
                    </summary>
                    <div className="mt-3 grid gap-3 md:grid-cols-3">
                        {[
                            { title: text('استوديو التقارير', 'Report studio'), description: text('40 تحليلاً: مقارنة الفترات، الانحرافات، الباريتو، السيناريوهات، وغيرها.', '40 analyses: period comparison, variances, Pareto, scenarios and more.'), href: '/app/reports/studio', icon: Sparkles },
                            { title: text('منشئ التقارير', 'Report builder'), description: text('ابنِ تقريراً بأعمدتك وفلاترك واحفظه.', 'Build a report with your own columns and filters, and save it.'), href: '/app/reports/builder', icon: BarChart3 },
                            { title: text('التقارير المجدولة', 'Scheduled reports'), description: text('تقارير تُجهَّز تلقائياً ولكل تشغيل لقطة محفوظة.', 'Reports prepared automatically, each run saved as a snapshot.'), href: '/app/reports/scheduled', icon: CalendarClock, visible: canSales || canPurchases || canCash },
                        ].filter((tool) => tool.visible !== false).map((tool) => {
                            const Icon = tool.icon;

                            return tool.href === '/app/reports/scheduled' ? (
                                <a key={tool.href} href={tool.href} className="rounded-[14px] border border-[var(--ac-line)] p-3 hover:bg-[var(--ac-surface-soft)]">
                                    <div className="flex items-center gap-2 text-sm font-bold"><Icon size={15} className="text-[var(--ac-accent)]" />{tool.title}</div>
                                    <p className="mt-1 text-xs text-[var(--ac-text-muted)]">{tool.description}</p>
                                </a>
                            ) : (
                                <a key={tool.href} href={tool.href} className="rounded-[14px] border border-[var(--ac-line)] p-3 hover:bg-[var(--ac-surface-soft)]">
                                    <div className="flex items-center gap-2 text-sm font-bold"><Icon size={15} className="text-[var(--ac-accent)]" />{tool.title}</div>
                                    <p className="mt-1 text-xs text-[var(--ac-text-muted)]">{tool.description}</p>
                                </a>
                            );
                        })}
                    </div>
                </details>
            </main>
        </AppShell>
    );
}
