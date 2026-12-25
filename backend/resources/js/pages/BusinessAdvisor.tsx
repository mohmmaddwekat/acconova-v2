import { requestConfirmation } from '@/lib/confirmation';
import { AppShell } from '@/layouts/AppShell';
import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Head, Link, usePage } from '@inertiajs/react';
import type { AppPageProps } from '@/types/app';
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
type ReviewAction = { id: string; title: string; owner_role: string; due_on: string; kpi: string; status: 'planned' | 'in_progress' | 'done' | 'dismissed'; progress_note: string | null; created_at: string; updated_at: string };
type Result = { actions?: ReviewAction[]; evidence: Evidence; analysis: string; total_tokens: number; review_id?: number | null; review_save_failed?: boolean };
type SavedReview = { id: number; period_from: string; period_to: string; focus: string; language: string; created_at: string };

const names: Record<string, [string, string]> = {
    all: ['كل الشركة', 'Whole business'], sales: ['المبيعات', 'Sales'],
    sales_margin_evidence: ['أدلة هوامش المبيعات', 'Sales margin evidence'],
    margin_line_revenue: ['قيمة بنود المبيعات قبل الضريبة', 'Sales line value before tax'],
    margin_credit_line_amount: ['قيمة بنود الإشعارات الدائنة', 'Credit line value'],
    margin_missing_cost_or_line: ['بنود أو تكاليف ناقصة', 'Missing lines or costs'],
    margin_credit_lines: ['بنود دائنة تحتاج معالجة التكلفة', 'Credit lines needing cost treatment'],
    margin_snapshot_gross: ['هامش إجمالي حسب التكلفة المسجلة', 'Gross margin based on recorded cost'],
    sales_pipeline_activity: ['نشاط فرص المبيعات والطلبات الواردة', 'Sales pipeline and inbound request activity'],
    sales_pipeline_current: ['وضع فرص المبيعات والطلبات الواردة الآن', 'Current sales pipeline and inbound requests'],
    pipeline_created: ['فرص مسجلة', 'Opportunities recorded'],
    inbound_requests_received: ['طلبات عملاء مستلمة', 'Inbound customer requests received'],
    inbound_responses_submitted: ['ردود مسجلة كمُرسلة', 'Responses recorded as submitted'],
    pipeline_won_recorded: ['نتائج فوز مسجلة', 'Recorded wins'],
    pipeline_lost_recorded: ['نتائج خسارة مسجلة', 'Recorded losses'],
    pipeline_open: ['فرص مفتوحة', 'Open opportunities'],
    pipeline_overdue_followup: ['متابعات متأخرة', 'Overdue follow-ups'],
    inbound_overdue_response: ['طلبات واردة تأخر الرد عليها', 'Inbound requests overdue for response'],
    inbound_submitted_late: ['ردود مسجلة بعد الموعد', 'Responses recorded late'],
    pipeline_expected_value: ['قيمة فرص مفتوحة متوقعة', 'Expected open opportunity value'],
    pipeline_unknown_currency: ['فرص بلا عملة موثقة', 'Opportunities without recorded currency'],
    sales_overdue: ['ذمم العملاء المتأخرة', 'Overdue receivables'],
    purchases: ['فواتير المشتريات', 'Purchase invoices'], purchases_overdue: ['ذمم الموردين المتأخرة', 'Overdue payables'],
    actual_cash_flow: ['حركة النقد والبنك المثبتة', 'Evidenced cash and bank flows'],
    actual_cash_incoming: ['مقبوضات مثبتة', 'Evidenced receipts'],
    actual_cash_outgoing: ['مدفوعات مثبتة', 'Evidenced payments'],
    actual_cash_net: ['صافي الحركة المثبتة', 'Evidenced net movement'],
    actual_cash_operating_net: ['صافي نشاط تشغيلي مصنف', 'Classified operating net'],
    actual_cash_investing_net: ['صافي نشاط استثماري مصنف', 'Classified investing net'],
    actual_cash_financing_net: ['صافي نشاط تمويلي مصنف', 'Classified financing net'],
    actual_cash_unclassified_net: ['صافي حركة غير مصنفة', 'Unclassified net'],
    actual_cash_excluded_incoming: ['قيمة قبض مستبعدة', 'Excluded incoming face value'],
    actual_cash_excluded_outgoing: ['قيمة دفع مستبعدة', 'Excluded outgoing face value'],
    actual_cash_excluded_count: ['سندات مستبعدة', 'Excluded vouchers'],
    actual_cash_bank_issue_count: ['سطور بنك غير مسواة أو غير صالحة', 'Unresolved or invalid bank lines'],
    cash: ['الصندوق والسيولة', 'Cash box'], inventory: ['المخزون', 'Inventory'],
    production: ['الإنتاج', 'Production'], procurement: ['المشتريات والمناقصات', 'Procurement'],
    tenders_current: ['وضع المناقصات الحالي', 'Current tenders'], staff: ['الموظفون', 'Workforce'],
    contracts_current: ['العقود والالتزامات الحالية', 'Current contracts and obligations'],
    contract_active: ['عقود نشطة', 'Active contracts'],
    contract_renewal_due: ['تجديد قريب أو منتهي', 'Renewal due or expired'],
    contract_expired_active: ['عقود نشطة منتهية', 'Expired active contracts'],
    contract_overdue_obligations: ['التزامات معلقة متأخرة', 'Overdue pending obligations'],
    contract_face_value: ['القيمة الاسمية للعقود النشطة', 'Active contract face value'],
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
    actual_cash_outflow: ['صافي التدفق المثبت سالب', 'Negative evidenced cash flow', 'راجع المدفوعات والمقبوضات المثبتة ومواعيد التسوية؛ لا يعني ذلك خسارة أو رصيداً سالباً.', 'Review evidenced payments, receipts and settlement dates; this is not a loss or negative balance.'],
    actual_cash_excluded: ['سندات مستبعدة من النقد الفعلي', 'Vouchers excluded from actual cash', 'راجع سبب الاستبعاد؛ لا تعتبر الشيكات المعلقة أو المجيّرة نقداً.', 'Review exclusion reasons; pending or endorsed cheques are not actual cash.'],
    actual_cash_bank_issues: ['حركات بنك تحتاج مراجعة', 'Bank lines need review', 'افحص كشف البنك والمطابقات؛ قد تتداخل مع السندات المستبعدة فلا تجمعهما.', 'Inspect bank statements and matches; these may overlap excluded vouchers, so do not add them together.'],
    cash_outflow: ['صافي حركة الصندوق سالب', 'Negative cash-box movement', 'راجع مصادر المقبوضات والمدفوعات؛ الحركة السالبة لا تعني خسارة بحد ذاتها.', 'Inspect receipts and payments; negative movement is not necessarily a loss.'],
    negative_cash_box: ['رصيد الصندوق المسجل سالب', 'Negative recorded cash-box balance', 'طابق السجلات مع النقد الفعلي وأرصدة الافتتاح قبل اتخاذ قرار.', 'Reconcile records to physical cash and opening balances before deciding.'],
    stockouts: ['أصناف نافدة', 'Stockouts', 'راجع الطلب والمخزون المتاح ومواعيد التوريد لتجنب فقد المبيعات.', 'Review demand, available inventory and supplier lead times to avoid lost sales.'],
    low_stock: ['مخزون منخفض', 'Low stock', 'راجع نقطة إعادة الطلب والتوريد والأصناف ذات الأولوية.', 'Review reorder levels, supply and priority items.'],
    overdue_orders: ['أوامر تجاوزت موعد التنفيذ', 'Orders past expected date', 'راجع الأوامر المتأخرة وموعد التوريد أو التسليم وأسباب التأخير المثبتة.', 'Inspect overdue orders, receipt or delivery dates and documented causes.'],
    uninvoiced_orders: ['تنفيذ غير مفوتر بالكامل', 'Fulfilled orders not fully billed', 'طابق الكميات المنفذة مع الفواتير وراجع الأوامر قبل إنشاء فاتورة.', 'Reconcile fulfilled quantities to invoices and review orders before creating an invoice.'],
    orders_missing_date: ['مواعيد تنفيذ ناقصة', 'Missing expected dates', 'حدد مواعيد الاستلام أو التسليم لتقييم خطر التأخير.', 'Record receipt or delivery dates before assessing delay risk.'],
    orders_missing_lines: ['بيانات بنود ناقصة', 'Missing order lines', 'راجع الأوامر دون بنود؛ قيمها ليست دليلًا على عدم وجود التزام.', 'Review orders without lines; their values do not prove a commitment is absent.'],
    expired_contracts: ['عقود نشطة منتهية', 'Expired active contracts', 'راجع الإنهاء أو التجديد وموافقاته قبل أي التزام جديد.', 'Review closure or renewal and required approvals before any new commitment.'],
    overdue_contract_obligations: ['التزامات عقود متأخرة', 'Overdue contract obligations', 'راجع الالتزامات المعلقة المتأخرة وحدد المسؤول والإجراء المطلوب.', 'Review overdue pending obligations and identify the responsible owner and next action.'],
    contract_renewal: ['عقود ضمن مهلة التجديد أو منتهية', 'Contracts due for renewal or expired', 'راجع مواعيد الإشعار وشروط التجديد ولا تفترض التمديد التلقائي.', 'Review notice dates and renewal terms; do not assume automatic extension.'],
    overdue_customer_requests: ['طلبات عملاء تأخر الرد عليها', 'Customer requests overdue for response', 'راجع طلبات RFI/RFQ/RFP ومواعيدها مع فريق المبيعات؛ لا ترسل عروضاً تلقائياً.', 'Review inbound request deadlines with the sales team; do not send proposals automatically.'],
    overdue_sales_followup: ['متابعة مبيعات متأخرة', 'Overdue sales follow-up', 'راجع الإجراءات القادمة والفرص المفتوحة.', 'Review next actions for open opportunities.'],
    pipeline_currency_missing: ['عملة فرص قديمة غير موثقة', 'Historical opportunity currency missing', 'استبعد القيم غير الموثقة من المجاميع ولا تفترض عملة اليوم.', 'Exclude unknown-currency values from totals; do not assume today’s currency.'],
    margin_evidence_missing: ['تكلفة أو بنود ناقصة', 'Missing margin evidence', 'راجع بيانات تكلفة البنود ولا تعتبر التكلفة المفقودة صفراً.', 'Review recorded line costs; missing costs are not zero.'],
    expired_tenders: ['مناقصات تجاوزت موعدها', 'Open tenders past deadline', 'راجع إغلاق المناقصات أو تمديدها حسب سياسة المشتريات.', 'Review closing or extending tenders under purchasing policy.'],
};
const scenarioLabels: Record<Scenario['type'], [string, string, string, string]> = {
    collection: ['تحصيل جزء من المتأخرات', 'Recover part of overdue receivables', 'سيولة محتملة إذا تم تحصيل المبلغ فعليًا؛ ليست ربحًا إضافيًا.', 'Potential liquidity if actually collected; not additional profit.'],
    purchase_reduction: ['تخفيض إجمالي فواتير الشراء', 'Reduce purchase invoice totals', 'فرق افتراضي في قيمة الفواتير، وليس وفرًا محاسبيًا مؤكدًا؛ افحص الكميات والجودة والضرائب.', 'Hypothetical difference in invoice totals, not proven accounting savings; check quantities, quality and tax.'],
    invoice_growth: ['زيادة إجمالي فواتير المبيعات', 'Increase sales invoice totals', 'زيادة افتراضية في الفوترة وليس النقد أو الربح؛ افحص التكاليف والخصومات والتحصيل.', 'Hypothetical invoicing increase, not cash or profit; check costs, discounts and collection.'],
};

