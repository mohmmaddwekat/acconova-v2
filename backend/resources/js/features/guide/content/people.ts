import type { GuideSection } from '../types';
import { b } from './helpers';

export const peopleSection: GuideSection = {
    id: 'people',
    title: b('العملاء والموردون والمنتجات', 'Customers, suppliers & products'),
    entries: [
        {
            id: 'parties',
            paths: ['/app/parties$'],
            href: '/app/parties',
            title: b('بدي أضيف عميل أو مورد وأعرف كم له وكم عليه', 'I want to add a customer or supplier and see what they owe or are owed'),
            benefit: b('كل ذمم الناس بمكان واحد، وبتعرف مين لازم يدفع ومين لازم تدفعله.', 'All balances in one place: who owes you and who you owe.'),
            steps: [
                b('افتح "العملاء والموردون" من القائمة الجانبية.', 'Open "Customers & suppliers" from the side menu.'),
                b('اضغط "علاقة جديدة"، واكتب الاسم (مطلوب) ورقم الهاتف والمدينة، ثم احفظ.', 'Click "New relationship", type the name (required), phone and city, then save.'),
                b('في الجدول: عمود "لي عليه" هو اللي بدك تقبضه، و"له عليّ" هو اللي لازم تدفعه، و"عمر الدين" بيبين من قديش.', 'In the table: "They owe me" is what you will collect, "I owe them" is what you must pay, and "Debt age" shows how long.'),
                b('ابحث بالاسم أو الهاتف أو المدينة من خانة البحث، واضغط على الاسم لفتح كشف حسابه.', 'Search by name, phone or city, and click a name to open the account statement.'),
            ],
            tips: [b('عندك عملاء كثير؟ استخدم "استيراد Excel / CSV" لإدخالهم دفعة وحدة.', 'Many customers? Use "Import Excel / CSV" to add them all at once.')],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'follow-up',
            paths: ['/app/follow-ups', '/app/parties/payment-promises', '/app/finance/collections', '/app/parties/intelligence'],
            href: '/app/follow-ups',
            title: b('مين لازم أتابعه اليوم عشان يدفعلي؟', 'Who should I chase for payment today?'),
            benefit: b('بتحصّل ديونك أسرع ولا بتنسى حدا.', 'Collect debts faster and never forget anyone.'),
            steps: [
                b('من صفحة العملاء والموردين اضغط "طابور المتابعة" (أو "قائمة المتابعة") لتشوف مين لازم تتواصل معه.', 'From the customers page click "Follow-up queue" to see who to contact.'),
                b('"التحصيل" بيجمع الذمم اللي لازم تقبضها.', '"Collections" gathers the receivables you need to collect.'),
                b('"وعود الدفع" لتسجل تاريخ اللي حكاه العميل، وبعدين بتشوف مين وفى بوعده ومين فات موعده.', '"Payment promises" records the date a customer gave, then shows who kept it and who missed it.'),
                b('"ذكاء العملاء" بيبين مين بيدفع بموعده ومين بيتأخر دايماً.', '"Customer intelligence" shows who pays on time and who is always late.'),
            ],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'products',
            paths: ['/app/products$'],
            href: '/app/products',
            title: b('بدي أضيف منتج أو خدمة وأحدد سعرها', 'I want to add a product or service and set its price'),
            benefit: b('بتختار المنتج بالفاتورة بضغطة، والسعر والضريبة بيجوا جاهزين.', 'Pick the product on an invoice in one click, with price and tax ready.'),
            steps: [
                b('افتح "المنتجات" من القائمة الجانبية.', 'Open "Products" from the side menu.'),
                b('اضغط "عنصر جديد" وأدخل "اسم العنصر" (مطلوب).', 'Click "New item" and enter the item name (required).'),
                b('حدد "سعر البيع" و"الوحدة" و"نسبة الضريبة %".', 'Set the selling price, unit and tax rate %.'),
                b('اختر إن كان للبيع فقط، أو للشراء فقط، أو "بيع وشراء".', 'Choose whether it is sell-only, buy-only, or "Sell and buy".'),
                b('إذا منتج مادي وبدك تتبع كميته، فعّل "تتبع المخزون" (الخدمات ما بتحتاجه).', 'For a physical product whose quantity you want to track, switch on "Track inventory" (services do not need it).'),
            ],
            tips: [
                b('لتعديل أسعار عدة منتجات مرة وحدة: حدد المنتجات واضغط "تعديل جماعي".', 'To change prices of many products at once, select them and click "Bulk edit".'),
                b('"استيراد Excel / CSV" لإدخال كتالوج كامل.', '"Import Excel / CSV" loads a whole catalogue.'),
            ],
            audience: ['shop', 'factory'],
        },
    ],
};
