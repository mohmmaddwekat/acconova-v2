import type { Bilingual, GuideEntry } from '../types';
import { b } from './helpers';

// Exact page guides complement the existing tutorials. Detail links open the parent list.
function page(input: string | string[], title: Bilingual, benefit: Bilingual, ...steps: Bilingual[]): GuideEntry {
    const paths = typeof input === 'string' ? [input] : input;
    const path = paths[0];
    const parent = path.split('/{')[0];
    const href =
        parent === 'invoices/sales'
            ? 'invoices'
            : parent === 'people'
              ? 'team-space'
              : parent === 'marketplace/open'
                ? 'marketplace'
                : parent === 'billing/invoices'
                  ? 'billing'
                  : parent.startsWith('reports/') && path.includes('{')
                    ? 'reports'
                    : parent;
    return {
        id: 'page-' + path.replace(/[{}]/g, '').replaceAll('/', '-'),
        paths: paths.map((value) => '/app/' + value + '$'),
        href: '/app/' + href,
        title,
        benefit,
        steps,
    };
}

export const pagesBySection: Record<string, GuideEntry[]> = {
    finance: [
        page(
            'finance/offsets',
            b('كيف أسدّد بالمقاصة وأراجع سجلّها؟', 'How do I offset invoices and check the history?'),
            b(
                'إذا كنت تبيع للطرف وتشتري منه، تسدّد المقاصة جزءاً متساوياً من الجهتين دون حركة صندوق أو تغيير الصافي.',
                'Offsets settle equal amounts of sales and purchases for the same party without changing cash or net debt.',
            ),
            b(
                'راجع سجل المقاصات أولاً. ابحث باسم الطرف أو رقم الفاتورة وافتح السطر لرؤية فواتير البيع والشراء، فقد تمت المقاصة تلقائياً.',
                'Search history by name or invoice first. Expand the row to check both sides for an automatic offset.',
            ),
            b(
                'لعملية جديدة اختر معاينة أمام الطرف والعملة المطلوبة. اترك المبلغ فارغاً لتسوية المتاح أو اكتب مبلغاً جزئياً وحدّث المعاينة.',
                'Preview a party and currency. Leave the amount blank for the full available balance or enter a smaller amount and refresh.',
            ),
            b(
                'قارن الأرقام ثم نفّذ مرة واحدة. إذا كان عليك ٥٠٠٠ وبعته بضاعة بقيمة ٢٠٠٠، يبقى عليك ٣٠٠٠. لا تسجّل دفعة نقدية للمقاصة.',
                'Check the invoices before posting once. If you owe 5,000 and sell the supplier 2,000, you still owe 3,000. Do not record a cash payment.',
            ),
        ),
        page(
            'finance/unallocated',
            b('كيف أوزّع دفعة موجودة؟', 'How do I allocate an existing payment?'),
            b('اربط السند بالفواتير المفتوحة لنفس الطرف.', 'Connect an existing receipt or payment to the correct invoices.'),
            b(
                'اختر المقبوضات أو المدفوعات وحدّد السند وتحقّق من الرصيد غير الموزّع.',
                'Choose receipts or payments and check the unallocated balance of the selected entry.',
            ),
            b(
                'راجع الفواتير والمبالغ المقترحة قبل تطبيق التوزيع. لا تنشئ سنداً جديداً.',
                'Review proposed invoice amounts before applying. Do not create another payment.',
            ),
        ),
        page(
            'finance/archive',
            b('ماذا أجد بالأرشيف المالي؟', 'What is in the finance archive?'),
            b('راجع المستندات الملغاة لمعرفة أصل الحركة.', 'Trace cancelled documents to their source.'),
            b(
                'ابحث عن رقم المستند وراجع الطرف والتاريخ والمبلغ.',
                'Find the document number and check party, date and amount.',
            ),
            b(
                'افتح السجل للمراجعة. تجنّب الحذف النهائي إذا كنت قد تحتاج المرجع لاحقاً.',
                'Open the record. Avoid permanent deletion if you may need the reference later.',
            ),
        ),
        page(
            'finance/returned-cheques',
            b('كيف أسجّل شيكاً راجعاً؟', 'How do I record a returned cheque?'),
            b('اربط الرجوع بالسند الأصلي لتتبّع أثره على الأطراف.', 'Link a bounced cheque to the original movement.'),
            b(
                'طابق رقم الشيك ومبلغه مع السند واختر تاريخ الرجوع وسببه.',
                'Match the cheque number and amount to the payment and enter the return date and reason.',
            ),
            b(
                'تحقّق ممن استلم الشيك إذا تم تحويله، ثم راجع كشوف الأطراف بعد التسجيل.',
                'Check the recipient if the cheque was passed on. Verify the affected statements afterwards.',
            ),
        ),
        page(
            'finance/partners',
            b('كيف أتابع حساب الشريك؟', 'How do I track a partner?'),
            b('افصل رأس المال والأرباح عن المسحوبات.', 'Distinguish capital, profit and drawings.'),
            b(
                'اختر الشريك وراجع نسبته ورصيده والفترة المعروضة.',
                'Select the partner and check the share, balance and period.',
            ),
            b(
                'حدّد نوع الحركة وتاريخها ومبلغها ثم راجع كشف الشريك. ميّز توزيع الربح عن صرفه فعلياً.',
                'Choose the transaction, date and amount. Check the statement and distinguish a profit allocation from its payout.',
            ),
        ),
        page(
            'finance/savings-groups',
            b('كيف أسجّل قسط الجمعية؟', 'How do I record a savings contribution?'),
            b('تابع المدفوعات ومبلغ الاستلام لكل جمعية.', 'Track contributions and payouts separately for each group.'),
            b('اختر الجمعية وتحقّق من قيمة القسط والمدة.', 'Choose a group and verify its installment and term.'),
            b(
                'سجّل القسط المدفوع أو المبلغ المستلم بتاريخه الفعلي، ثم راجع الصندوق قبل إدخال سند آخر.',
                'Record the actual contribution or payout date and check the cash box before adding another entry.',
            ),
        ),
        page(
            'finance/petty-cash',
            b('كيف أتابع صندوق نثريات؟', 'How do I manage a petty cash fund?'),
            b('لكل صندوق مسؤول وسقف ورصيد.', 'Each fund has its own custodian, cap and balance.'),
            b('حدّد الصندوق وراجع المسؤول والرصيد المتوفر.', 'Select the fund and check its custodian and balance.'),
            b(
                'ميّز الإيداع عن الصرف وأدخل المبلغ والسبب وطابق الرصيد مع النقد الموجود.',
                'Choose deposit or expense, record amount and reason and reconcile with cash on hand.',
            ),
        ),
        page(
            'finance/cashflow',
            b('متى أتوقع قبض أو دفع مبالغ؟', 'When is cash expected?'),
            b(
                'التقويم يوضح الاستحقاقات، وقد تختلف عن النقد المتوفر اليوم.',
                'The calendar shows expected movements that may differ from available cash.',
            ),
            b('حدّد الفترة وحدّد الأيام ذات المدفوعات الكبيرة.', 'Choose the period and locate large outflows.'),
            b(
                'قارن المقبوضات المتوقعة بالمدفوعات وراجع المستند قبل الاعتماد على موعد التحصيل.',
                'Compare expected receipts with obligations and check due dates against the source.',
            ),
        ),
        page(
            'finance/collections',
            b('بمين أبدأ التحصيل؟', 'Who should I follow up with?'),
            b('رتّب المتابعة حسب المبلغ وتأخّر السداد.', 'Prioritize collections by overdue amount and age.'),
            b(
                'راجع العميل والفواتير المستحقة وأي وعد بالدفع.',
                'Review the customer, outstanding invoices and any promise to pay.',
            ),
            b(
                'افتح كشفه للتأكد من آخر قبض قبل التواصل معه.',
                'Check the latest receipt on the statement before contacting them.',
            ),
        ),
        page(
            'finance/anomalies',
            b('كيف أراجع تنبيهات المالية؟', 'How do I review finance alerts?'),
            b('التنبيه يستدعي المراجعة وقد تكون الحركة صحيحة.', 'An alert flags a possible issue for review.'),
            b(
                'اقرأ سبب التنبيه وقارن التاريخ والمبلغ والطرف بالسند.',
                'Read the reason and compare date, amount and party with the original.',
            ),
            b('تحقّق من المرجع قبل تصحيح أي حركة متشابهة.', 'Verify the reference before correcting a possible duplicate.'),
        ),
        page(
            'finance/exchange-rates',
            b('أي سعر صرف استُخدم؟', 'Which exchange rate was used?'),
            b('راجع سعر العملة المرتبط بالمستند.', 'Trace the rate used on a document.'),
            b('طابق العملة ورقم الفاتورة وتاريخها.', 'Match the currency, invoice and issue date.'),
            b(
                'قارن سعر التسجيل بالعملة الأساسية عند تفسير اختلاف المبلغ.',
                'Check the recorded rate against the base currency when reconciling amounts.',
            ),
        ),
        page(
            'finance/budgets',
            b('كيف أقارن الميزانية بالمصروف؟', 'How do I check my budget?'),
            b('تظهر الميزانية الشهرية مقابل الإنفاق المرحّل.', 'Compare monthly budgets with posted spending.'),
            b(
                'حدّد القسم والشهر وحدّث المبلغ المخطط إذا كنت مخولاً.',
                'Choose the department and month. Set the planned amount if authorized.',
            ),
            b(
                'قارن الفعلي بالمخطط وراجع الدفعات إذا ظهر تجاوز.',
                'Compare actuals with the plan and check payments for any overrun.',
            ),
        ),
        page(
            'finance/recurring-expenses',
            b('كيف أتابع التزاماً دورياً؟', 'How do I track a recurring expense?'),
            b('تابع الاستحقاق القادم للإيجار والاشتراكات.', 'Track the next rent or subscription due date.'),
            b(
                'أدخل اسم الالتزام وقيمته ودوريته وموعده التالي.',
                'Enter the expense name, amount, frequency and next due date.',
            ),
            b(
                'عند السداد راجع السند الفعلي لتفادي تكرار الصرف.',
                'Check the actual payment before recording any additional outflow.',
            ),
        ),
        page(
            'payments/recurring',
            b('كيف أسجّل دفعة متكررة؟', 'How do I track a payment plan?'),
            b('تفرّق الخطة بين موعد الاستحقاق وتاريخ الدفع الفعلي.', 'A plan distinguishes due dates from actual payments.'),
            b(
                'أدخل الاتجاه والمبلغ والتكرار وأول موعد مستحق.',
                'Choose incoming or outgoing, the amount, frequency and first due date.',
            ),
            b(
                'عند الدفع اختر الخطة وسجّل المبلغ والتاريخ الفعليين. راجع السجل والموعد التالي.',
                'When paid, record the actual date and amount against the plan. Check its history and next date.',
            ),
        ),
        page(
            'finance/import',
            b('كيف أنقل الفواتير والسندات من Excel؟', 'How do I import finance data?'),
            b('راجع البيانات قبل إضافتها إلى حساباتك.', 'Check records before importing into the ledger.'),
            b(
                'نزّل نموذج النوع المناسب وحافظ على أسماء الأعمدة وتحقق من التواريخ والعملات.',
                'Download the matching template. Keep the headers and verify dates and currencies.',
            ),
            b(
                'ارفع الملف وافحص المعاينة والأخطاء والتكرار. لا تؤكد الاستيراد قبل مطابقة الإجمالي.',
                'Upload and review the preview, errors and duplicates. Check the total before confirming.',
            ),
        ),
        page(
            'finance/dispatch-certificates',
            b('كيف أطبع شهادة إرسال؟', 'How do I print a dispatch certificate?'),
            b('حضّر مستنداً يرافق البضاعة عند التسليم.', 'Prepare a document to accompany a delivery.'),
            b(
                'اختر فاتورة بيع أو أدخل بيانات الشهادة يدوياً.',
                'Select a sales invoice or enter the certificate details manually.',
            ),
            b(
                'طابق المستلم والكميات ثم احفظ واطبع الشهادة المطلوبة.',
                'Verify the recipient and quantities before saving and printing.',
            ),
        ),
        page(
            'finance/tax-invoice-prints',
            b('كيف أجهّز فاتورة ضريبية للطباعة؟', 'How do I prepare a tax invoice for print?'),
            b('راجع نسخة الطباعة قبل تسليمها.', 'Check the print copy before handing it over.'),
            b(
                'اختر فاتورة البيع لتعبئة النموذج أو أدخل التفاصيل.',
                'Choose a sale to populate the form or enter details manually.',
            ),
            b(
                'راجع بيانات الطرف والضريبة والإجمالي ثم احفظ واطبع النسخة المطلوبة.',
                'Review the party, tax and total, then save and print the correct copy.',
            ),
        ),
    ],
    parties: [
        page(
            'parties/{party}',
            b('ماذا أراجع بملف الطرف؟', 'What can I see on a party profile?'),
            b('تظهر أرصدة العميل والمورد وآخر الحركات.', 'Review both balances and recent activity.'),
            b(
                'طابق اسم الطرف ودوره واختر كشف الحساب لقراءة الصافي.',
                'Check the name and roles, then open the statement to read the net balance.',
            ),
            b(
                'انتقل إلى الفواتير أو الدفعات أو الأعمار لتتبع سبب الرصيد.',
                'Trace the balance through invoices, payments or aging.',
            ),
        ),
        page(
            'parties/{party}/statement',
            b('كيف أقرأ كشف الحساب وأطبعه؟', 'How do I read and print a statement?'),
            b(
                'اعرف مَن عليه المبلغ بعد جمع فواتير البيع والشراء والدفعات.',
                'See who owes whom after sales, purchases and payments.',
            ),
            b(
                'حدّد الفترة واختر الكل / الصافي للطرف الذي تبيع له وتشتري منه. راجع الرصيد المدور ثم الرصيد النهائي.',
                'Choose dates and All / Net for a dual-role party. Check the opening and closing balances.',
            ),
            b(
                'كشف العميل يخفي المقاصات التي لا تغيّر الصافي. اختر الكشف المحاسبي التفصيلي لمراجعتها. عند عرض جهة واحدة تبقى قيودها ظاهرة.',
                'The customer copy omits net-neutral offsets. Select the detailed ledger to inspect them. Each single-side view retains its own entries.',
            ),
            b(
                'امسح البحث وفلاتر النوع قبل طباعة كشف كامل. راجع الفترة والعرض في معاينة الطباعة.',
                'Clear search and type filters before printing a full copy. Check the period and mode in print preview.',
            ),
        ),
        page(
            'parties/{party}/aging',
            b('منذ متى والفواتير مستحقة؟', 'How old are outstanding invoices?'),
            b('تظهر المبالغ المفتوحة موزّعة حسب التأخر.', 'See unpaid amounts by overdue period.'),
            b('حدّد جهة العميل أو المورد وراجع أقدم فئة.', 'Check the customer or supplier side and the oldest bucket.'),
            b(
                'قارن الفاتورة بتاريخ الاستحقاق وآخر دفعة قبل المتابعة.',
                'Compare the due date with the latest payment before following up.',
            ),
        ),
        page(
            'parties/{party}/invoices',
            b('كيف أراجع فواتير هذا الطرف؟', 'How do I review a party’s invoices?'),
            b('يعرض الفلتر الفواتير ضمن الفترة.', 'The invoice filter limits the list to the selected period.'),
            b('اختر الفترة وابحث برقم الفاتورة.', 'Select the period and search by invoice number.'),
            b(
                'افتح المرجع لمراجعة الأصناف. اعرض كل الحركات لتفسير الرصيد.',
                'Open the reference to review items. Use all transactions to explain the balance.',
            ),
        ),
        page(
            'parties/{party}/payments',
            b('وين أجد دفعات الطرف؟', 'Where are the party’s payments?'),
            b('تتبّع المقبوضات والمدفوعات المرتبطة بالطرف.', 'Trace the party’s receipts and payments.'),
            b('ابحث برقم السند وحدد الفترة.', 'Set dates and search for the payment number.'),
            b(
                'طابق الاتجاه والطريقة والحالة قبل تسجيل دفعة جديدة.',
                'Check direction, method and status before adding another movement.',
            ),
        ),
    ],
    sales: [
        page(
            'invoices/sales/{document}',
            b('كيف أراجع فاتورة بيع؟', 'How do I review a sale?'),
            b('اعرف ما صدر وما بقي للتحصيل.', 'Check what was issued and what remains due.'),
            b('طابق العميل والأصناف والخصم وحالة الإصدار.', 'Verify the customer, items, discount and issue status.'),
            b(
                'راجع المدفوع والمتبقي قبل تسجيل قبض. للبضاعة المرتجعة افتح المرتجعات برقم الفاتورة.',
                'Review paid and due amounts before collecting. For returned goods, use the invoice number in Returns.',
            ),
        ),
        page(
            'receipts/{movement}',
            b('كيف أتأكد من سند القبض؟', 'How do I check a receipt?'),
            b('تتبّع مصدر المبلغ والفواتير التي سددها.', 'Trace incoming money to invoices.'),
            b('راجع العميل والتاريخ والطريقة وحالة الترحيل.', 'Review customer, date, method and posting status.'),
            b(
                'قارن المبلغ بتوزيعه. وزّع المتبقي من الدفعات غير المخصصة إذا لزم.',
                'Compare the amount with allocations. Use unallocated payments for the remainder if needed.',
            ),
        ),
        page(
            'misc-sales/create',
            b('كيف أسجّل بيعاً عابراً؟', 'How do I record a walk-in sale?'),
            b('سجّل عملية فورية وافحص إجماليها.', 'Record an immediate sale and check its total.'),
            b('اختر الأصناف والكميات وراجع السعر والخصم.', 'Choose products and quantities, then check prices and discounts.'),
            b(
                'طابق طريقة التحصيل والمبلغ قبل التأكيد. راجع السند قبل تسجيل قبض آخر.',
                'Verify collection method and amount before confirming. Check the receipt before adding another.',
            ),
        ),
    ],
    purchases: [
        page(
            'invoices/purchases/{document}',
            b('كيف أراجع فاتورة شراء؟', 'How do I review a purchase?'),
            b('راجع تكلفة المشتريات وما تبقّى للمورد.', 'Check purchase costs and the supplier balance.'),
            b(
                'طابق رقم فاتورة المورد والكميات والمستودع وحالة الإصدار.',
                'Verify supplier reference, quantities, warehouse and status.',
            ),
            b(
                'تحقق من التسديدات السابقة قبل الدفع، وسجّل أي بضاعة أعيدت من صفحة المرتجعات.',
                'Review prior settlements before paying. Record returned goods in Returns.',
            ),
        ),
        page(
            'payments/{movement}',
            b('كيف أراجع سند الدفع؟', 'How do I check a payment?'),
            b('تأكد لمن دُفع المبلغ وكيف سُجّل.', 'Confirm the recipient and payment details.'),
            b('طابق التاريخ والمستفيد والفئة والطريقة.', 'Check date, payee, category and method.'),
            b(
                'راجع حالة الترحيل وتوزيع المبلغ على الفواتير قبل التصحيح.',
                'Check posting status and invoice allocations before correcting anything.',
            ),
        ),
        page(
            'purchases/contracts',
            b('كيف أتابع عقد شراء؟', 'How do I follow a purchase contract?'),
            b('قارن شروط المورد بالمشتريات الفعلية.', 'Compare supplier terms and purchases.'),
            b(
                'حدّد المورد وراجع فترة العقد والقيمة المتفق عليها.',
                'Select the supplier and review the term and agreed amount.',
            ),
            b('تحقّق من حالة العقد قبل الاعتماد عليه في طلب جديد.', 'Check contract status before using it for a new order.'),
        ),
        page(
            'purchases/tenders',
            b('كيف أطلب عروضاً من الموردين؟', 'How do I request supplier quotes?'),
            b('اجمع عروضاً لنفس الاحتياج حتى يسهل تقييمها.', 'Collect comparable bids for the same requirement.'),
            b('حدّد نوع الطلب والبنود والكميات والموعد النهائي.', 'Choose the request type, items, quantities and deadline.'),
            b(
                'راجع الموردين المدعوين ثم قارن الأسعار وشروط التسليم قبل الترسية.',
                'Review invited suppliers and compare prices and delivery terms before awarding.',
            ),
        ),
    ],
    stock: [
        page(
            'inventory/expiry',
            b('أي مخزون قرب انتهاء صلاحيته؟', 'Which stock expires soon?'),
            b('راجع المدة المتبقية لكل دفعة.', 'Inspect the remaining lifetime of each lot.'),
            b('طابق الصنف والمستودع ورقم الدفعة.', 'Check the item, warehouse and lot.'),
            b(
                'راجع الكمية وتاريخ الانتهاء الفعلي قبل اتخاذ إجراء على المخزون.',
                'Verify the quantity and expiry date before adjusting stock.',
            ),
        ),
    ],
    team: [
        page(
            'staff/directory',
            b('كيف أجد موظفاً؟', 'How do I find an employee?'),
            b('راجع الملف الصحيح قبل تعديل بياناته.', 'Identify the right profile before editing.'),
            b('ابحث بالاسم وراجع القسم وحالة الموظف.', 'Search by name and verify department and status.'),
            b(
                'افتح ملفه وطابق بياناته قبل إضافة موظف بالاسم نفسه.',
                'Open the record and check details before adding a duplicate.',
            ),
        ),
        page(
            'staff/payroll',
            b('كيف أراجع الراتب قبل الدفع؟', 'How do I review payroll?'),
            b('ميّز المستحق عن المدفوع والرصيد السابق.', 'Distinguish earnings, payouts and the balance carried forward.'),
            b(
                'حدّد الشهر والموظف وراجع نوع الأجر وتاريخ المباشرة والغياب.',
                'Choose month and employee and check pay basis, start date and absences.',
            ),
            b(
                'راجع الزيادات والسلف والخصومات، ثم طابق الدفعات السابقة قبل تسجيل الصرف.',
                'Review raises, advances, deductions and previous payments before recording a payout.',
            ),
        ),
        page(
            'staff/attendance',
            b('كيف أثبّت الحضور والغياب؟', 'How do I record attendance?'),
            b('تؤثر حالة اليوم على احتساب الأجر.', 'Daily status can affect pay.'),
            b('اختر التاريخ والموظف ثم سجّل الحالة الفعلية.', 'Select the date and employee and enter actual status.'),
            b(
                'راجع الغياب المسجل وأيام العامل اليومي قبل احتساب الراتب.',
                'Review absences and days worked for daily workers before payroll.',
            ),
        ),
        page(
            'staff/expense-claims',
            b('كيف أطالب بمصروف؟', 'How do I submit an expense claim?'),
            b('تابع التعويض من الطلب حتى الدفع.', 'Track reimbursement from request to payment.'),
            b(
                'أدخل المصروف وقيمته وتاريخه وأرفق الإثبات إن توفر.',
                'Enter amount, date and purpose and include evidence if available.',
            ),
            b(
                'تابع قرار المراجعة ثم مرجع الدفع. الموافقة وحدها لا تثبت الصرف.',
                'Check the decision and payout reference. Approval alone does not prove payment.',
            ),
        ),
        page(
            'staff/import',
            b('كيف أضيف الموظفين من ملف؟', 'How do I import staff?'),
            b('أضف الموظفين دفعة واحدة دون تكرار الملفات.', 'Import employees in bulk while avoiding duplicates.'),
            b(
                'جهّز الملف حسب النموذج وراجع بيانات كل موظف وتواريخ المباشرة.',
                'Use the template and check employee data and start dates.',
            ),
            b(
                'راجع المعاينة وصحّح الصفوف المرفوضة قبل التأكيد.',
                'Review the preview and correct rejected rows before confirming.',
            ),
        ),
        page(
            'staff/insights',
            b('كيف أقرأ مؤشرات الموظفين؟', 'How do I read staff insights?'),
            b('اكتشف الفروقات التي تحتاج متابعة.', 'Identify changes that need attention.'),
            b('حدّد الفترة وانظر إلى عدد الموظفين والمؤشرات المتاحة.', 'Check the period, headcount and available metrics.'),
            b(
                'قارن أي فرق بسجلات الموظفين والحضور قبل اتخاذ قرار.',
                'Check changes against profiles and attendance before acting.',
            ),
        ),
        page(
            'departments/spending-limits',
            b('كيف أضع سقف صرف؟', 'How do I set a spending limit?'),
            b('يمنع السقف النشط الصرف الزائد على القسم.', 'An active limit blocks excess department spending.'),
            b('اختر القسم والشهر وحدّد السقف.', 'Select department and month and enter a limit.'),
            b('قارن المصروف بالمتبقي قبل ترحيل دفعة على القسم.', 'Check spend against remaining capacity before posting.'),
        ),
        page(
            'people/{user}',
            b('لمن يعود هذا الملف؟', 'Whose profile is this?'),
            b('راجع المعلومات التي يشاركها زميلك.', 'View details shared by a colleague.'),
            b('طابق الاسم والدور مع الشخص المطلوب.', 'Verify the name and role.'),
            b(
                'ارجع لمساحة الفريق للتواصل معه أو افتح ملفك لتعديل بياناتك الشخصية.',
                'Return to Team Space to contact them or open your own profile to edit personal details.',
            ),
        ),
        page(
            ['task-management/create', 'task-management/{task}/edit'],
            b('كيف أحدّد المسؤول عن المهمة؟', 'How do I assign work?'),
            b('وضّح المطلوب والموعد قبل الحفظ.', 'Set expectations and the deadline.'),
            b('اكتب عنواناً واضحاً وحدّد المشروع والمسؤول المتاح.', 'Enter a specific title, project and assignee.'),
            b(
                'راجع الأولوية والموعد والوصف ثم احفظ وتأكد من اسم المكلّف.',
                'Review priority, due date and scope. Save and verify the assignee.',
            ),
        ),
        page(
            'task-management/{task}',
            b('كيف أتابع مهمة؟', 'How do I follow a task?'),
            b('افحص المطلوب قبل تغيير حالة المهمة.', 'Review the task before changing its status.'),
            b('راجع الوصف والمسؤول والموعد.', 'Read the description and check owner and due date.'),
            b('حدّث التقدم ووثّق ما بقي قبل الإغلاق.', 'Update progress and document remaining work before closing.'),
        ),
        page(
            'task-management/tasks',
            b('كيف أجد المهام المتأخرة؟', 'How do I find late tasks?'),
            b('تابع العمل المفتوح حسب المسؤول.', 'Review outstanding work by assignee.'),
            b('حدّد الحالة وابحث عن المهمة أو المسؤول.', 'Choose status and look for a task or assignee.'),
            b('افتح المهمة وراجع الأولوية وموعد التسليم.', 'Open the task and check priority and deadline.'),
        ),
        page(
            'task-management/projects',
            b('كيف أنظّم مشروعاً؟', 'How do I organize a project?'),
            b('اجمع المهام ذات الهدف المشترك.', 'Group tasks around a common objective.'),
            b('اختر المشروع أو أضف مشروعاً إذا كانت لديك الصلاحية.', 'Select a project or create one if permitted.'),
            b('اربط المهام به وراجع المسؤول عن كل موعد.', 'Assign tasks to it and verify who owns each deadline.'),
        ),
        page(
            ['task-management/team', 'task-management/departments'],
            b('كيف أراجع توزيع العمل؟', 'How do I review workload?'),
            b('قارن العمل الموزع على الفريق.', 'Compare assigned work across the team.'),
            b('حدّد القسم أو الشخص وراجع المهام الحالية.', 'Review current tasks by department or member.'),
            b('راجع المواعيد قبل إسناد عمل إضافي.', 'Check deadlines before assigning new work.'),
        ),
        page(
            ['task-management/teams', 'task-management/teams/{team}', 'task-management/teams/{team}/members'],
            b('كيف أراجع أعضاء الفريق؟', 'How do I review team membership?'),
            b('حدّد الفريق الصحيح قبل توزيع العمل.', 'Identify the right team before distributing work.'),
            b('طابق اسم الفريق والفريق الرئيسي وافتح قائمة الأعضاء.', 'Verify the team and parent team and open its members.'),
            b(
                'راجع الأعضاء والمسؤول قبل تغيير العضوية أو التعيين.',
                'Check members and lead before changing membership or assignment.',
            ),
        ),
        page(
            ['task-management/teams/create', 'task-management/teams/{team}/create'],
            b('كيف أضيف فريقاً أو فريقاً فرعياً؟', 'How do I create teams and subteams?'),
            b('رتّب فرق العمل حسب هيكل المؤسسة.', 'Organize teams under their correct parent.'),
            b('أدخل الاسم وراجع الفريق الرئيسي إذا كان الفريق فرعياً.', 'Enter a name and check the parent for a subteam.'),
            b('احفظ ثم افتح الفريق وراجع أعضاءه.', 'Save, then open the team and verify its members.'),
        ),
    ],
    reports: [
        page(
            'reports/actual-cash-flow',
            b('كم دخل وخرج فعلياً؟', 'How much moved in cash?'),
            b('راجع الحركات الفعلية للفترة.', 'Review actual movements for a period.'),
            b('حدّد الفترة وقارن مجموع الداخل بالخارج.', 'Select dates and compare inflows and outflows.'),
            b(
                'تتبّع المبالغ في السندات وميّزها عن الاستحقاقات المستقبلية.',
                'Trace amounts to payments and distinguish them from future dues.',
            ),
        ),
        page(
            'reports/cash-box',
            b('كيف أطابق الصندوق؟', 'How do I reconcile the cash box?'),
            b(
                'فرّق بين صافي حركة الفترة والرصيد المتراكم.',
                'Distinguish net movements in the period from the cumulative balance.',
            ),
            b(
                'حدّد الفترة وراجع الرصيد السابق ثم اطرح المدفوع من المقبوض.',
                'Choose dates and check the previous balance. Subtract payouts from receipts.',
            ),
            b(
                'راجع طرق الدفع وحركات النقد الفعلية قبل مقارنة الرصيد بما في الدرج.',
                'Review methods and actual cash movements before comparing the balance with the drawer.',
            ),
        ),
        page(
            'reports/ledger-activity/{kind}',
            b('من أين أتى رصيد الحساب؟', 'What makes up this ledger balance?'),
            b('تتبّع الحركات المكوّنة للإجمالي.', 'Trace entries behind the total.'),
            b(
                'تحقّق من الحساب والفترة ثم قارن المدين بالدائن.',
                'Check the account and dates, then compare debits and credits.',
            ),
            b('طابق المرجع والتاريخ مع المستند الأصلي.', 'Match each reference and date to the source.'),
        ),
        page(
            'reports/order-flow/{side}',
            b('كيف أتابع سير الطلبات؟', 'How do I track order flow?'),
            b('لاحظ الطلبات التي لم تكتمل.', 'Find unfinished orders.'),
            b('راجع جهة البيع أو الشراء والفترة.', 'Check sales or purchases and the selected dates.'),
            b('قارن حالات الطلبات وراجع الطلبات المعلقة.', 'Compare statuses and investigate open orders.'),
        ),
        page(
            'reports/petty-expenses',
            b('أين صُرفت النثريات؟', 'Where did petty expenses go?'),
            b('تتبّع المصروفات الصغيرة حسب النوع.', 'Break down small expenses by category.'),
            b('حدّد الفترة وراجع إجمالي كل فئة.', 'Select dates and compare categories.'),
            b('طابق أي مبلغ غير مألوف مع سند الدفع.', 'Match unusual amounts to payment records.'),
        ),
        page(
            'reports/procurement',
            b('كيف أراجع المشتريات؟', 'How do I review procurement?'),
            b('تتبّع نشاط الشراء للفترة.', 'Review procurement for a selected period.'),
            b('راجع الطلبات والموردين ضمن الفترة.', 'Check requests and suppliers for the period.'),
            b('ارجع إلى أرقام الطلبات للتأكد من الحالات غير المكتملة.', 'Use request references to check incomplete orders.'),
        ),
        page(
            'reports/procurement-contracts',
            b('كيف أراجع عقود الموردين؟', 'How do I check supplier contracts?'),
            b('راقب الالتزامات المفتوحة.', 'Track open commitments.'),
            b('راجع المورد ومدة العقد وقيمته.', 'Check supplier, term and contract value.'),
            b('قارن الأداء بشروط العقد قبل التجديد.', 'Compare performance with agreed terms before renewing.'),
        ),
        page(
            'reports/production',
            b('كيف أراجع الإنتاج؟', 'How do I review production?'),
            b('قارن الكميات المنتجة باستهلاك المواد.', 'Compare produced quantities with materials used.'),
            b('حدّد الفترة والصنف وتحقق من وحدات القياس.', 'Review dates, product and units.'),
            b('ارجع لسجلات الإنتاج للتحقق من أي فرق.', 'Check production records to explain differences.'),
        ),
        page(
            ['reports/builder', 'reports/studio'],
            b('كيف أبني تقريراً؟', 'How do I build a report?'),
            b('حدّد السؤال الذي تريد الإجابة عنه أولاً.', 'Start with a question to answer.'),
            b('اختر مصدر البيانات والحقول التي تحتاجها وحدد الفلاتر.', 'Choose a data source, fields and filters.'),
            b('راجع النتائج وقارن إجمالياً معروفاً قبل حفظ التقرير.', 'Check a known total in the results before saving.'),
        ),
        page(
            'reports/scheduled',
            b('كيف أراجع جدولة التقارير؟', 'How do I review scheduled reports?'),
            b('تأكد من موعد التقرير والجهات المخوّلة.', 'Verify timing and intended audience.'),
            b('اختر التقرير وحدّد التكرار والموعد.', 'Choose the report, frequency and schedule.'),
            b('راجع نطاق البيانات ووجهة التقرير قبل تفعيل الجدولة.', 'Check the data scope and destination before enabling.'),
        ),
    ],
    settings: [
        page(
            'settings/customization',
            b('كيف أخصّص الواجهة؟', 'How do I customize the interface?'),
            b('عدّل العرض بما يناسب طريقة عملك.', 'Adapt the interface to your workflow.'),
            b('اختر العنصر الذي تريد تخصيصه وراجع الخيارات المتاحة.', 'Choose an element and check available options.'),
            b('جرّب تغييراً واحداً وتحقّق من أثره في الصفحة المعنية.', 'Change one setting and verify its effect on the page.'),
        ),
        page(
            'billing/invoices/{invoice}',
            b('كيف أراجع فاتورة الاشتراك؟', 'How do I review a subscription invoice?'),
            b('الفاتورة تخص اشتراك مساحة العمل.', 'This invoice applies to the workspace subscription.'),
            b('راجع اسم المساحة ورقم الفاتورة والعملة.', 'Check the workspace, invoice number and currency.'),
            b('قارن المبلغ المستحق بالمدفوع وحالة السداد.', 'Compare amount due, paid and status.'),
        ),
        page(
            'subscription-required',
            b('كيف أستعيد الوصول للمساحة؟', 'How do I restore workspace access?'),
            b('تحقّق من حالة اشتراك المساحة.', 'Check your workspace subscription.'),
            b(
                'تأكد أنك اخترت المساحة الصحيحة وتواصل مع المالك لتفعيل الاشتراك.',
                'Verify the workspace and contact its owner about activation.',
            ),
            b(
                'بعد التفعيل أعد المحاولة أو انتقل لمساحة أخرى متاحة.',
                'Retry after activation or switch to an available workspace.',
            ),
        ),
    ],
    smart: [
        page(
            'ai/business-advisor',
            b('كيف أقرأ تحليل العمل؟', 'How do I review business analysis?'),
            b('استخدم النتائج لتحديد ما يحتاج مراجعة.', 'Identify areas worth investigating.'),
            b('راجع الفترة ومصدر الأرقام التي يستند إليها التحليل.', 'Check the period and data behind the analysis.'),
            b('قارن التوصيات بالتقارير الفعلية قبل اتخاذ قرار.', 'Verify suggestions against actual reports before acting.'),
        ),
        page(
            'marketplace/open/{installation}',
            b('كيف أستخدم الأداة المثبّتة؟', 'How do I use an installed tool?'),
            b('لكل أداة وظيفة وصلاحيات محددة.', 'Each tool has a purpose and permissions.'),
            b(
                'تأكّد من الأداة والمساحة وراجع تعليمات الأداة نفسها.',
                'Verify the tool and workspace and check the tool’s own instructions.',
            ),
            b(
                'إذا تعذّر التشغيل راجع حالة التثبيت في المتجر مع المسؤول.',
                'If it cannot launch, ask your admin to check its installation in the store.',
            ),
        ),
    ],
    start: [
        page(
            'guide',
            b('كيف أجد شرحاً لخطوة معينة؟', 'How do I find instructions?'),
            b('ابحث في الدليل أو استخدم علامة الاستفهام داخل الصفحة.', 'Search the guide or use the question mark on a page.'),
            b('اكتب كلمة مثل مقاصة أو افتح القسم المطلوب.', 'Enter a term such as offset or choose a section.'),
            b(
                'افتح الشرح واتبع الخطوات ثم اضغط افتح الصفحة للوصول للميزة.',
                'Read the steps, then use Open page to reach the feature.',
            ),
        ),
    ],
};
