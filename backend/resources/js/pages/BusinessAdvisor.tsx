import { AppShell } from '@/layouts/AppShell';
import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { BarChart3, ExternalLink, LoaderCircle, ShieldCheck, Sparkles } from 'lucide-react';
import { useState } from 'react';

type Metric = { key: string; current: number; previous: number | null; unit: string };
type Block = { key: string; source: string; timing: 'period' | 'current'; metrics: Metric[]; note: string };
type Signal = { type: string; block: string; metric: string; severity: 'attention' | 'review' | 'positive'; current: number; previous: number | null; unit: string; source: string; timing: 'period' | 'current'; change_percent: number | null };
type Scenario = { type: 'collection' | 'purchase_reduction' | 'invoice_growth'; base: number; unit: string; source: string; timing: 'period' | 'current'; block: string };
type Evidence = {
    from: string; to: string; previous_from: string; previous_to: string;
    as_of: string; focus: string; blocks: Block[]; limitations: string[]; signals: Signal[]; scenarios: Scenario[];
};
type Result = { evidence: Evidence; analysis: string; total_tokens: number };

const names: Record<string, [string, string]> = {
    all: ['كل الشركة', 'Whole business'], sales: ['المبيعات', 'Sales'],
    sales_overdue: ['ذمم العملاء المتأخرة', 'Overdue receivables'],
    purchases: ['فواتير المشتريات', 'Purchase invoices'], purchases_overdue: ['ذمم الموردين المتأخرة', 'Overdue payables'],
    cash: ['الصندوق والسيولة', 'Cash box'], inventory: ['المخزون', 'Inventory'],
    production: ['الإنتاج', 'Production'], procurement: ['المشتريات والمناقصات', 'Procurement'],
    tenders_current: ['وضع المناقصات الحالي', 'Current tenders'], staff: ['الموظفون', 'Workforce'],
    sales_order_flow: ['تنفيذ وفوترة أوامر البيع', 'Sales order fulfillment and billing'],
    purchase_order_flow: ['استلام وفوترة أوامر الشراء', 'Purchase order receiving and billing'],
    order_active_orders: ['الأوامر المعتمدة أو المنفذة', 'Confirmed or fulfilled orders'],
    order_awaiting: ['أوامر تنتظر التنفيذ', 'Orders awaiting fulfillment'],
    order_overdue: ['أوامر متأخرة', 'Overdue orders'],
    order_without_expected_date: ['أوامر بلا موعد متوقع', 'Orders without expected date'],
    order_uninvoiced: ['أوامر منفذة غير مفوترة بالكامل', 'Orders fulfilled but not fully billed'],
    order_missing_lines: ['أوامر بلا بنود', 'Orders missing lines'],
    order_ordered_value: ['قيمة الأوامر', 'Order value'],
    order_awaiting_value: ['قيمة تنتظر التنفيذ', 'Awaiting fulfillment value'],
    order_overdue_value: ['قيمة متأخرة', 'Overdue value'],
    order_uninvoiced_value: ['قيمة منفذة غير مفوترة', 'Fulfilled unbilled value'],
    invoice_count: ['عدد الفواتير', 'Invoice count'], invoiced_total: ['إجمالي الفواتير', 'Invoiced total'],
    overdue_count: ['عدد الفواتير المتأخرة', 'Overdue invoices'], overdue_balance: ['المبلغ المتأخر', 'Overdue balance'],
    cash_opening: ['رصيد افتتاحي', 'Opening balance'], cash_incoming: ['المقبوض', 'Incoming'],
    cash_outgoing: ['المدفوع', 'Outgoing'], cash_net: ['صافي الحركة', 'Net movement'],
    cash_closing: ['الرصيد الختامي', 'Closing balance'], cash_pending_in: ['شيكات قبض معلقة', 'Pending incoming cheques'],
    cash_pending_out: ['شيكات دفع معلقة', 'Pending outgoing cheques'],
    tracked_products: ['أصناف مراقبة', 'Tracked products'], low_stock_products: ['مخزون منخفض', 'Low stock'],
    out_of_stock_products: ['أصناف نافدة', 'Out of stock'], employees: ['إجمالي الموظفين', 'Employees'],
    active: ['نشط', 'Active'], inactive: ['غير نشط', 'Inactive'], without_department: ['دون قسم', 'Without department'],
    production_runs: ['عمليات إنتاج', 'Production runs'], production_products: ['أصناف منتجة', 'Produced products'],
    tenders_created: ['مناقصات منشأة', 'Tenders created'], open_tenders: ['مناقصات مفتوحة', 'Open tenders'],
    expired_open_tenders: ['مفتوحة تجاوزت موعدها', 'Open past deadline'],
};