const notes: Record<string, string> = {
    sales_margin_evidence: 'قيم البنود المرحلة بعد خصم البند وقبل الضريبة حسب العملة؛ يظهر الهامش بعملة الشركة فقط عند توفر تكلفة كل بند وعدم وجود إشعارات دائنة تحتاج معالجة تكلفة. عدم ظهور الهامش لا يعني صفراً، ولا يمثل صافي الربح أو النقد أو الإيراد المحاسبي الكامل.',
    sales_pipeline_activity: 'تواريخ الاستلام والرد والنتائج المسجلة الباقية؛ الفرص القديمة قد لا تحمل تاريخ نتيجة، وإعادة الفتح تمحو تاريخ النتيجة. ليست نسبة تحويل أو سجلاً تاريخياً ثابتاً.',
    sales_pipeline_current: 'فرص مفتوحة ومتابعات وطلبات متأخرة حالياً؛ الردود المتأخرة تشمل المغلقة. القيمة المتوقعة تقدير غير موزون لكل عملة موثقة وليست مبيعات أو نقداً أو ربحاً أو ضماناً للفوز.',
    sales: 'إجمالي الفواتير الصادرة، وليس صافي الإيراد أو الربح أو المقبوضات.',
    purchases: 'إجمالي الفواتير الصادرة، وليس مصروف الفترة أو المدفوعات.',
    sales_overdue: 'الرصيد غير المسدد للفواتير المتأخرة حاليًا، وليس كامل رصيد العميل.',
    purchases_overdue: 'الرصيد غير المسدد للفواتير المتأخرة حاليًا، وليس كامل رصيد المورد.',
    actual_cash_flow: 'نقد مسجل وتسويات/بنك مثبتة حسب تاريخ الإثبات والعملة، كل سند مرة واحدة. الحالة الحالية للأدلة لا تاريخ ثابت. السندات المستبعدة وسطور البنك قد تتداخل؛ لا تجمعها كنقد. ليست قائمة تدفقات مكتملة أو رصيداً أو ربحاً وقد لا تشمل الرواتب والشركاء والمدخرات والحركات المستقلة.',
    cash: 'الصندوق المسجل بعملة الشركة وليس رصيد البنك. حالة الشيكات المعلقة الحالية لا تمثل تاريخ تصفيتها.',
    inventory: 'المخزون المتاح حاليًا بعد طرح المحجوز، وليس مخزونًا تاريخيًا أو تقييمًا ماليًا.',
    production: 'العمليات المرحلة غير المعكوسة؛ عدد العمليات لا يقيس الكفاءة أو الهدر أو الربح.',
    staff: 'أعداد الموظفين حاليًا فقط، دون معلومات فردية أو رواتب أو استنتاجات عن الإنتاجية.',
    procurement: 'عدد المناقصات المنشأة؛ لا يشمل محتويات العروض المغلقة أو تفاصيل الموردين.',
    contracts_current: 'كل العقود النشطة حاليًا بغض النظر عن الفترة؛ يشمل التجديد العقود المنتهية. الالتزامات المتأخرة معلقة ومستحقة قبل اليوم. القيمة الاسمية ليست نقدًا أو رصيد التزام مالي أو إنفاقًا فعليًا.',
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
    const organization=usePage<AppPageProps>().props.workspace.activeOrganization;
    const canHistory=organization?.permissions?.includes('ai.business_advisor.history')??['owner','admin','manager','accountant'].includes(organization?.role??'');
    const [saveReview,setSaveReview]=useState(false);
    const [history,setHistory]=useState<{data:SavedReview[];truncated:boolean}|null>(null);
    const [historyOpen,setHistoryOpen]=useState(false);
    const [historyBusy,setHistoryBusy]=useState(false);
    const [historyError,setHistoryError]=useState('');
    const [firstReview,setFirstReview]=useState('');
    const [secondReview,setSecondReview]=useState('');
    const [compare,setCompare]=useState<[Result,Result]|null>(null);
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
    const textSaved=(id:number)=>t('مراجعة محفوظة','Saved review')+' #'+id+' · ';
    const reset = () => { setEvidence(null); setAnalysis(null); setError(''); setBilling(false); setScenarioIndex(0); };

    async function loadHistory() {
        setHistoryBusy(true);setHistoryError('');setHistory(null);setCompare(null);
        try {const response=await apiRequest<{data:SavedReview[];truncated:boolean}>(endpoint+'/history');setHistory(response);}
        catch(err){setHistoryError(err instanceof Error?err.message:t('تعذر تحميل السجل','Could not load history'));}
        finally{setHistoryBusy(false);}
    }

    async function openReview(id:number) {
        setHistoryBusy(true);setHistoryError('');setEvidence(null);setAnalysis(null);setCompare(null);setScenarioIndex(0);
        try {
            const response=await apiRequest<{data:Result}>(endpoint+'/history/'+id);
            setFrom(response.data.evidence.from);setTo(response.data.evidence.to);setFocus(response.data.evidence.focus);
            setGoal('');setEvidence(response.data.evidence);setAnalysis(response.data);
        }catch(err){setHistoryError(err instanceof Error?err.message:t('تعذر فتح المراجعة','Could not open review'));}
        finally{setHistoryBusy(false);}
    }

    async function compareReviews(){
        if(!firstReview||!secondReview||firstReview===secondReview)return;
        setHistoryBusy(true);setHistoryError('');setCompare(null);
        try{
            const [a,b]=await Promise.all([firstReview,secondReview].map(id=>apiRequest<{data:Result}>(endpoint+'/history/'+id)));
            setCompare([a.data,b.data]);
        }catch(err){setHistoryError(err instanceof Error?err.message:t('تعذرت المقارنة','Could not compare reviews'));}
        finally{setHistoryBusy(false);}
    }

    async function deleteReview(id:number){
        if(!(await requestConfirmation(t('حذف هذه المراجعة المحفوظة؟ سيبقى سجل حدث الحذف دون محتوى التحليل.','Delete this saved review? A deletion audit event will remain without the review content.'))))return;
        setHistoryBusy(true);setHistoryError('');setCompare(null);
        try{
            await apiRequest(endpoint+'/history/'+id,{method:'DELETE'});
            if(analysis?.review_id===id){setAnalysis(null);setEvidence(null);}
            setFirstReview('');setSecondReview('');await loadHistory();
        }catch(err){setHistoryError(err instanceof Error?err.message:t('تعذر حذف المراجعة','Could not delete review'));}
        finally{setHistoryBusy(false);}
    }

    const duration=(e:Evidence)=>Math.round((Date.parse(e.to)-Date.parse(e.from))/86400000)+1;
    const compareRows=compare?compare[0].evidence.blocks.flatMap(block=>{
        const other=compare[1].evidence.blocks.find(b=>b.key===block.key&&b.timing===block.timing);
        if(!other)return [];
        const samePeriod=compare[0].evidence.from===compare[1].evidence.from&&compare[0].evidence.to===compare[1].evidence.to;
        const compatible=block.timing==='period'?duration(compare[0].evidence)===duration(compare[1].evidence):!block.key.endsWith('_order_flow')||samePeriod;
        return block.metrics.flatMap(metric=>{
            const next=other.metrics.find(m=>m.key===metric.key&&m.unit===metric.unit);
            return next?[{block:block.key,key:metric.key,unit:metric.unit,a:metric.current,b:next.current,change:compatible?next.current-metric.current:null}]:[];
        });
    }):[];

    async function review(generate: boolean) {
        if (!valid || loading || historyBusy) return;
        setLoading(generate ? 'analysis' : 'evidence');
        setError('');
        setBilling(false);
        setAnalysis(null);
        setScenarioIndex(0);
        try {
            const period = { from, to, focus };
            if (generate) {
                const response = await apiRequest<{ data: Result }>(endpoint, {
                    method: 'POST', body: JSON.stringify({ ...period, goal, language: ar ? 'ar' : 'en', save_review: canHistory && saveReview }),
                });
                setEvidence(response.data.evidence);
                setAnalysis(response.data);
                if(response.data.review_save_failed)setError(t('تم إنشاء التحليل لكن تعذر حفظه في السجل. لا تعِد التحليل لمجرد الحفظ.','Analysis generated, but saving failed. Do not regenerate just to save it.'));
                if(response.data.review_id){setSaveReview(false);if(historyOpen)await loadHistory();}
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
                    <p className="text-xs text-[var(--ac-text-muted)]">{t('لا تدخل أسماء شخصية أو أسراراً أو أرقام حسابات في السؤال.','Do not enter personal names, secrets or account numbers in your question.')}</p>
                    {canHistory&&<label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={saveReview} disabled={!!loading||historyBusy} onChange={e=>setSaveReview(e.target.checked)} className="mt-1"/><span>{t('حفظ هذه المراجعة المدفوعة في سجلي الشخصي المشفر (اختياري).','Save this paid review in my encrypted personal history (optional).')} <span className="block text-xs text-[var(--ac-text-muted)]">{t('يمكن فتحها لاحقاً فقط عندما تبقى صلاحيات جميع مصادرها متاحة.','Available later only while all source permissions remain authorized.')}</span></span></label>}
                    <div className="flex flex-wrap items-center gap-2">
                        <button type="button" disabled={!valid || !!loading || historyBusy} className={button} onClick={() => review(false)}>{loading === 'evidence' ? <LoaderCircle className="animate-spin" size={17}/> : <BarChart3 size={17}/>} {t('عرض البيانات والمقارنة', 'Preview evidence')}</button>
                        <button type="button" disabled={!valid || !!loading || historyBusy} className={button + ' bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]'} onClick={() => review(true)}>{loading === 'analysis' ? <LoaderCircle className="animate-spin" size={17}/> : <Sparkles size={17}/>} {t('إنشاء تحليل بالذكاء الاصطناعي', 'Generate AI review')}</button>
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
                {canHistory&&<section className={surface+' space-y-3'}>
                    <div className="flex flex-wrap items-center justify-between gap-2"><h2 className="text-lg font-bold">{t('سجل مراجعاتي ومقارنتها','My review history & comparison')}</h2><button className={button} disabled={historyBusy||!!loading} onClick={()=>{if(historyOpen){setHistoryOpen(false);setCompare(null);setHistory(null);}else{setHistoryOpen(true);void loadHistory();}}}>{historyOpen?t('إخفاء السجل','Hide history'):t('فتح السجل مجاناً','Open history (no AI credits)')}</button></div>
                    {historyOpen&&<>
                        <p className="text-xs text-[var(--ac-text-muted)]">{t('المراجعات التي اخترت حفظها بنفسك، دون إعادة تحليل أو استخدام رصيد AI. تُراجع صلاحيات كل مصدر عند الفتح والمقارنة.','Only reviews you explicitly saved, with no new AI analysis or credits. Every source is re-authorized when opened or compared.')}</p>
                        {historyError&&<p role="alert" className="text-sm text-red-500">{historyError}</p>}
                        {historyBusy&&<p className="text-xs">{t('جاري التحميل…','Loading…')}</p>}
                        {history&&!history.data.length&&<p className="text-sm text-[var(--ac-text-muted)]">{t('لا توجد مراجعات محفوظة ومصرح بها.','No authorized saved reviews.')}</p>}
                        {history?.truncated&&<p className="text-xs">{t('يعرض السجل المراجعات المصرح بها ضمن أحدث 100 مراجعة.','Shows authorized reviews among the latest 100 saved.')}</p>}
                        {history&&history.data.length>0&&<><div className="space-y-2">{history.data.map(row=><div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[var(--ac-line)] p-3 text-sm" key={row.id}><div><strong>#{row.id} · {label(row.focus)}</strong><p className="text-xs text-[var(--ac-text-muted)]">{row.period_from} — {row.period_to} · {row.created_at}</p></div><div className="flex gap-2"><button className={button} disabled={historyBusy||!!loading} onClick={()=>void openReview(row.id)}>{t('عرض','Open')}</button><button className={button+' text-red-500'} disabled={historyBusy||!!loading} onClick={()=>void deleteReview(row.id)}>{t('حذف','Delete')}</button></div></div>)}</div>
                        {history.data.length>1&&<div className="grid gap-2 md:grid-cols-3"><label className="text-sm">{t('المراجعة الأولى','First review')}<select className={field} value={firstReview} onChange={e=>{setFirstReview(e.target.value);setCompare(null);}}><option value="">{t('اختر مراجعة','Select review')}</option>{history.data.map(row=><option key={row.id} value={row.id}>#{row.id} · {label(row.focus)} · {row.period_from}–{row.period_to}</option>)}</select></label><label className="text-sm">{t('المراجعة الثانية','Second review')}<select className={field} value={secondReview} onChange={e=>{setSecondReview(e.target.value);setCompare(null);}}><option value="">{t('اختر مراجعة','Select review')}</option>{history.data.map(row=><option key={row.id} value={row.id}>#{row.id} · {label(row.focus)} · {row.period_from}–{row.period_to}</option>)}</select></label><button className={button} disabled={historyBusy||!!loading||!firstReview||!secondReview||firstReview===secondReview} onClick={()=>void compareReviews()}>{t('مقارنة المراجعتين','Compare both reviews')}</button></div>}</>}
                        {compare&&<div className="space-y-3">
                            <p className="text-xs">{t('الأرقام من اللقطتين المحفوظتين. لا تُحسب فروق الفترات متفاوتة الطول أو مجموعات أوامر مختلفة؛ لا تُجمع العملات.','Values come from the saved snapshots. Unequal-length period or different order-cohort deltas are omitted; currencies are not combined.')}</p>
                            <div className="grid gap-3 lg:grid-cols-2">{compare.map((r,i)=><article key={r.review_id??i} className="rounded-lg border border-[var(--ac-line)] p-3"><h3 className="font-semibold">#{r.review_id} · {r.evidence.from} — {r.evidence.to}</h3><p className="text-xs text-[var(--ac-text-muted)]">{t('تاريخ القراءة','Read at')}: {new Date(r.evidence.as_of).toLocaleString(ar?'ar':'en')}</p><div className="mt-2 whitespace-pre-wrap break-words text-sm">{r.analysis}</div></article>)}</div>
                            <h3 className="font-semibold">{t('المؤشرات المشتركة والوحدات المطابقة','Common metrics with matching units')}</h3>
                            {compareRows.length===0?<p className="text-xs">{t('لا مؤشرات مشتركة؛ لا يمكن حساب فروق.','No common metrics; differences are unavailable.')}</p>:<div className="overflow-x-auto"><table className="w-full text-sm"><thead><tr>{[t('المصدر والمؤشر','Source and metric'),t('الوحدة','Unit'),t('الأولى','First'),t('الثانية','Second'),t('الثانية ناقص الأولى','Second minus first')].map(h=><th className="p-2 text-start" key={h}>{h}</th>)}</tr></thead><tbody>{compareRows.map(r=><tr key={[r.block,r.key,r.unit].join('|')} className="border-t border-[var(--ac-line)]"><td className="p-2">{label(r.block)} · {label(r.key)}</td><td className="p-2">{r.unit}</td><td className="p-2">{format(r.a)}</td><td className="p-2">{format(r.b)}</td><td className="p-2">{format(r.change)}</td></tr>)}</tbody></table></div>}
                        </div>}
                    </>}
                </section>}
                {analysis && <section className={surface + ' space-y-4'} aria-live="polite">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-lg font-bold">{t('رؤية المستشار وخطة العمل', 'Advisor insights and action plan')}</h2>
                        <span className="text-xs text-[var(--ac-text-muted)]">{analysis.review_id?textSaved(analysis.review_id):''}{format(analysis.total_tokens)} {t('رمز مستخدم', 'tokens used')}</span>
                    </div>
                    <div className="whitespace-pre-wrap break-words text-sm leading-7">{analysis.analysis}</div>
                    <p className="text-xs text-[var(--ac-text-muted)]">{t('النتائج توصيات تحتاج مراجعة بشرية. تحقق من المصادر أدناه قبل اتخاذ قرار.', 'Recommendations need human review. Check the evidence below before making decisions.')}</p>
                </section>}
                {analysis?.review_id && canHistory && <ActionTracker key={analysis.review_id} ar={ar} reviewId={analysis.review_id} actions={analysis.actions ?? []} onChange={(actions) => setAnalysis(current => current && current.review_id === analysis.review_id ? {...current, actions} : current)}/>}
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


function ActionTracker({ ar, reviewId, actions, onChange }: { ar: boolean; reviewId: number; actions: ReviewAction[]; onChange: (actions: ReviewAction[]) => void }) {
    const t = (arabic: string, english: string) => ar ? arabic : english;
    const [title, setTitle] = useState('');
    const [owner, setOwner] = useState('');
    const [due, setDue] = useState('');
    const [kpi, setKpi] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    async function update(path: string, method: 'POST' | 'PATCH', body: object) {
        setBusy(true);
        setError('');
        try {
            const response = await apiRequest<{data:ReviewAction[]}>(endpoint+'/history/'+reviewId+'/actions'+path, { method, body: JSON.stringify(body) });
            onChange(response.data);
            if(method === 'POST') {setTitle('');setOwner('');setDue('');setKpi('');}
        } catch (err) { setError(err instanceof Error ? err.message : t('تعذر حفظ الإجراء','Could not save action')); }
        finally {setBusy(false);}
    }
    return <section className={surface+' space-y-4'}>
        <div><h2 className="text-lg font-bold">{t('خطة عمل ومتابعة','Action plan and follow-up')}</h2><p className="mt-1 text-xs text-[var(--ac-text-muted)]">{t('حوّل توصية راجعتها إلى إجراء تتابعه يدوياً في هذه المراجعة الشخصية المشفرة. لا يتم تكليف موظف أو تعديل سجلات أو استهلاك رصيد AI.','Turn a reviewed recommendation into a manually tracked action in this encrypted personal review. No staff assignment, data mutation or AI credits.')}</p></div>
        <form className="space-y-3 rounded-xl border border-[var(--ac-line)] p-4" onSubmit={e=>{e.preventDefault();void update('', 'POST', {title, owner_role:owner, due_on:due, kpi});}}>
            <div className="grid gap-3 md:grid-cols-2">
                <label className="text-sm">{t('الإجراء المعتمد يدوياً','Manually approved action')}<input className={field} required maxLength={200} value={title} onChange={e=>setTitle(e.target.value)}/></label>
                <label className="text-sm">{t('الدور المسؤول المقترح','Suggested responsible role')}<input className={field} required maxLength={120} value={owner} onChange={e=>setOwner(e.target.value)}/></label>
                <label className="text-sm">{t('موعد المتابعة','Follow-up due date')}<input className={field} required type="date" value={due} onChange={e=>setDue(e.target.value)}/></label>
                <label className="text-sm">{t('المؤشر والنتيجة المستهدفة','KPI and target result')}<input className={field} required maxLength={400} value={kpi} onChange={e=>setKpi(e.target.value)}/></label>
            </div>
            <button className={button+' bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]'} disabled={busy || !title.trim() || !owner.trim() || !due || !kpi.trim()}>{t('حفظ الإجراء بعد مراجعته','Save reviewed action')}</button>
        </form>
        {error && <p role="alert" className="text-sm text-red-500">{error}</p>}
        {actions.length===0 && <p className="text-sm text-[var(--ac-text-muted)]">{t('لا توجد إجراءات متابعة لهذه المراجعة بعد.','No follow-up actions for this review yet.')}</p>}
        <div className="space-y-3">{actions.map(action=><ActionRow key={action.id} ar={ar} action={action} busy={busy} onSave={(status, progress_note)=>void update('/'+action.id,'PATCH',{status,progress_note})}/>)}</div>
    </section>;
}

function ActionRow({ ar, action, busy, onSave }: { ar: boolean; action: ReviewAction; busy: boolean; onSave:(status: ReviewAction['status'], note:string)=>void }) {
    const t = (arabic: string, english: string) => ar ? arabic : english;
    const [status,setStatus]=useState(action.status);
    const [note,setNote]=useState(action.progress_note??'');
    const overdue = ['planned','in_progress'].includes(action.status) && action.due_on < dateValue(new Date());
    return <form className="space-y-3 rounded-xl border border-[var(--ac-line)] p-4" onSubmit={e=>{e.preventDefault();onSave(status,note);}}>
        <div className="flex flex-wrap items-start justify-between gap-2"><div><h3 className="font-semibold">{action.title}</h3><p className="mt-1 text-xs text-[var(--ac-text-muted)]">{action.owner_role} · {action.due_on}</p></div>{overdue&&<span className="rounded-md bg-amber-500/10 px-2 py-1 text-xs text-amber-600">{t('متأخر','Overdue')}</span>}</div>
        <p className="text-sm"><strong>{t('المؤشر: ','KPI: ')}</strong>{action.kpi}</p>
        <div className="grid gap-2 sm:grid-cols-[160px_1fr]">
            <label className="text-xs">{t('الحالة','Status')}<select className={field} value={status} onChange={e=>setStatus(e.target.value as ReviewAction['status'])}><option value="planned">{t('مخطط','Planned')}</option><option value="in_progress">{t('قيد التنفيذ','In progress')}</option><option value="done">{t('مكتمل','Done')}</option><option value="dismissed">{t('مستبعد','Dismissed')}</option></select></label>
            <label className="text-xs">{t('النتيجة الفعلية أو سبب الاستبعاد','Actual result or reason for dismissal')}<textarea className={field} rows={2} maxLength={1000} value={note} onChange={e=>setNote(e.target.value)} required={status==='done'||status==='dismissed'}/></label>
        </div>
        <button className={button} disabled={busy || (status===action.status && note===(action.progress_note??'')) || ((status==='done'||status==='dismissed')&&!note.trim())}>{t('حفظ المتابعة','Save follow-up')}</button>
    </form>;
}
