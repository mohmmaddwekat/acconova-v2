import type { GuideSection } from '../types';

export const inventorySection: GuideSection = {
    id: 'inventory',
    title: { ar: 'المخزون', en: 'Inventory' },
    entries: [
        {
            id: 'inventory-overview',
            paths: ['/app/inventory'],
            href: '/app/inventory',
            audience: ['shop', 'factory'],
            title: { ar: 'بدي أعرف شو عندي من بضاعة وأين موجودة', en: 'I want to see what stock I have and where it is' },
            benefit: {
                ar: 'بتشوف كل بضاعتك وقيمتها بمكان واحد، وبتعرف شو قرب يخلص قبل ما يخلص فعلاً.',
                en: 'See all your stock and its value in one place, and spot what is running low before it runs out.',
            },
            steps: [
                { ar: 'من القائمة الجانبية اضغط "المخزون".', en: 'From the side menu, click "Inventory".' },
                { ar: 'فوق بتلاقي بطاقات: "المستودعات النشطة"، "المنتجات المتتبعة"، "مخزون منخفض"، "نفد المخزون"، "قيمة تكلفة المخزون".', en: 'At the top you will see cards: active warehouses, tracked products, low stock, out of stock and inventory cost value.' },
                { ar: 'في "دليل المستودعات" اضغط على المستودع اللي بدك تشوفه، وبتظهر منتجاته.', en: 'Under the warehouse directory, click the warehouse you want to open its products.' },
                { ar: 'ابحث عن أي منتج بكتابة اسمه أو رمز الصنف في خانة البحث.', en: 'Search for a product by typing its name or item code.' },
                { ar: 'أسفل الصفحة "أحدث حركات المخزون" بتبين كل بيع وشراء وتعديل صار على البضاعة.', en: 'At the bottom, "Recent stock movements" shows every sale, purchase and adjustment.' },
            ],
            tips: [
                { ar: '"الموجود فعليًا" هو اللي على الرف، و"المحجوز" مخصص لطلبات، و"المتاح" هو اللي تقدر تبيعه فعلاً.', en: '"On hand" is what is on the shelf, "Reserved" is promised to orders, and "Available" is what you can actually sell.' },
            ],
        },
        {
            id: 'inventory-add-warehouse',
            paths: ['/app/inventory'],
            href: '/app/inventory',
            audience: ['shop', 'factory'],
            title: { ar: 'بدي أضيف مخزن أو فرع جديد', en: 'I want to add a new warehouse or branch' },
            benefit: {
                ar: 'بتفصل بضاعة كل مخزن أو فرع عن غيره وبتعرف كم عندك في كل مكان.',
                en: 'Keep each warehouse or branch stock separate and know how much you hold in each place.',
            },
            steps: [
                { ar: 'افتح "المخزون" واضغط "مستودع جديد".', en: 'Open "Inventory" and click "New warehouse".' },
                { ar: 'اكتب "اسم المستودع" (ويمكنك إضافة "الرمز").', en: 'Type the warehouse name (and optionally a code).' },
                { ar: 'اضغط "حفظ المستودع".', en: 'Click "Save warehouse".' },
                { ar: 'لو بدك مستودع ثاني يكون الأساسي: اضغط النجمة على المستودع، أو "تعيين كافتراضي".', en: 'To make another warehouse the main one, click the star on it, or "Make default".' },
            ],
            tips: [
                { ar: 'أول مستودع بتنشئه بيصير الافتراضي لحاله.', en: 'The first warehouse you create becomes the default automatically.' },
                { ar: 'ما بتقدر تؤرشف المستودع الافتراضي، ولا مستودع ما زال فيه بضاعة. اختر "أرشفة المستودع" للمستودعات اللي ما عاد تستخدمها.', en: 'You cannot archive the default warehouse, or one that still holds stock. Use "Archive warehouse" for ones you no longer use.' },
            ],
        },
        {
            id: 'inventory-opening-stock',
            paths: ['/app/inventory'],
            href: '/app/inventory',
            audience: ['shop', 'factory'],
            title: { ar: 'عندي بضاعة موجودة من قبل وبدي أسجلها بالنظام', en: 'I already have stock and want to enter it in the system' },
            benefit: {
                ar: 'بتبدأ بأرقام صحيحة، وبعدها النظام بيحدّث الكميات مع كل بيع وشراء.',
                en: 'Start with correct numbers; the system then updates quantities with every sale and purchase.',
            },
            steps: [
                { ar: 'افتح "المخزون"، اختر المستودع، واضغط على المنتج.', en: 'Open "Inventory", choose the warehouse and click the product.' },
                { ar: 'تأكد إن "تتبع المخزون" مفعّل للمنتج (هو للمنتجات المادية فقط، مش للخدمات)، واضغط "حفظ الإعدادات".', en: 'Make sure "Track inventory" is on for the product (physical goods only, not services), then click "Save settings".' },
                { ar: 'في "عمليات المخزون" اختر "مخزون افتتاحي".', en: 'Under "Stock actions" choose "Opening stock".' },
                { ar: 'اختر "المستودع"، اكتب "الكمية" اللي عندك، وأضف "ملاحظة" إن بدك.', en: 'Choose the warehouse, type the quantity you have, and add a note if you like.' },
                { ar: 'اضغط "تنفيذ".', en: 'Click "Apply".' },
            ],
            tips: [
                { ar: 'اكتب "حد تنبيه المخزون المنخفض" عشان ينبهك النظام لما الكمية تنزل عنه.', en: 'Set the "Low stock alert level" so the system warns you when the quantity drops below it.' },
            ],
        },
        {
            id: 'inventory-adjust',
            paths: ['/app/inventory'],
            href: '/app/inventory',
            audience: ['shop', 'factory'],
            title: { ar: 'عديت البضاعة وطلع فرق، أو في بضاعة تالفة', en: 'I counted my stock and found a difference, or some is damaged' },
            benefit: {
                ar: 'بتصحح الكمية في النظام لتطابق الواقع، ويبقى سجل بمين غيّر شو ومتى.',
                en: 'Correct the quantity to match reality, with a record of who changed what and when.',
            },
            steps: [
                { ar: 'افتح "المخزون"، اختر المستودع، واضغط على المنتج.', en: 'Open "Inventory", choose the warehouse and click the product.' },
                { ar: 'في "عمليات المخزون" اختر "تعديل المخزون".', en: 'Under "Stock actions" choose "Adjust stock".' },
                { ar: 'في "التعديل (+ / -)" اكتب رقم موجب للزيادة، أو سالب للنقص (مثلاً -3 لو تلفت 3 قطع).', en: 'In "Adjustment (+ / -)" type a positive number to add or a negative one to remove (e.g. -3 if 3 pieces were damaged).' },
                { ar: 'اكتب السبب في "ملاحظة" ثم اضغط "تنفيذ".', en: 'Write the reason in "Note", then click "Apply".' },
            ],
            tips: [
                { ar: 'كل تعديل بيظهر في "أحدث حركات المخزون" باسم "تعديل".', en: 'Every adjustment shows in "Recent stock movements" as "Adjustment".' },
            ],
        },
        {
            id: 'inventory-transfers',
            paths: ['/app/inventory/transfers'],
            href: '/app/inventory/transfers',
            audience: ['shop', 'factory'],
            title: { ar: 'بدي أنقل بضاعة من مستودع لمستودع ثاني', en: 'I want to move stock from one warehouse to another' },
            benefit: {
                ar: 'النقل بيمر بخطوات (طلب، موافقة، شحن، استلام) فما بتضيع بضاعة بين المكانين.',
                en: 'A transfer goes through steps (request, approval, ship, receive) so nothing gets lost in between.',
            },
            steps: [
                { ar: 'من "المخزون" اضغط "طلبات نقل المستودعات".', en: 'From "Inventory" click "Warehouse transfers".' },
                { ar: 'اضغط "طلب تحويل جديد" واختر المنتج.', en: 'Click "New transfer request" and choose the product.' },
                { ar: 'اختر "من مستودع" و"إلى مستودع" (لازم يكونوا مختلفين)، واكتب "الكمية".', en: 'Choose "From warehouse" and "To warehouse" (they must differ) and type the quantity.' },
                { ar: 'اضغط "طلب". بيظهر الطلب بحالة "بانتظار الموافقة".', en: 'Click "Request". It appears as "Awaiting approval".' },
                { ar: 'اللي عنده الصلاحية بيضغط "موافقة" (أو "رفض").', en: 'Someone with permission clicks "Approve" (or "Reject").' },
                { ar: 'لما تطلع البضاعة اضغط "تسجيل الشحن".', en: 'When the goods leave, click "Mark as shipped".' },
                { ar: 'لما توصل للمستودع الثاني اضغط "استلام وترحيل المخزون".', en: 'When they arrive at the other warehouse, click "Receive and post stock".' },
            ],
            tips: [
                { ar: 'كمية المخزون بتتغير فعلياً عند الاستلام فقط.', en: 'Stock quantities only change when the transfer is received.' },
                { ar: 'لو ألغيت تحويل بعد الشحن، الكمية المحجوزة بترجع للمستودع الأصلي.', en: 'If you cancel after shipping, the reserved quantity returns to the source warehouse.' },
            ],
        },
        {
            id: 'inventory-intelligence',
            paths: ['/app/inventory/intelligence'],
            href: '/app/inventory/intelligence',
            audience: ['shop', 'factory'],
            title: { ar: 'شو لازم أطلبه، وشو راكد عندي؟', en: 'What should I order, and what is stuck on my shelves?' },
            benefit: {
                ar: 'بتعرف قبل ما تخلص البضاعة شو تشتري وكم، وكم مال عالق في بضاعة ما بتتحرك.',
                en: 'Know what to buy and how much before stock runs out, and how much money is tied up in goods that do not move.',
            },
            steps: [
                { ar: 'من "المخزون" اضغط "ذكاء المخزون" (صفحة "حالة المخزون").', en: 'From "Inventory" click "Inventory intelligence" (the "Stock status" page).' },
                { ar: 'افتح تبويب "اطلب هذه" لتشوف المنتجات اللي لا تكفي، مع "الكمية المقترحة للطلب".', en: 'Open "Order these" to see items that will not last, with the "Suggested order" quantity.' },
                { ar: '"ستنفد قريباً" بيبين اللي بينتهي خلال 30 يوم.', en: '"Running out soon" shows what runs out within 30 days.' },
                { ar: '"راكدة" بتبين اللي ما تحرك 30 يوم أو أكثر وكم مالك مجمّد فيه.', en: '"Not moving" shows items untouched for 30+ days and how much money is tied up.' },
                { ar: 'استخدم خانة البحث لتدور على منتج معيّن.', en: 'Use the search box to find a specific product.' },
            ],
            tips: [
                { ar: 'الأرقام مبنية على مبيعاتك واستهلاك الإنتاج في آخر 30 و90 يوم.', en: 'The numbers are based on your sales and production use over the last 30 and 90 days.' },
            ],
        },
        {
            id: 'inventory-serials',
            paths: ['/app/inventory/serials'],
            href: '/app/inventory/serials',
            audience: ['shop'],
            title: { ar: 'بدي أتتبع كل قطعة برقمها التسلسلي (أجهزة مثلاً)', en: 'I want to track each unit by its serial number (devices, for example)' },
            benefit: {
                ar: 'بتعرف كل قطعة من وين اشتريتها ولمين بعتها، وهذا بيفيد بالضمان والصيانة.',
                en: 'Know where each unit came from and who bought it, which helps with warranty and repairs.',
            },
            steps: [
                { ar: 'من "المخزون" اضغط "الأرقام التسلسلية".', en: 'From "Inventory" click "Serial numbers".' },
                { ar: 'في نموذج "إضافة سجل جديد" اللي بأول الصفحة، اختر المنتج والمستودع، واكتب "الرقم التسلسلي".', en: 'In the "Create new record" form at the top of the page, choose the product and warehouse, and type the serial number.' },
                { ar: 'اختر المورد و"فاتورة الشراء" لو بدك تربطها، وحدد "تاريخ الاستلام".', en: 'Pick the supplier and "Purchase invoice" if you want to link them, and set "Received on".' },
                { ar: 'اختر "الحالة" (في المخزون، محجوز، مباع، مرتجع، صيانة، مشطوب) واضغط "حفظ".', en: 'Choose the status (In stock, Reserved, Sold, Returned, Service, Scrapped) and click "Save".' },
            ],
            tips: [
                { ar: 'عند البيع، اربط القطعة بالعميل و"فاتورة البيع" وحدد "تاريخ البيع".', en: 'When you sell, link the unit to the customer and "Sales invoice" and set "Sold on".' },
            ],
        },
        {
            id: 'inventory-batches',
            paths: ['/app/inventory/batches'],
            href: '/app/inventory/batches',
            audience: ['factory', 'shop'],
            title: { ar: 'عندي بضاعة بتاريخ انتهاء أو بدفعات إنتاج وبدي أتتبعها', en: 'My goods have expiry dates or production batches and I want to track them' },
            benefit: {
                ar: 'بتعرف أي دفعة قربت تنتهي أو لازم تنسحب، فما بتبيع بضاعة منتهية.',
                en: 'See which batch is about to expire or must be recalled, so you never sell expired goods.',
            },
            steps: [
                { ar: 'من "المخزون" اضغط "الدفعات والتشغيلات".', en: 'From "Inventory" click "Batches / lots".' },
                { ar: 'في نموذج "إضافة سجل جديد" اللي بأول الصفحة، اكتب رمز الدفعة، واختر المنتج والمستودع، واكتب "الكمية".', en: 'Type the batch code, choose the product and warehouse, and enter the quantity.' },
                { ar: 'حدد "تاريخ الإنتاج" و"تاريخ الانتهاء".', en: 'Set "Manufactured on" and "Expiry date".' },
                { ar: 'اختر "الحالة" (متاح، حجر، منتهي الكمية، منتهي الصلاحية، مسحوب) واضغط "حفظ".', en: 'Choose the status (Available, Quarantine, Depleted, Expired, Recalled) and click "Save".' },
            ],
        },
    ],
};