const signalLabels: Record<string, [string, string, string, string]> = {
    sales_growth: ['ارتفاع إجمالي الفواتير', 'Higher invoice totals', 'راجع حجم الطلب وهوامش المنتجات للتأكد من أن النمو مربح.', 'Review demand and product margins to verify profitable growth.'],
    sales_decline: ['انخفاض إجمالي الفواتير', 'Lower invoice totals', 'راجع الأصناف والعملاء والخصومات ومعدل تحويل العروض.', 'Review products, customers, discounts and quote conversion.'],
    collect_overdue: ['فرصة تحسين التحصيل', 'Collection opportunity', 'رتّب متابعة الفواتير المتأخرة حسب موعد الاستحقاق وحجم الرصيد.', 'Prioritize overdue invoices by due date and balance.'],
    review_payables: ['مستحقات موردين متأخرة', 'Overdue supplier invoices', 'راجع خطة السداد وشروط الموردين قبل الاستحقاقات التالية.', 'Review payment plans and supplier terms before upcoming due dates.'],
    cash_outflow: ['صافي حركة الصندوق سالب', 'Negative cash-box movement', 'راجع مصادر المقبوضات والمدفوعات؛ الحركة السالبة لا تعني خسارة بحد ذاتها.', 'Inspect receipts and payments; negative movement is not necessarily a loss.'],
    negative_cash_box: ['رصيد الصندوق المسجل سالب', 'Negative recorded cash-box balance', 'طابق السجلات مع النقد الفعلي وأرصدة الافتتاح قبل اتخاذ قرار.', 'Reconcile records to physical cash and opening balances before deciding.'],
    stockouts: ['أصناف نافدة', 'Stockouts', 'راجع الطلب والمخزون المتاح ومواعيد التوريد لتجنب فقد المبيعات.', 'Review demand, available inventory and supplier lead times to avoid lost sales.'],
    low_stock: ['مخزون منخفض', 'Low stock', 'راجع نقطة إعادة الطلب والتوريد والأصناف ذات الأولوية.', 'Review reorder levels, supply and priority items.'],
    overdue_orders: ['أوامر تجاوزت موعد التنفيذ', 'Orders past expected date', 'راجع الأوامر المتأخرة وموعد التوريد أو التسليم وأسباب التأخير المثبتة.', 'Inspect overdue orders, receipt or delivery dates and documented causes.'],
    uninvoiced_orders: ['تنفيذ غير مفوتر بالكامل', 'Fulfilled orders not fully billed', 'طابق الكميات المنفذة مع الفواتير وراجع الأوامر قبل إنشاء فاتورة.', 'Reconcile fulfilled quantities to invoices and review orders before creating an invoice.'],
    orders_missing_date: ['مواعيد تنفيذ ناقصة', 'Missing expected dates', 'حدد مواعيد الاستلام أو التسليم لتقييم خطر التأخير.', 'Record receipt or delivery dates before assessing delay risk.'],
    orders_missing_lines: ['بيانات بنود ناقصة', 'Missing order lines', 'راجع الأوامر دون بنود؛ قيمها ليست دليلًا على عدم وجود التزام.', 'Review orders without lines; their values do not prove a commitment is absent.'],
    expired_tenders: ['مناقصات تجاوزت موعدها', 'Open tenders past deadline', 'راجع إغلاق المناقصات أو تمديدها حسب سياسة المشتريات.', 'Review closing or extending tenders under purchasing policy.'],
};
const scenarioLabels: Record<Scenario['type'], [string, string, string, string]> = {
    collection: ['تحصيل جزء من المتأخرات', 'Recover part of overdue receivables', 'سيولة محتملة إذا تم تحصيل المبلغ فعليًا؛ ليست ربحًا إضافيًا.', 'Potential liquidity if actually collected; not additional profit.'],
    purchase_reduction: ['تخفيض إجمالي فواتير الشراء', 'Reduce purchase invoice totals', 'فرق افتراضي في قيمة الفواتير، وليس وفرًا محاسبيًا مؤكدًا؛ افحص الكميات والجودة والضرائب.', 'Hypothetical difference in invoice totals, not proven accounting savings; check quantities, quality and tax.'],
    invoice_growth: ['زيادة إجمالي فواتير المبيعات', 'Increase sales invoice totals', 'زيادة افتراضية في الفوترة وليس النقد أو الربح؛ افحص التكاليف والخصومات والتحصيل.', 'Hypothetical invoicing increase, not cash or profit; check costs, discounts and collection.'],
};

