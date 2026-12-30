import { Link } from '@inertiajs/react';
import {
    AlertTriangle,
    Banknote,
    CalendarDays,
    ChartColumn,
    ClipboardCheck,
    ClipboardList,
    FilePlus2,
    FileSpreadsheet,
    HandCoins,
    Landmark,
    ReceiptText,
    Scale,
    ShoppingCart,
    WalletCards,
} from 'lucide-react';
import { FPanel, FinanceHeader } from './shared';
import type { FinanceLookups } from './types';

type HubCard = {
    title: string;
    description: string;
    href: string;
    icon: typeof ReceiptText;
    visible: boolean;
};

export function FinanceHub({
    lookups,
    ar,
}: {
    lookups: FinanceLookups;
    ar: boolean;
}) {
    const text = (arabic: string, english: string): string =>
        ar ? arabic : english;

    const cards: HubCard[] = [
        {
            title: text('المدفوعات المتكررة', 'Recurring payments'),
            description: text('راجع مواعيد الاستحقاق وسجّل الدفعات المنفّذة.', 'Review due dates and record completed payments.'),
            href: '/app/payments/recurring',
            icon: CalendarDays,
            visible: lookups.permissions.recurring_payments_view,
        },
        {
            title: text('الأرشيف المالي', 'Finance archive'),
            description: text('راجع الفواتير والسندات والقيود الملغاة قبل أي حذف نهائي.', 'Review cancelled invoices, payments and adjustments before permanent deletion.'),
            href: '/app/finance/archive',
            icon: ClipboardList,
            visible: lookups.permissions.sales_view || lookups.permissions.purchases_view || lookups.permissions.cash_view,
        },
        {
            title: text('النثريات', 'Petty expenses'),
            description: text('سجّل المصاريف اليومية الصغيرة وراجع السندات المدفوعة.', 'Record small daily expenses and review payments.'),
            href: '/app/finance/petty-expenses',
            icon: Banknote,
            visible: lookups.permissions.cash_view,
        },
        { title: text('الشيكات الراجعة', 'Returned cheques'), description: text('سجل رجوع الشيك من السند الأصلي وأعد احتساب الذمم والصندوق.', 'Record a returned cheque from the original movement and recalculate balances.'), href: '/app/finance/returned-cheques', icon: AlertTriangle, visible: lookups.permissions.cash_view },
        { title: text('الجمعيات المالية', 'Savings groups'), description: text('الأقساط المدفوعة والاستلام وربط الصندوق.', 'Actual contributions, payouts and cash box.'), href: '/app/finance/savings-groups', icon: HandCoins, visible: lookups.permissions.cash_view },
        {
            title: text('الشركاء والأرباح', 'Partners & profits'),
            description: text('رأس المال وتوزيع الأرباح والمسحوبات وكشف حساب كل شريك.', 'Capital, approved distributions, drawings and partner statements.'),
            href: '/app/finance/partners',
            icon: HandCoins,
            visible: lookups.permissions.cash_view,
        },
        {
            title: text('فواتير البيع', 'Sales invoices'),
            description: text(
                'إنشاء ومتابعة فواتير العملاء والتحصيلات المرتبطة بها.',
                'Create and follow customer invoices and their collections.',
            ),
            href: '/app/invoices',
            icon: ReceiptText,
            visible: lookups.permissions.sales_view,
        },
        {
            title: text('فواتير الشراء', 'Purchase invoices'),
            description: text(
                'مشتريات الموردين والأسعار المؤقتة والتعديلات الموثقة.',
                'Supplier purchases, provisional prices and traceable corrections.',
            ),
            href: '/app/invoices/purchases',
            icon: ShoppingCart,
            visible: lookups.permissions.purchases_view,
        },
        {
            title: text('المقبوضات', 'Receipts'),
            description: text(
                'تحصيل فواتير، دفعات مقدمة، أرصدة عملاء وشيكات.',
                'Invoice collections, advances, customer credits and checks.',
            ),
            href: '/app/receipts',
            icon: HandCoins,
            visible: lookups.permissions.cash_view,
        },
        {
            title: text('المدفوعات', 'Payments'),
            description: text(
                'سداد الموردين والمصاريف والتحويلات والشيكات، ومن داخلها المدفوعات المتكررة.',
                'Supplier settlements, expenses, transfers, checks, and recurring payments inside the same area.',
            ),
            href: '/app/payments',
            icon: Banknote,
            visible: lookups.permissions.cash_view,
        },
        {
            title: text('الإدخال السريع', 'Quick entry'),
            description: text(
                'فواتير ودفعات ونثريات وإنتاج وموظفين في جدول واحد، مع معرفة أين وصلت في كل نوع.',
                'Invoices, payments, petty expenses, production and staff in one table, with where you stopped for each type.',
            ),
            href: '/app/quick-entry',
            icon: FilePlus2,
            visible: lookups.permissions.sales_manage
                || lookups.permissions.purchases_manage
                || lookups.permissions.cash_receive
                || lookups.permissions.cash_pay,
        },
        {
            title: text('مقاصة العميل والمورد', 'Customer-supplier offsets'),
            description: text(
                'سوِّ فواتير البيع والشراء لنفس الطرف وراجع سجل المقاصات دون حركة نقدية.',
                'Settle sales invoices against purchase invoices of the same party with no cash movement.',
            ),
            href: '/app/finance/offsets',
            icon: Scale,
            visible: lookups.permissions.sales_manage
                && lookups.permissions.purchases_manage,
        },
        {
            title: text('دفعات غير مخصصة', 'Unallocated payments'),
            description: text(
                'دفعات دخلت أو خرجت وبقي منها مبلغ غير مربوط بفاتورة.',
                'Posted receipts or payments with an amount still not allocated to an invoice.',
            ),
            href: '/app/finance/unallocated',
            icon: WalletCards,
            visible: lookups.permissions.cash_view,
        },
        {
            title: text('لوحة التحصيل', 'Collections dashboard'),
            description: text(
                'العملاء المتأخرون ومن يجب التواصل معه اليوم وقيمة التحصيل المتوقعة.',
                'Overdue customers, today\'s collection calls and expected cash recovery.',
            ),
            href: '/app/finance/collections',
            icon: HandCoins,
            visible: lookups.permissions.sales_view,
        },
        {
            title: text('أعمار الذمم المدينة', 'A/R aging'),
            description: text(
                'أرصدة العملاء حسب 0–30 و31–60 و61–90 وأكثر من 90 يوماً.',
                'Customer receivables grouped into standard aging buckets.',
            ),
            href: '/app/reports/ar-aging',
            icon: ReceiptText,
            visible: lookups.permissions.sales_view,
        },
        {
            title: text('أعمار الذمم الدائنة', 'A/P aging'),
            description: text(
                'مستحقات الموردين حسب عمر الاستحقاق.',
                'Supplier payables grouped by aging bucket.',
            ),
            href: '/app/reports/ap-aging',
            icon: ShoppingCart,
            visible: lookups.permissions.purchases_view,
        },
        {
            title: text('عروض الأسعار', 'Quotations'),
            description: text(
                'عرض سعر مستقل يتحول إلى فاتورة بيع بدون إعادة الإدخال.',
                'Create quotations and convert accepted ones into sales invoice drafts.',
            ),
            href: '/app/sales/quotations',
            icon: FileSpreadsheet,
            visible: lookups.permissions.sales_view,
        },
        {
            title: text('الفاتورة المبدئية', 'Proforma invoices'),
            description: text(
                'مستند مبدئي لا يؤثر محاسبياً حتى يتم تحويله إلى فاتورة.',
                'Non-accounting proforma documents that convert into sales invoices.',
            ),
            href: '/app/sales/proforma',
            icon: ReceiptText,
            visible: lookups.permissions.sales_view,
        },
        {
            title: text('أوامر البيع', 'Sales orders'),
            description: text(
                'تتبع الطلب والتسليم الجزئي والكميات المؤجلة ثم الفوترة.',
                'Track ordered, delivered, backordered and invoiced quantities.',
            ),
            href: '/app/sales/orders',
            icon: ClipboardList,
            visible: lookups.permissions.sales_view,
        },
        {
            title: text('المناقصات وطلبات العروض', 'Tenders & RFx'),
            description: text('اطلب عروض الموردين وقارنها واختر العرض الفائز.', 'Request, compare and award supplier proposals.'),
            href: '/app/purchases/tenders',
            icon: ClipboardList,
            visible: lookups.permissions.purchases_view,
        },
        {
            title: text('أوامر الشراء', 'Purchase orders'),
            description: text(
                'تتبع ما تم طلبه من المورد وما استلم وما تمت فوترته.',
                'Track ordered, received and invoiced supplier quantities.',
            ),
            href: '/app/purchases/orders',
            icon: ShoppingCart,
            visible: lookups.permissions.purchases_view,
        },
        {
            title: text('الطلبات المؤجلة', 'Backorders'),
            description: text(
                'الكميات التي طلبها العملاء ولم يتم تسليمها بعد.',
                'Customer order quantities that are still waiting for delivery.',
            ),
            href: '/app/sales/backorders',
            icon: AlertTriangle,
            visible: lookups.permissions.sales_view,
        },
        {
            title: text('المرتجعات وردّ الدفعات', 'Returns & refunds'),
            description: text(
                'أرجع البضاعة من الفاتورة وسجّل المبلغ الذي رددته أو استرددته من السند الأصلي.',
                'Return items against their invoice and record refunds against the original payment.',
            ),
            href: '/app/returns',
            icon: ClipboardCheck,
            visible: lookups.permissions.sales_view
                || lookups.permissions.purchases_view,
        },
        {
            title: text('نقل البيانات القديمة', 'Import legacy data'),
            description: text(
                'نزّل نموذج Excel وانقل فواتير البيع والشراء والدفعات والمصاريف من النظام القديم.',
                'Download an Excel template and move legacy invoices, payments and expenses into AccoNova.',
            ),
            href: '/app/finance/import',
            icon: FileSpreadsheet,
            visible: lookups.permissions.sales_manage
                || lookups.permissions.purchases_manage
                || lookups.permissions.cash_view,
        },
        {
            title: text('مركز الموافقات', 'Approval center'),
            description: text(
                'مراجعة الفواتير عالية القيمة والخصومات الكبيرة والمدفوعات التي تحتاج قراراً.',
                'Review high-value invoices, large discounts and payments that require a decision.',
            ),
            href: '/app/finance/approvals',
            icon: ClipboardCheck,
            visible: lookups.permissions.approvals_review
                || lookups.permissions.sales_view
                || lookups.permissions.purchases_view
                || lookups.permissions.cash_view,
        },
        {
            title: text('طلبات الشراء', 'Purchase requisitions'),
            description: text(
                'طلب مادة ثم موافقتها وتحويل الطلب المعتمد إلى مسودة فاتورة شراء.',
                'Request an item, approve it, then convert the approved request into a purchase invoice draft.',
            ),
            href: '/app/purchases/requisitions',
            icon: ClipboardList,
            visible: lookups.permissions.purchases_view,
        },
        {
            title: text('المطابقة البنكية', 'Bank reconciliation'),
            description: text(
                'استيراد كشف البنك ومطابقة الحركات مع المقبوضات والمدفوعات المسجلة.',
                'Import bank statement lines and reconcile them with posted receipts and payments.',
            ),
            href: '/app/finance/bank-reconciliation',
            icon: Scale,
            visible: lookups.permissions.cash_view,
        },
        {
            title: text('تقويم التدفق النقدي', 'Cashflow calendar'),
            description: text(
                'المبالغ المتوقع دخولها وخروجها يومياً حسب تواريخ الاستحقاق.',
                'Expected daily inflows and outflows based on due dates.',
            ),
            href: '/app/finance/cashflow',
            icon: CalendarDays,
            visible: lookups.permissions.sales_view
                || lookups.permissions.purchases_view
                || lookups.permissions.cash_view,
        },
        {
            title: text('مركز الحالات الشاذة', 'Anomaly center'),
            description: text(
                'إشارات الأسعار والفواتير والدفعات والأرصدة التي تحتاج مراجعة.',
                'Pricing, invoice, payment and balance signals that need review.',
            ),
            href: '/app/finance/anomalies',
            icon: AlertTriangle,
            visible: lookups.permissions.sales_view
                || lookups.permissions.purchases_view
                || lookups.permissions.cash_view,
        },
        {
            title: text('تكلفة الاستيراد والتوريد', 'Landed cost'),
            description: text(
                'توزيع الشحن والجمارك والتأمين ومصاريف التوريد على بنود فاتورة الشراء.',
                'Allocate freight, customs, insurance and import costs across purchase invoice lines.',
            ),
            href: '/app/purchases/landed-costs',
            icon: ShoppingCart,
            visible: lookups.permissions.purchases_view,
        },
        {
            title: text('سجل أسعار الصرف', 'Exchange rate history'),
            description: text(
                'راجع سعر الصرف المستخدم في كل فاتورة ومتى تغيّر ومن قام بالتعديل.',
                'Review the exchange rate used by each invoice, when it changed and who changed it.',
            ),
            href: '/app/finance/exchange-rates',
            icon: Scale,
            visible: lookups.permissions.sales_view
                || lookups.permissions.purchases_view,
        },
        {
            title: text('الميزانية مقابل الفعلي', 'Budget vs actual'),
            description: text(
                'ميزانية شهرية للأقسام ومقارنتها بالمصروف الفعلي.',
                'Monthly department budgets compared with actual posted spending.',
            ),
            href: '/app/finance/budgets',
            icon: ChartColumn,
            visible: lookups.permissions.cash_view,
        },
        {
            title: text('سقوف صرف الأقسام', 'Department spending limits'),
            description: text(
                'ضع سقفاً شهرياً للقسم وامنع ترحيل دفعة تتجاوز السقف.',
                'Set monthly department caps and block payments that would exceed them.',
            ),
            href: '/app/departments/spending-limits',
            icon: AlertTriangle,
            visible: lookups.permissions.cash_view,
        },
        {
            title: text('مطالبات المصاريف', 'Expense claims'),
            description: text(
                'راجع مطالبات تعويض الموظفين واعتمادها ومتابعة دفعها.',
                'Review employee reimbursements, approvals and payout references.',
            ),
            href: '/app/staff/expense-claims',
            icon: ClipboardCheck,
            visible: lookups.permissions.cash_view,
        },
        {
            title: text('صناديق النثريات', 'Petty cash'),
            description: text(
                'صندوق مستقل بسقف ورصيد وحركات صرف وإيداع.',
                'Independent petty cash funds with caps, balances and controlled transactions.',
            ),
            href: '/app/finance/petty-cash',
            icon: WalletCards,
            visible: lookups.permissions.cash_view,
        },
        {
            title: text('المصاريف المتكررة', 'Recurring expenses'),
            description: text(
                'إيجار وإنترنت واشتراكات ومصاريف دورية مع الاستحقاق القادم.',
                'Rent, subscriptions and recurring costs with next due dates.',
            ),
            href: '/app/finance/recurring-expenses',
            icon: CalendarDays,
            visible: lookups.permissions.cash_view,
        },
        {
            title: text('شهادات الإرسال', 'Dispatch certificates'),
            description: text(
                'بون تسليم برقم تسلسلي: اسم الزبون والمنتج والكمية والوحدة بلا أسعار.',
                'A numbered delivery slip: customer, product, quantity and unit, no prices.',
            ),
            href: '/app/finance/dispatch-certificates',
            icon: ClipboardList,
            visible: lookups.permissions.sales_view,
        },
        {
            title: text('فاتورة ضريبة', 'Tax invoice'),
            description: text(
                'نسخة للطباعة بالعدد والمنتج والوحدة والسعر والمجموع بالحرف، تبقى محفوظة وتُعدَّل وتُطبع بأي وقت.',
                'A print copy with quantity, product, unit, price and total in words, saved to edit and reprint any time.',
            ),
            href: '/app/finance/tax-invoice-prints',
            icon: ClipboardList,
            visible: lookups.permissions.sales_view,
        },
        {
            title: text('الضرائب والمستحقات', 'Taxes & obligations'),
            description: text(
                'القواعد الضريبية والمستحقات الحكومية ومتابعة السداد.',
                'Tax rules, government obligations and settlement tracking.',
            ),
            href: '/app/finance/taxes',
            icon: Landmark,
            visible: lookups.permissions.taxes_view,
        },
    ];

    return (
        <div className="space-y-4">
            <FinanceHeader
                title={text('المالية', 'Finance')}
                subtitle={text(
                    'الفواتير والمقبوضات والمدفوعات والضرائب في مساحة مالية واحدة بدل تشتيتها في القائمة الرئيسية.',
                    'Invoices, receipts, payments and taxes in one finance workspace instead of separate primary navigation items.',
                )}
            />

            <FPanel
                title={text('الحركة المالية', 'Financial activity')}
                icon={WalletCards}
            >
                <div className="grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-3">
                    {cards
                        .filter((card) => card.visible)
                        .map((card) => {
                            const Icon = card.icon;

                            return (
                                <Link
                                    key={card.href}
                                    href={card.href}
                                    className="group rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5 transition hover:-translate-y-0.5 hover:border-[var(--ac-line-strong)] hover:bg-[var(--ac-surface-soft)] hover:shadow-[var(--ac-shadow-soft)]"
                                >
                                    <div className="flex items-start gap-4">
                                        <div className="flex size-11 shrink-0 items-center justify-center rounded-[14px] bg-[var(--ac-accent-soft)] text-[var(--ac-accent)] transition group-hover:bg-[var(--ac-accent-solid)] group-hover:text-[var(--ac-accent-solid-text)]">
                                            <Icon size={20} />
                                        </div>

                                        <div className="min-w-0">
                                            <h3 className="font-bold text-[var(--ac-text)]">
                                                {card.title}
                                            </h3>

                                            <p className="mt-2 text-xs leading-6 text-[var(--ac-text-muted)]">
                                                {card.description}
                                            </p>
                                        </div>
                                    </div>
                                </Link>
                            );
                        })}
                </div>
            </FPanel>
        </div>
    );
}
