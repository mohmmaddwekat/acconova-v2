import type { GuideSection } from '../types';
import { b } from './helpers';

/** Home page, quick entry and the money-in / money-out forms: what most people do every day. */
export const startSection: GuideSection = {
    id: 'start',
    title: b('البداية والإدخال اليومي', 'Getting started & daily entry'),
    entries: [
        {
            id: 'home',
            paths: ['/app$'],
            href: '/app',
            title: b('من وين أبدأ؟ شو بالصفحة الرئيسية؟', 'Where do I start? What is on the home page?'),
            benefit: b('بتشوف وضع شغلك اليوم وبتوصل للأشياء المهمة بضغطة وحدة.', 'See how your business stands today and reach the important things in one click.'),
            steps: [
                b('افتح "الرئيسية" من القائمة الجانبية.', 'Open the home page from the side menu.'),
                b('الأزرار السريعة بتخليك تعمل "فاتورة بيع جديدة" أو "تسجيل دفعة" أو "إضافة عميل/مورد" أو "إضافة منتج" بدون ما تدور.', 'The quick buttons let you start "New sales invoice", "Record payment", "Add customer/supplier" or "Add product" right away.'),
                b('بطاقات التنبيه بتبين "موافقات معلقة" و"منتجات لإعادة الطلب" و"بنود بنك غير مطابقة".', 'Alert cards show pending approvals, products to reorder and unmatched bank lines.'),
                b('"طابور متابعة العملاء" بيقولك مين لازم تتواصل معه اليوم.', '"Customer follow-up queue" tells you who to contact today.'),
            ],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'quick-entry',
            paths: ['/app/quick-entry', '/app/finance/quick-entry'],
            href: '/app/quick-entry',
            title: b('بدي أسجل أي شي بسرعة (بيع، شراء، قبض، دفع، نثريات)', 'I want to record anything fast (sale, purchase, receipt, payment, petty)'),
            benefit: b('صفحة وحدة بتسجل منها أغلب شغلك اليومي بدون ما تتنقل بين الصفحات.', 'One page where you record most of your day-to-day work without jumping between pages.'),
            steps: [
                b('اضغط "الإدخال السريع" من القائمة الجانبية.', 'Click "Quick entry" in the side menu.'),
                b('اختر نوع العملية: فاتورة بيع، فاتورة شراء، قبض، دفع، نثريات، إنتاج، موظفين وغيرها.', 'Choose the type: sales invoice, purchase invoice, receipt, payment, petty, production, staff and more.'),
                b('اختر "التاريخ" و"الطرف" (العميل أو المورد أو الموظف) واكتب المبلغ.', 'Pick the date and the party (customer, supplier or employee) and type the amount.'),
                b('اختر "طريقة الدفع" إذا طلبها النموذج.', 'Choose the payment method if the form asks for it.'),
                b('راجع تنبيه "مراجعة التكرار" إذا ظهر، عشان ما تسجل نفس العملية مرتين، ثم احفظ.', 'If a "Check for duplicate" notice appears, review it so you do not record the same thing twice, then save.'),
            ],
            tips: [b('إذا كان الطرف عميلاً ومورداً، راجع الفواتير المفتوحة بنفس العملة قبل اختيار "اعمل مقاصة". لا تسجّل سند دفع للمبلغ الذي تمت مقاصته.', 'For a customer who is also a supplier, verify open invoices in the same currency before offsetting. Do not record a second payment for that amount.')],
            audience: ['shop', 'factory'],
        },
        {
            id: 'receipt',
            paths: ['/app/receipts/create', '/app/receipts'],
            href: '/app/receipts/create',
            title: b('زبون دفعلي، كيف أسجل القبض؟', 'A customer paid me, how do I record the receipt?'),
            benefit: b('رصيد العميل بينقص وحركة الصندوق أو البنك بتتحدث لحالها.', 'The customer balance goes down and your cash or bank updates automatically.'),
            steps: [
                b('من "المالية" افتح "المقبوضات" واضغط "تسجيل مقبوض".', 'From Finance open "Receipts" and click "Record receipt".'),
                b('اختر "مصدر المقبوض" (مثلاً دفعة عميل / تحصيل / دفعة مقدمة) ثم اختر "العميل".', 'Choose the source of the receipt (e.g. customer payment / collection / advance) and pick the customer.'),
                b('اكتب المبلغ واختر طريقة الدفع (نقدي، شيك، تحويل بنكي، بطاقة...).', 'Enter the amount and choose the method (cash, cheque, bank transfer, card...).'),
                b('اضغط "اعتماد القبض" لتثبيته، أو "حفظ كمسودة" لو بدك ترجع له.', 'Click "Approve receipt" to post it, or "Save as draft" to come back to it.'),
            ],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'payment',
            paths: ['/app/payments/create', '/app/payments'],
            href: '/app/payments/create',
            title: b('بدي أدفع لمورد أو مصروف، كيف أسجل الدفعة؟', 'I want to pay a supplier or an expense, how do I record it?'),
            benefit: b('بتعرف دايماً كم دفعت وكم باقي عليك لكل مورد.', 'Always know how much you paid and how much you still owe each supplier.'),
            steps: [
                b('من "المالية" افتح "المدفوعات" واضغط "تسجيل دفعة".', 'From Finance open "Payments" and click "Record payment".'),
                b('اختر "فئة الدفع" (مواد خام، إيجار، كهرباء ومياه، شحن، صيانة، دفع ضريبة...) ثم اختر "المورد" إذا كانت لمورد.', 'Choose the payment category (raw materials, rent, utilities, shipping, maintenance, tax...) and the supplier if it is for one.'),
                b('اكتب المبلغ وطريقة الدفع.', 'Enter the amount and method.'),
                b('اضغط "اعتماد الصرف" أو "حفظ كمسودة".', 'Click "Approve payment" or "Save as draft".'),
            ],
            tips: [b('لالتزامات متكررة مثل الإيجار، استخدم "المدفوعات المتكررة" > "إضافة دفعة متكررة" ليذكّرك النظام قبل الموعد.', 'For repeating bills like rent, use "Recurring payments" > "Add recurring payment" and the system will remind you before the due date.')],
            audience: ['shop', 'factory', 'accountant'],
        },
    ],
};