const notes: Record<string, string> = {
    sales: 'إجمالي الفواتير الصادرة، وليس صافي الإيراد أو الربح أو المقبوضات.',
    purchases: 'إجمالي الفواتير الصادرة، وليس مصروف الفترة أو المدفوعات.',
    sales_overdue: 'الرصيد غير المسدد للفواتير المتأخرة حاليًا، وليس كامل رصيد العميل.',
    purchases_overdue: 'الرصيد غير المسدد للفواتير المتأخرة حاليًا، وليس كامل رصيد المورد.',
    cash: 'الصندوق المسجل بعملة الشركة وليس رصيد البنك. حالة الشيكات المعلقة الحالية لا تمثل تاريخ تصفيتها.',
    inventory: 'المخزون المتاح حاليًا بعد طرح المحجوز، وليس مخزونًا تاريخيًا أو تقييمًا ماليًا.',
    production: 'العمليات المرحلة غير المعكوسة؛ عدد العمليات لا يقيس الكفاءة أو الهدر أو الربح.',
    staff: 'أعداد الموظفين حاليًا فقط، دون معلومات فردية أو رواتب أو استنتاجات عن الإنتاجية.',
    procurement: 'عدد المناقصات المنشأة؛ لا يشمل محتويات العروض المغلقة أو تفاصيل الموردين.',
    tenders_current: 'المناقصات المفتوحة حاليًا والمفتوحة التي تجاوزت موعدها.',
    sales_order_flow: 'الحالة الحالية لأوامر البيع الصادرة في الفترة المحددة، لا حالة تاريخية. تستبعد المسودات والملغاة؛ القيم حسب أسعار البنود ولا تعني إيرادًا أو نقدًا أو ربحًا.',
    purchase_order_flow: 'الحالة الحالية لأوامر الشراء الصادرة في الفترة المحددة، لا حالة تاريخية. تستبعد المسودات والملغاة؛ القيم حسب أسعار البنود ولا تعني تكلفة أو نقدًا أو ربحًا.',
};

const surface = 'rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5 shadow-[var(--ac-shadow-soft)]';
const field = 'w-full rounded-xl border border-[var(--ac-line)] bg-[var(--ac-bg)] px-3 py-2.5 text-sm text-[var(--ac-text)]';
const button = 'inline-flex items-center justify-center gap-2 rounded-xl border border-[var(--ac-line)] px-4 py-2.5 text-sm font-semibold hover:border-[var(--ac-accent)] disabled:opacity-50';
const endpoint = '/api/ai/business-advisor';
function dateValue(date: Date) {
    return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
}

