import type { GuideSection } from '../types';
import { b } from './helpers';

export const reportsSection: GuideSection = {
    id: 'reports',
    title: b('التقارير', 'Reports'),
    entries: [
        {
            id: 'reports-home',
            paths: ['/app/reports'],
            href: '/app/reports',
            title: b('بدي أعرف كم ربحت وكم بعت ومين عليه لي', 'I want to know how much I earned, how much I sold and who owes me'),
            benefit: b('التقارير مرتبة على أسئلة بسيطة، فبتلاقي الجواب بدون ما تفهم محاسبة.', 'Reports are arranged around simple questions, so you find the answer without knowing accounting.'),
            steps: [
                b('افتح "التقارير" من القائمة الجانبية.', 'Open "Reports" from the side menu.'),
                b('الأرباح: "قائمة الدخل الشهرية" (كم ربحت شهراً بشهر) و"ربحية المنتجات والعملاء" (أي منتج أو عميل يربّحني أكثر).', 'Profit: monthly income statement and product/customer profitability.'),
                b('المبيعات: "تقرير المبيعات" (كم بعت ولمن) و"الخصومات".', 'Sales: sales report (how much and to whom) and discounts.'),
                b('الذمم والتحصيل: "من عليه لي؟" و"لمن عليّ؟" و"من يدفع في موعده؟".', 'Receivables and collection: who owes me, whom I owe, who pays on time.'),
                b('اختر "من" و"إلى" لتحديد الفترة، وقارنها بالفترة السابقة.', 'Pick "from" and "to" for the period and compare it with the previous one.'),
            ],
            tips: [b('للمحاسب: "أدوات متقدمة" فيها "استوديو التقارير" و"منشئ التقارير" و"التقارير المجدولة".', 'For accountants: "Advanced tools" has Report studio, Report builder and Scheduled reports.')],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'reports-profit',
            paths: ['/app/reports/income-statement', '/app/reports/profitability', '/app/reports/comparison', '/app/reports/sales', '/app/reports/discounts'],
            href: '/app/reports/income-statement',
            title: b('كم ربحت؟ وأي منتج أو عميل بيربّحني أكثر؟', 'How much did I earn, and which product or customer earns me most?'),
            benefit: b('بتعرف ربحك شهراً بشهر وين بيجي، وبتوقف بيع اللي بيخسّرك.', 'See where your monthly profit comes from and stop selling what loses you money.'),
            steps: [
                b('"قائمة الدخل الشهرية": بتبين الربح الإجمالي، والمصاريف والأجور، و"صافي الربح" لكل شهر.', '"Monthly income statement" shows gross profit, expenses and wages, and net profit for each month.'),
                b('"ربحية المنتجات والعملاء": رتّب لتعرف مين الأكثر ربحاً، وشوف "ما أبيعه بخسارة".', '"Product and customer profitability": sort to see who earns most, and check what you sell at a loss.'),
                b('"مقارنة الفترات": قارن هذا الشهر بالشهر اللي قبله.', '"Period comparison": compare this month with the previous one.'),
                b('"تقرير المبيعات" و"الخصومات": كم بعت، ولمن، وكم خصم أعطيت.', '"Sales report" and "Discounts": how much you sold, to whom, and how much discount you gave.'),
                b('غيّر الفترة من خانتي "من" و"إلى" فوق التقرير.', 'Change the period with the "from" and "to" fields above the report.'),
            ],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'reports-receivables',
            paths: ['/app/reports/ar-aging', '/app/reports/ap-aging', '/app/reports/payment-behavior'],
            href: '/app/reports/ar-aging',
            title: b('مين عليه لي ومنذ متى؟ ولمين عليّ؟', 'Who owes me and since when? Whom do I owe?'),
            benefit: b('بتعرف أي ديون صارت قديمة وبتلحقها قبل ما تضيع.', 'See which debts have become old and chase them before they are lost.'),
            steps: [
                b('"من عليه لي؟" (أعمار الذمم المدينة): العملاء مرتبين حسب عمر الدين.', '"Who owes me?" (receivables aging): customers sorted by how old the debt is.'),
                b('"لمن عليّ؟" (أعمار الذمم الدائنة): اللي لازم تدفعه للموردين ومتى.', '"Whom do I owe?" (payables aging): what you must pay suppliers and when.'),
                b('"من يدفع في موعده؟": كم يوماً يستغرق كل عميل ليدفع.', '"Who pays on time?": how many days each customer takes to pay.'),
            ],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'reports-stock-cash',
            paths: ['/app/reports/stocktake', '/app/reports/cash-box', '/app/reports/cash-forecast', '/app/reports/purchase-prices', '/app/reports/suppliers'],
            href: '/app/reports',
            title: b('بدي أعرف وضع المخزون والنقد والموردين', 'I want to see stock, cash and suppliers'),
            benefit: b('بتعرف كم نقد عندك وكم راح يكون عندك قريباً، وأي مورد أرخص.', 'Know how much cash you have, how much you will have soon, and which supplier is cheapest.'),
            steps: [
                b('"المخزون والمستودعات": الكميات الحالية بكل مستودع، و"الجرد السنوي" لجرد نهاية السنة.', '"Stock and warehouses": current quantities per warehouse, and the annual stocktake.'),
                b('"صندوق النقدية" و"توقع السيولة": كم عندك وكم متوقع يكون.', '"Cash box" and "Cash forecast": what you have and what you expect.'),
                b('"أسعار الشراء" و"الموردون": قارن أسعار موردينك.', '"Purchase prices" and "Suppliers": compare your suppliers prices.'),
            ],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'reports-accountant',
            paths: ['/app/reports/trial-balance', '/app/reports/balance-sheet', '/app/reports/month-close', '/app/reports/ledger-income-statement', '/app/reports/ledger-reconciliation'],
            href: '/app/reports/trial-balance',
            title: b('(للمحاسب) الميزانية وميزان المراجعة وإقفال الشهر', '(For accountants) balance sheet, trial balance and month close'),
            benefit: b('التقارير المحاسبية الرسمية جاهزة من الأستاذ، وفيها فحص لتطابق الذمم.', 'The formal accounting reports are ready from the ledger, with a receivables reconciliation check.'),
            steps: [
                b('"ميزان المراجعة" و"الميزانية" من قسم التقارير.', '"Trial balance" and "Balance sheet" from Reports.'),
                b('"قائمة الدخل من الأستاذ" للأرباح من القيود المحاسبية.', '"Income statement from the ledger" for profit from the journal entries.'),
                b('"فحص تطابق الذمم مع الأستاذ" للتأكد إن أرصدة العملاء والموردين تطابق القيود.', '"Ledger reconciliation" checks customer and supplier balances against the ledger.'),
                b('"إقفال الشهر" لتثبيت الشهر بعد المراجعة.', '"Month close" locks the month after review.'),
            ],
            audience: ['accountant'],
        },
    ],
};
