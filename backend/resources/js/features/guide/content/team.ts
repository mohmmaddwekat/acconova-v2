import type { GuideSection } from '../types';
import { b } from './helpers';

export const teamSection: GuideSection = {
    id: 'team',
    title: b('الموظفون والإنتاج والإعدادات', 'Staff, production & settings'),
    entries: [
        {
            id: 'staff',
            paths: ['/app/staff'],
            href: '/app/staff',
            title: b('بدي أسجل موظف وأتابع راتبه وسلفه وخصوماته', 'I want to add an employee and track salary, advances and deductions'),
            benefit: b('بتعرف كم استحق كل موظف وكم دفعتله وكم باقي، بدون حسابات يدوية.', 'Know what each employee earned, what you paid and what is left, with no manual math.'),
            steps: [
                b('افتح "الموظفون" من القائمة الجانبية، وتبويب "دليل الموظفين".', 'Open "Staff" and the staff directory tab.'),
                b('اضغط "إضافة موظف" واكتب "اسم الموظف" و"المسمى الوظيفي" و"الهاتف" و"تاريخ بدء العمل".', 'Click "Add employee" and type the name, job title, phone and start date.'),
                b('اختر "أساس الأجر": ساعة أو يوم أو شهر أو قطعة، واكتب "أجر الوحدة". للراتب الشهري المتفق عليه استخدم "العلاوة الشهرية المتفق عليها".', 'Choose the pay basis: hour, day, month or piece, and enter the rate per unit. For an agreed monthly allowance use "Agreed monthly allowance".'),
                b('اضغط "حفظ".', 'Click "Save".'),
                b('لتسجيل عملية على الموظف اضغط "تسجيل عملية" واختر: "استحقاق عمل"، "مكافأة / حافز"، "خصم"، أو "دفعة / سلفة"، واكتب التاريخ والمبلغ والبيان.', 'To record something for an employee click "Record entry" and choose: work earnings, bonus / incentive, deduction, or payment / advance, then the date, amount and description.'),
                b('"كشف الحساب" بيبين "المستحقات" و"المدفوع" و"المتبقي للموظف".', 'The statement shows earnings, paid and the balance owed.'),
            ],
            tips: [
                b('"الحضور" لتسجيل الحضور والغياب، و"استيراد Excel / CSV" لإدخال موظفين كثير.', '"Attendance" records presence and absence, and "Import Excel / CSV" adds many employees.'),
                b('سجلت عملية بالغلط؟ استخدم "تراجع".', 'Recorded something by mistake? Use "Undo".'),
                b('الرصيد السالب يعني إنك أعطيت الموظف سلفة أكثر من استحقاقه. وتغيير الأجر بيأثر على العمليات الجديدة فقط.', 'A negative balance means you advanced more than they earned. A pay change only affects new entries.'),
            ],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'production',
            paths: ['/app/inventory/production'],
            href: '/app/inventory/production',
            title: b('بدي أسجل عملية إنتاج (مواد خام تتحول لمنتج)', 'I want to record a production run (raw materials into a product)'),
            benefit: b('المواد الخام بتنقص والمنتج النهائي بيزيد بالمخزون، وبتعرف التكلفة الفعلية.', 'Raw materials go down, the finished product goes up, and you see the real cost.'),
            steps: [
                b('افتح "الإنتاج" واضغط "عملية إنتاج جديدة".', 'Open "Production" and click "New production run".'),
                b('اضغط "إضافة منتج"، واختر "المنتج النهائي" و"الكمية المنتجة" و"مستودع المنتج النهائي".', 'Click "Add product", choose the finished product, the quantity and its warehouse.'),
                b('اختر "الوصفة" أو "استخدام الوصفة النشطة" ليقترح النظام المواد.', 'Pick the recipe or "Use active recipe" so the system suggests the materials.'),
                b('تحت "المواد المستخدمة فعليًا" عدّل الكمية "الفعلي" لو اختلفت عن "المقترح"، وأضف مادة بزر "إضافة مادة خام".', 'Under "Materials actually used" edit the actual quantity if it differs from suggested, and add a material with "Add raw material".'),
                b('اضغط "حفظ المسودة ومعاينة المخزون" وتأكد إن المخزون كافٍ (أو شوف النقص).', 'Click "Save draft and preview stock" and check the stock is enough (or see the shortage).'),
                b('اضغط "ترحيل الإنتاج للمخزون" لتثبيته.', 'Click "Post production to stock" to finalize it.'),
            ],
            tips: [b('غلطت؟ استخدم "عكس هذا المنتج" أو "عكس المتبقي من العملية" واكتب السبب.', 'Made a mistake? Use "Reverse this product" or "Reverse the rest of the run" and state the reason.')],
            audience: ['factory'],
        },
        {
            id: 'settings',
            paths: ['/app/settings'],
            href: '/app/settings',
            title: b('بدي أعدل بيانات شركتي واللغة والفواتير', 'I want to edit my company details, language and invoices'),
            benefit: b('اسم شركتك وشعارك وبياناتك الضريبية بتظهر صح على كل فاتورة.', 'Your company name, logo and tax details appear correctly on every invoice.'),
            steps: [
                b('افتح "الإعدادات" من القائمة الجانبية.', 'Open "Settings" from the side menu.'),
                b('"المؤسسة": الاسم القانوني والتجاري والرقم الضريبي والعنوان والشعار.', '"Organization": legal and trade name, tax number, address and logo.'),
                b('"المالية" و"الفواتير والطباعة": العملة وطريقة الطباعة.', '"Finance" and "Invoices & printing": currency and print layout.'),
                b('"المستخدمون والصلاحيات": أضف موظف للنظام وحدد شو يشوف.', '"Users and permissions": add a person to the system and decide what they see.'),
                b('الإعدادات بتنحفظ تلقائياً (بتشوف "تم الحفظ تلقائياً").', 'Settings save automatically (you will see "Saved automatically").'),
            ],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'roles',
            paths: ['/app/roles'],
            href: '/app/roles',
            title: b('بدي أحدد شو يشوف ويعمل كل موظف بالنظام', 'I want to decide what each person can see and do in the system'),
            benefit: b('المحاسب بيشوف المالية، وأمين المخزن بيشوف المخزون بس، وكل واحد بحدوده.', 'The accountant sees finance, the storekeeper only inventory, each within their limits.'),
            steps: [
                b('افتح "الأدوار والصلاحيات" (هذه الصفحة لمالك مساحة العمل فقط).', 'Open "Roles & permissions" (this page is for the workspace owner only).'),
                b('تحت "أدوار جاهزة" اختر قالب وظيفة قريب (مثلاً مدير مالي أو مدير إنتاج)، أو اضغط "دور مخصص جديد".', 'Under "Ready-made roles" pick a template close to the job (e.g. finance manager or production manager), or click "New custom role".'),
                b('اكتب "اسم الدور" وفعّل صلاحياته في "مصفوفة الصلاحيات"، مجمّعة حسب القسم: المنتجات، العملاء والموردون، المخزون، الإنتاج، المصاريف، الموظفون...', 'Type the role name and switch on its permissions in the permissions matrix, grouped by area: products, customers and suppliers, inventory, production, expenses, staff...'),
                b('اضغط "حفظ الدور".', 'Click "Save role".'),
                b('لإعطاء موظف الدور: في "ترقية / تغيير دور الموظف" اختر "الموظف" و"الدور الجديد" وأدخل "كلمة مرور المالك" ثم "اعتماد الترقية".', 'To give someone the role: in "Promote / change employee role" choose the employee and the new role, enter the owner password, then "Confirm promotion".'),
            ],
            tips: [b('تحت "أعضاء مساحة العمل" بتشوف دور كل شخص وبتقدر تلغي وصوله.', 'Under "Workspace members" you can see each person role and remove their access.')],
            audience: ['shop', 'factory', 'accountant'],
        },
    ],
};