export default function BusinessAdvisor() {
    const ar = useLocale() === 'ar';
    const t = (arabic: string, english: string) => ar ? arabic : english;
    const label = (key: string) => names[key]?.[ar ? 0 : 1] ?? key;
    const today = dateValue(new Date());
    const [from, setFrom] = useState(today.slice(0, 7) + '-01');
    const [to, setTo] = useState(today);
    const [focus, setFocus] = useState('all');
    const [goal, setGoal] = useState('');
    const [evidence, setEvidence] = useState<Evidence | null>(null);
    const [analysis, setAnalysis] = useState<Result | null>(null);
    const [loading, setLoading] = useState<'evidence' | 'analysis' | null>(null);
    const [error, setError] = useState('');
    const [billing, setBilling] = useState(false);
    const [scenarioIndex, setScenarioIndex] = useState(0);
    const [scenarioPercent, setScenarioPercent] = useState(10);
    const scenario = evidence?.scenarios?.[scenarioIndex];
    const scenarioImpact = scenario ? scenario.base * scenarioPercent / 100 : 0;
    const valid = Boolean(from && to && from <= to && to <= today);
    const format = (number: number | null) => number === null ? '—' : new Intl.NumberFormat(ar ? 'ar' : 'en', { maximumFractionDigits: 4 }).format(number);
    const reset = () => { setEvidence(null); setAnalysis(null); setError(''); setBilling(false); setScenarioIndex(0); };

    async function review(generate: boolean) {
        if (!valid || loading) return;
        setLoading(generate ? 'analysis' : 'evidence');
        setError('');
        setBilling(false);
        setAnalysis(null);
        setScenarioIndex(0);
        try {
            const period = { from, to, focus };
            if (generate) {
                const response = await apiRequest<{ data: Result }>(endpoint, {
                    method: 'POST', body: JSON.stringify({ ...period, goal, language: ar ? 'ar' : 'en' }),
                });
                setEvidence(response.data.evidence);
                setAnalysis(response.data);
            } else {
                const response = await apiRequest<{ data: Evidence }>(endpoint + '?' + new URLSearchParams(period));
                setEvidence(response.data);
            }
        } catch (err) {
            setBilling(err instanceof ApiError && err.status === 402);
            setError(err instanceof Error ? err.message : t('تعذرت المراجعة.', 'Review failed.'));
        } finally {
            setLoading(null);
        }
    }

    return <AppShell>
        <Head title={t('مستشار الأعمال', 'Business Advisor')} />
        <main dir={ar ? 'rtl' : 'ltr'} className="min-h-[calc(100dvh-72px)] bg-[var(--ac-bg)] p-4 text-[var(--ac-text)] sm:p-6">
            <div className="mx-auto max-w-[1300px] space-y-5">
                <header className={surface + ' flex flex-wrap items-center justify-between gap-4'}>
                    <div className="flex items-start gap-3">
                        <div className="rounded-xl bg-[var(--ac-accent-soft)] p-3 text-[var(--ac-accent)]"><Sparkles size={24}/></div>
                        <div>
                            <h1 className="text-xl font-bold sm:text-2xl">{t('مستشار الأعمال الذكي', 'AI Business Advisor')}</h1>
                            <p className="mt-1 text-sm text-[var(--ac-text-muted)]">{t('حوّل أرقام شركتك إلى تحليل واضح وقرارات مدعومة بالمصادر.', 'Turn business data into evidence-based insights and decisions.')}</p>
                        </div>
                    </div>
                    <Link href="/app/ai" className={button}>{t('المساعد الذكي', 'AI assistant')}</Link>
                </header>
                <section className={surface + ' space-y-4'}>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <label className="space-y-1 text-sm font-semibold">{t('من', 'From')}
                            <input type="date" value={from} max={to || today} disabled={!!loading} onChange={e => {setFrom(e.target.value); reset();}} className={field}/>
                        </label>
                        <label className="space-y-1 text-sm font-semibold">{t('إلى', 'To')}
                            <input type="date" value={to} min={from} max={today} disabled={!!loading} onChange={e => {setTo(e.target.value); reset();}} className={field}/>
                        </label>
                        <label className="space-y-1 text-sm font-semibold">{t('مجال التحليل', 'Analysis focus')}
                            <select value={focus} disabled={!!loading} onChange={e => {setFocus(e.target.value); reset();}} className={field}>
                                {['all', 'sales', 'cash', 'inventory', 'production', 'procurement', 'staff'].map(key => <option key={key} value={key}>{label(key)}</option>)}
                            </select>
                        </label>
                    </div>
                    <label className="block space-y-1 text-sm font-semibold">{t('هدف أو سؤال محدد (اختياري)', 'Specific goal or question (optional)')}
                        <textarea maxLength={1000} rows={2} value={goal} disabled={!!loading} onChange={e => {setGoal(e.target.value); setAnalysis(null);}} className={field} placeholder={t('مثلاً: كيف أحسن التحصيل وأقلل المخزون النافد؟', 'For example: how can we improve collections and reduce stockouts?')}/>
                    </label>
                    <div className="flex flex-wrap items-center gap-2">
                        <button type="button" disabled={!valid || !!loading} className={button} onClick={() => review(false)}>{loading === 'evidence' ? <LoaderCircle className="animate-spin" size={17}/> : <BarChart3 size={17}/>} {t('عرض البيانات والمقارنة', 'Preview evidence')}</button>
                        <button type="button" disabled={!valid || !!loading} className={button + ' bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]'} onClick={() => review(true)}>{loading === 'analysis' ? <LoaderCircle className="animate-spin" size={17}/> : <Sparkles size={17}/>} {t('إنشاء تحليل بالذكاء الاصطناعي', 'Generate AI review')}</button>
                    </div>
                    <p className="flex gap-2 text-xs text-[var(--ac-text-muted)]"><ShieldCheck size={16} className="shrink-0"/>{t('المعاينة لا تستهلك رصيد الذكاء الاصطناعي. إنشاء التحليل يرسل المؤشرات المصرح بها إلى مزود الذكاء الاصطناعي ويستهلك الرصيد. لا يعدّل أي سجلات، ولا يحفظ نص التحليل في سجل المحادثات.', 'Preview does not use AI credits. Generation sends authorized aggregate metrics to the AI provider and uses credits. It never changes business records or saves the review text in chat history.')}</p>
                    {error && <div role="alert" className="rounded-xl border border-red-500/40 p-3 text-sm text-[var(--ac-text)]">{error} {billing && <Link className="underline" href="/app/billing">{t('إدارة الرصيد', 'Manage credits')}</Link>}</div>}
                </section>
                {evidence && Boolean(evidence.signals?.length) && <section className="space-y-3">
                    <div>
                        <h2 className="text-lg font-bold">{t('الفرص والمخاطر الظاهرة في البيانات', 'Evidence-based opportunities and risks')}</h2>
                        <p className="text-xs text-[var(--ac-text-muted)]">{t('مؤشرات آلية لا تستهلك رصيد الذكاء الاصطناعي. ليست توقعات أو تقييمًا نهائيًا للشركة.', 'Deterministic indicators without AI credit use. Not predictions or a final health rating.')}</p>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {evidence.signals.map(signal => <article key={signal.type + ':' + signal.unit} className={surface + ' flex flex-col gap-2'}>
                            <span className={'w-fit rounded-md px-2 py-1 text-xs font-bold ' + (signal.severity === 'positive' ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : signal.severity === 'attention' ? 'bg-red-500/10 text-red-600 dark:text-red-400' : 'bg-amber-500/10 text-amber-600 dark:text-amber-400')}>
                                {signal.severity === 'positive' ? t('اتجاه إيجابي', 'Positive trend') : signal.severity === 'attention' ? t('يحتاج انتباه', 'Attention') : t('يحتاج مراجعة', 'Review')}
                            </span>
                            <h3 className="text-sm font-bold">{signalLabels[signal.type]?.[ar ? 0 : 1] ?? signal.type}</h3>
                            <div className="text-xl font-bold tabular-nums">{format(signal.current)} <span className="text-xs font-medium text-[var(--ac-text-muted)]">{signal.unit}</span></div>
                            {signal.previous !== null && <p className="text-xs text-[var(--ac-text-muted)]">{t('السابق', 'Previous')}: {format(signal.previous)} {signal.change_percent !== null && (' · ' + format(signal.change_percent) + '%')}</p>}
                            <p className="flex-1 text-xs leading-5 text-[var(--ac-text-muted)]">{signalLabels[signal.type]?.[ar ? 2 : 3]}</p>
                            <Link href={signal.source} className="text-xs font-semibold text-[var(--ac-accent)]">{t('مراجعة المصدر', 'Review source')} ↗</Link>
                        </article>)}
                    </div>
                </section>}
                {scenario && evidence && <section className={surface + ' space-y-4'}>
                    <div>
                        <h2 className="text-lg font-bold">{t('محاكاة قرار — ماذا لو؟', 'Decision simulation — what if?')}</h2>
                        <p className="mt-1 text-xs text-[var(--ac-text-muted)]">{t('محاكاة حسابية فورية تعتمد على الأرقام المختارة، ولا تغيّر أي بيانات.', 'Instant arithmetic simulation using selected evidence; no records change.')}</p>
                    </div>
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="space-y-3">
                            <label className="block space-y-1 text-sm font-semibold">{t('السيناريو', 'Scenario')}
                                <select className={field} value={scenarioIndex} onChange={e => setScenarioIndex(Number(e.target.value))}>
                                    {evidence.scenarios.map((item, index) => <option key={item.type + ':' + item.unit} value={index}>{scenarioLabels[item.type][ar ? 0 : 1]} · {item.unit}</option>)}
                                </select>
                            </label>
                            <label className="block space-y-2 text-sm font-semibold">
                                <span className="flex justify-between">{t('النسبة المفترضة', 'Assumed percentage')} <span>{scenarioPercent}%</span></span>
                                <input aria-label={t('النسبة المفترضة', 'Assumed percentage')} type="range" min={0} max={100} step={1} value={scenarioPercent} onChange={e => setScenarioPercent(Number(e.target.value))} className="w-full accent-[var(--ac-accent)]"/>
                            </label>
                        </div>
                        <div className="rounded-xl border border-[var(--ac-line)] bg-[var(--ac-bg)] p-4">
                            <p className="text-xs text-[var(--ac-text-muted)]">{t('القيمة المسجلة', 'Recorded base')}: {format(scenario.base)} {scenario.unit}</p>
                            <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{t('الأثر الافتراضي', 'Hypothetical impact')}</p>
                            <div className="text-2xl font-bold tabular-nums text-[var(--ac-accent)]">{format(scenarioImpact)} <span className="text-sm">{scenario.unit}</span></div>
                            <p className="mt-2 text-xs leading-5 text-[var(--ac-text-muted)]">{scenarioLabels[scenario.type][ar ? 2 : 3]}</p>
                        </div>
                    </div>
                    <Link href={scenario.source} className="text-xs font-semibold text-[var(--ac-accent)]">{t('مصدر القيمة المستخدمة', 'Source of base value')} ↗</Link>
                </section>}
                {analysis && <section className={surface + ' space-y-4'} aria-live="polite">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-lg font-bold">{t('رؤية المستشار وخطة العمل', 'Advisor insights and action plan')}</h2>
                        <span className="text-xs text-[var(--ac-text-muted)]">{format(analysis.total_tokens)} {t('رمز مستخدم', 'tokens used')}</span>
                    </div>
                    <div className="whitespace-pre-wrap break-words text-sm leading-7">{analysis.analysis}</div>
                    <p className="text-xs text-[var(--ac-text-muted)]">{t('النتائج توصيات تحتاج مراجعة بشرية. تحقق من المصادر أدناه قبل اتخاذ قرار.', 'Recommendations need human review. Check the evidence below before making decisions.')}</p>
                </section>}
                {evidence && <section className="space-y-3">
                    <div>
                        <h2 className="text-lg font-bold">{t('الأدلة ومصادر التحليل', 'Evidence and sources')}</h2>
                        <p className="mt-1 text-xs text-[var(--ac-text-muted)]">{t('الفترة', 'Period')}: {evidence.from} – {evidence.to} · {t('المقارنة السابقة', 'Previous period')}: {evidence.previous_from} – {evidence.previous_to} · {t('تمت القراءة', 'Read at')}: {new Date(evidence.as_of).toLocaleString(ar ? 'ar' : 'en')}</p>
                    </div>
                    {!evidence.blocks.length && <div className={surface}>{t('لا توجد مصادر مصرح بها لهذا المجال.', 'No authorized sources for this focus.')}</div>}
                    <div className="grid gap-3 xl:grid-cols-2">
                        {evidence.blocks.map(block => <article key={block.key} className={surface}>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h3 className="font-bold">{label(block.key)}</h3>
                                <Link href={block.source} className="inline-flex items-center gap-1 text-xs font-semibold text-[var(--ac-accent)]">{t('فتح المصدر', 'Open source')} <ExternalLink size={13}/></Link>
                            </div>
                            <p className="my-2 text-xs text-[var(--ac-text-muted)]">{block.timing === 'current' ? t('الحالة الحالية', 'Current position') : t('مقارنة الفترات', 'Period comparison')} · {ar ? (notes[block.key] ?? block.note) : block.note}</p>
                            {block.metrics.length === 0 ? <p className="py-3 text-sm text-[var(--ac-text-muted)]">{t('لا توجد سجلات مطابقة.', 'No matching records.')}</p> : <div className="overflow-x-auto">
                                <table className="w-full text-start text-xs">
                                    <thead className="text-[var(--ac-text-muted)]"><tr><th className="p-2 text-start">{t('المؤشر', 'Metric')}</th><th className="p-2 text-end">{t('الحالي', 'Current')}</th><th className="p-2 text-end">{t('السابق', 'Previous')}</th><th className="p-2 text-end">{t('الوحدة', 'Unit')}</th></tr></thead>
                                    <tbody>{block.metrics.map(metric => <tr key={metric.key + ':' + metric.unit} className="border-t border-[var(--ac-line)]">
                                        <td className="p-2 font-medium">{label(metric.key)}</td><td className="p-2 text-end font-semibold tabular-nums">{format(metric.current)}</td><td className="p-2 text-end tabular-nums">{format(metric.previous)}</td><td className="p-2 text-end">{metric.unit}</td>
                                    </tr>)}</tbody>
                                </table>
                            </div>}
                        </article>)}
                    </div>
                    <div className={surface + ' text-xs leading-6 text-[var(--ac-text-muted)]'}>
                        <h3 className="font-bold text-[var(--ac-text)]">{t('حدود هذه المراجعة', 'Review limitations')}</h3>
                        {ar ? <ul className="list-disc ps-5"><li>تظهر المصادر المختارة والمسموحة فقط؛ المصدر الناقص لا يعني صفرًا.</li><li>عدم وجود فواتير مطابقة لا يثبت اكتمال السجلات.</li><li>لا يجمع التحليل العملات، ولا يشمل صافي الربح أو التسوية البنكية أو دفتر الأستاذ الكامل أو توقعات أو مخزون وموظفين تاريخيين.</li></ul> : <ul className="list-disc ps-5">{evidence.limitations.map(note => <li key={note}>{note}</li>)}</ul>}
                    </div>
                </section>}
            </div>
        </main>
    </AppShell>;
}
