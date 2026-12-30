import type { GuideSection } from '../types';
import { b } from './helpers';

export const financeSection: GuideSection = {
    id: 'finance',
    title: b('المالية والنقد', 'Finance & cash'),
    entries: [
        {
            id: 'finance-hub',
            paths: ['/app/finance'],
            href: '/app/finance',
            title: b('وين ألاقي كل شي بالمالية؟', 'Where do I find everything in Finance?'),
            benefit: b('صفحة المالية هي المدخل لكل الفواتير والدفعات والضرائب بمكان واحد.', 'The Finance page is the doorway to all invoices, payments and taxes in one place.'),
            steps: [
                b('افتح "المالية" من القائمة الجانبية.', 'Open "Finance" from the side menu.'),
                b('للمبيعات: "فواتير البيع"، "عروض الأسعار"، "أوامر البيع"، "المرتجعات".', 'For sales: sales invoices, quotations, sales orders, returns.'),
                b('للمشتريات: "فواتير الشراء"، "أوامر الشراء"، "طلبات الشراء".', 'For purchases: purchase invoices, purchase orders, requisitions.'),
                b('للنقد: "المقبوضات"، "المدفوعات"، "صناديق النثريات"، "المطابقة البنكية"، "تقويم التدفق النقدي".', 'For cash: receipts, payments, petty cash boxes, bank reconciliation, cash-flow calendar.'),
                b('للضرائب والالتزامات: "الضرائب والمستحقات" و"فاتورة ضريبة".', 'For taxes and obligations: "Taxes & dues" and "Tax invoice".'),
            ],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'petty',
            paths: ['/app/finance/petty-expenses'],
            href: '/app/finance/petty-expenses',
            title: b('بدي أسجل مصاريف صغيرة يومية (نثريات)', 'I want to record small daily expenses (petty cash)'),
            benefit: b('بتعرف وين راحت المصاريف الصغيرة اللي بتضيع بالعادة.', 'See where the small expenses that usually vanish are going.'),
            steps: [
                b('افتح "النثريات" من "المالية".', 'Open "Petty expenses" from Finance.'),
                b('اضغط "تسجيل نثريات" واختر "تاريخ البنود".', 'Click "Record petty expenses" and pick the date of the items.'),
                b('لكل مصروف اختر "الفئة / البند" (مصروف تشغيلي، خدمات كهرباء وماء، صيانة، شحن وجمارك، إيجار، شراء أصول، أخرى)، واكتب المبلغ و"ملاحظة" (مثلاً: قهوة، مواصلات).', 'For each expense choose the category (operating, utilities, maintenance, shipping and customs, rent, assets, other), type the amount and a note (e.g. coffee, transport).'),
                b('تقدر تسجل عدة بنود مرة وحدة، ثم احفظ. لازم تدخل مبلغ لبند واحد على الأقل.', 'You can record several items at once, then save. You must enter an amount for at least one item.'),
                b('الجدول بيبين "إجمالي المصروف" و"عدد الفئات"، وفيه "تصدير".', 'The table shows total expense and number of categories, and has "Export".'),
            ],
            tips: [b('لتحليل المصاريف حسب البند افتح "المصاريف النثرية" من التقارير.', 'To analyze by item open "Petty expenses" in Reports.')],
            audience: ['shop', 'factory'],
        },
        {
            id: 'bank-reconciliation',
            paths: ['/app/finance/bank-reconciliation'],
            href: '/app/finance/bank-reconciliation',
            title: b('بدي أتأكد إن حركات البنك مطابقة لتسجيلاتي', 'I want to make sure my bank lines match my records'),
            benefit: b('بتكتشف أي مبلغ ناقص أو مكرر قبل ما يصير مشكلة.', 'Catch any missing or duplicate amount before it becomes a problem.'),
            steps: [
                b('افتح "المطابقة البنكية" من "المالية".', 'Open "Bank reconciliation" from Finance.'),
                b('اضغط "استيراد CSV" وارفع كشف البنك.', 'Click "Import CSV" and upload the bank statement.'),
                b('اختر العرض "غير مطابق" لتشوف الأسطر اللي لسا ما انربطت (والتبويبات الثانية: "مطابق" و"متجاهل" و"الكل").', 'Choose the "Unmatched" view to see lines not yet linked (other tabs: Matched, Ignored, All).'),
                b('لو النظام اقترح حركة بيظهر "مطابقة مقترحة": اضغط "مطابقة" إذا صحيحة.', 'If the system suggests a transaction a "Suggested match" appears: click "Match" if it is right.'),
                b('غير هيك اضغط "مطابقة يدوية"، واختر "الحركة المطابقة" (ابحث بخانة "بحث")، ثم أكّد.', 'Otherwise click "Manual match", pick the matching transaction (use the search box), and confirm.'),
                b('سطر ما إله علاقة؟ اضغط "تجاهل". وانتبه لتنبيه "فرق مبلغ" لما المبلغين ما يتطابقوا.', 'A line that is irrelevant? Click "Ignore". Watch the "Amount difference" notice when the two amounts differ.'),
            ],
            audience: ['accountant'],
        },
        {
            id: 'approvals',
            paths: ['/app/finance/approvals'],
            href: '/app/finance/approvals',
            title: b('في عمليات مالية بدها موافقتي', 'Some financial actions need my approval'),
            benefit: b('ما بتمر عملية كبيرة بدون ما حدا مسؤول يوافق عليها.', 'No big action goes through without someone in charge approving it.'),
            steps: [
                b('افتح "مركز الموافقات" من "المالية" (أو من بطاقة "موافقات معلقة" بالرئيسية).', 'Open "Approvals center" from Finance (or the "Pending approvals" card on the home page).'),
                b('اختر العرض: "بانتظار القرار" أو "تمت الموافقة" أو "مرفوض" أو "الكل".', 'Choose a view: Awaiting decision, Approved, Rejected, or All.'),
                b('كل طلب بيبين نوعه (فاتورة بيع أو شراء، سند دفع أو قبض)، والمبلغ، والطرف، والتاريخ، ومين طلبه.', 'Each request shows its type (sales or purchase invoice, payment or receipt), amount, party, date and who requested it.'),
                b('راجع التفاصيل واتخذ قرارك: موافقة أو رفض.', 'Review the details and decide: approve or reject.'),
            ],
            tips: [b('الطلبات بتجي لما يكون مبلغ الفاتورة كبير، أو الخصم كبير، أو الدفعة تحتاج موافقة. الحدود بتتغير من "إعدادات الموافقات (الحدود)".', 'Requests come when an invoice amount is large, a discount is large, or a payment needs approval. Change the limits in "Approval settings (limits)".')],
            audience: ['accountant', 'shop', 'factory'],
        },
        {
            id: 'taxes-budgets',
            paths: ['/app/finance/taxes'],
            href: '/app/finance/taxes',
            title: b('كيف أتابع الضرائب والمستحقات؟', 'How do I track taxes and obligations?'),
            benefit: b('راجع ما استحقّ وما بقي عليك دفعه.', 'Check outstanding obligations and amounts due.'),
            steps: [
                b('"الضرائب والمستحقات الحكومية": اضغط "إضافة قاعدة ضريبة"، واكتب "اسم القاعدة" و"نوع الضريبة" (ضريبة مبيعات، استقطاع، رواتب، شركات، جمارك...) و"النسبة %" و"تطبق على" (البيع والشراء / البيع / الشراء)، ثم "حفظ القاعدة".', '"Taxes & government dues": click "Add tax rule", type the rule name, tax type (sales, withholding, payroll, corporate, customs...), the rate % and what it applies to (sales and purchases / sales / purchases), then "Save rule".'),
                b('لتسجيل رسم أو التزام للدولة اضغط "إضافة مستحق حكومي"، وبتتابع "مستحقات مفتوحة" و"إجمالي المتبقي".', 'To record a fee or obligation to the state click "Add government due", and follow "Open dues" and "Total remaining".'),
            ],
            audience: ['accountant', 'shop', 'factory'],
        },
    ],
};
