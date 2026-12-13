import type { GuideSection } from '../types';
import { b } from './helpers';

/** Assistant, tasks, tools marketplace, notifications and account security. */
export const toolsSection: GuideSection = {
    id: 'tools',
    title: b('المساعد والمهام والأدوات والحساب', 'Assistant, tasks, tools & account'),
    entries: [
        {
            id: 'ai-assistant',
            paths: ['/app/ai'],
            href: '/app/ai',
            title: b('بدي أسأل المساعد الذكي عن شغلي أو أستورد ملف', 'I want to ask the AI assistant about my business or import a file'),
            benefit: b('بتجاوب على أسئلتك بأرقام شغلك الحقيقية بدون ما تفتح تقارير، وبتدخل بيانات كثيرة من ملف.', 'Get answers about your real numbers without opening reports, and load lots of data from a file.'),
            steps: [
                b('افتح "المساعد الذكي" من القائمة الجانبية.', 'Open the AI assistant from the side menu.'),
                b('اكتب سؤالك مثل "اعرض الفواتير المتأخرة" أو "أعطني ملخص المبيعات لهذا الشهر"، أو اضغط على أحد الاقتراحات الجاهزة.', 'Type a question such as "Show overdue invoices" or "Give me this month sales summary", or click one of the ready suggestions.'),
                b('لتبدأ موضوع جديد اضغط "محادثة جديدة". محادثاتك القديمة بتظهر تحت "المحادثات".', 'To start a new topic click "New chat". Your older chats are listed under "Chats".'),
                b('لإدخال بيانات من ملف اضغط "استورد ملف" (عملاء، منتجات، موظفون).', 'To load data from a file click "Import file" (customers, products, employees).'),
                b('بيظهر لك مسودة بعدد الصفوف. اختر "تخطي المكرر" أو "تحديث المكرر" وأكّد، أو ألغِ الاستيراد.', 'You get a draft with the row count. Choose "Skip duplicates" or "Update duplicates" and confirm, or cancel the import.'),
            ],
            tips: [
                b('المساعد بيشتغل بنفس صلاحياتك، فما بيشوف إلا اللي بتقدر تشوفه.', 'The assistant works with your own permissions, so it only sees what you can see.'),
                b('كل مستخدم له ذاكرة محفوظة خاصة فيه.', 'Each user has their own saved memory.'),
            ],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'tasks',
            paths: ['/app/task-management'],
            href: '/app/task-management',
            title: b('بدي أوزع مهام على الفريق وأتابعها', 'I want to assign tasks to my team and follow them'),
            benefit: b('كل واحد بيعرف شو عليه، وإنت بتشوف شو انجز وشو متأخر.', 'Everyone knows what is on their plate, and you see what is done and what is late.'),
            steps: [
                b('افتح "إدارة المهام" من القائمة الجانبية.', 'Open "Task management" from the side menu.'),
                b('اضغط "إضافة مهمة جديدة" واكتب عنوانها وتفاصيلها وعيّنها لموظف.', 'Click "Add new task", type its title and details and assign it to someone.'),
                b('لتجميع مهام شغل واحد اضغط "مشروع جديد"، واكتب "اسم المشروع" و"وصف المشروع" و"تاريخ البدء" و"تاريخ الاستحقاق".', 'To group tasks of one job click "New project" and type its name, description, start date and due date.'),
                b('تنقل بين "لوحة المهام" و"قائمة المهام" حسب ما بترتاح.', 'Switch between the task board and the task list as you prefer.'),
                b('"الفريق وعبء العمل" بيبين كم مهمة على كل شخص. وللفرق اضغط "إنشاء فريق جديد".', '"Team and workload" shows how many tasks each person has. For teams click "Create new team".'),
            ],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'marketplace',
            paths: ['/app/marketplace'],
            href: '/app/marketplace',
            title: b('بدي أضيف أداة إضافية لنظامي', 'I want to add an extra tool to my system'),
            benefit: b('بتفعّل أدوات جاهزة (تقارير، تذكيرات...) بدون ما تطلب تطوير خاص.', 'Switch on ready-made tools (reports, reminders...) without asking for custom development.'),
            steps: [
                b('افتح "متجر الأدوات" (متاح للمالك والمدير).', 'Open "Tools marketplace" (available to the owner and admins).'),
                b('ابحث عن الأداة من خانة "ابحث عن أداة…" أو تصفح "كل الأنظمة" و"مميزة".', 'Find a tool with the search box or browse all systems and featured.'),
                b('اضغط "استكشف الأداة" أو "التفاصيل" لتشوف شو بتعمل والصلاحيات اللي بتطلبها (مثلاً قراءة الفواتير والذمم).', 'Click "Explore tool" or "Details" to see what it does and the permissions it asks for (e.g. reading invoices).'),
                b('اختر الخطة (مجاني، مرة واحدة، أو اشتراك) وفعّلها.', 'Choose a plan (free, one-time or subscription) and activate it.'),
            ],
            tips: [b('حالة الأداة بتبين إذا "مفعّلة" أو "معطّلة" أو "مقفلة حسب خطتك" أو "تتطلب ترقية" أو في "تحديث متاح".', 'The tool status shows whether it is active, disabled, locked by your plan, needs an upgrade, or has an update available.')],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'notifications',
            paths: ['/app/notifications', '/app/settings/notifications'],
            href: '/app/notifications',
            title: b('بدي أتحكم بالإشعارات اللي بتوصلني', 'I want to control which notifications reach me'),
            benefit: b('بتشوف المهم بس: مخزون ناقص، دفعات، قرارات تنتظر موافقتك، ورسائل.', 'See only what matters: low stock, payments, decisions waiting for you, and messages.'),
            steps: [
                b('افتح "الإشعارات" (أو اضغط الجرس بالشريط العلوي).', 'Open "Notifications" (or click the bell in the top bar).'),
                b('الإشعارات مقسّمة: المخزون، المدفوعات، النشاط والقرارات، الرسائل.', 'Notifications are grouped: inventory, payments, activity and decisions, messages.'),
                b('اضغط "عرض الإشعارات الفردية" لتشوف كل إشعار لحاله، أو "عرض كل الإشعارات".', 'Click "Show individual notifications" to see each one, or "Show all notifications".'),
                b('لتغيير شو بيوصلك افتح "قواعد الإشعارات".', 'To change what reaches you open "Notification rules".'),
            ],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'security',
            paths: ['/app/security', '/app/profile'],
            href: '/app/security',
            title: b('بدي أحمي حسابي وأغير كلمة المرور', 'I want to protect my account and change my password'),
            benefit: b('بتتأكد إن حسابك آمن، وبتعرف مين عنده وصول لشو.', 'Make sure your account is safe and see who has access to what.'),
            steps: [
                b('افتح "مركز الأمان والوصول".', 'Open "Security and access center".'),
                b('تحت "أمان حسابك" شوف إذا بريدك "موثّق"، واضغط "تغيير كلمة المرور" أو "إرسال رابط استرداد".', 'Under "Your account security" check whether your email is verified, and click "Change password" or "Send recovery link".'),
                b('"حالة الحماية" بتبين إعدادات مثل "إجبار تغيير الكلمة في أول دخول" و"تدقيق العمليات الحساسة".', '"Protection status" shows settings like "Force password change at first login" and "Sensitive action audit".'),
                b('"صلاحيتك الحالية" بتبين دورك بالنظام (مالك، مدير، مشرف، محاسب، موظف).', '"Your current access" shows your role (owner, manager, supervisor, accountant, employee).'),
            ],
            audience: ['shop', 'factory', 'accountant'],
        },
        {
            id: 'warranties',
            paths: ['/app/products/warranties'],
            href: '/app/products/warranties',
            title: b('بدي أتابع ضمانات المنتجات اللي بعتها', 'I want to follow warranties on the products I sold'),
            benefit: b('بتعرف مين ضمانه لسا ساري ومين قدّم مطالبة.', 'Know whose warranty is still valid and who made a claim.'),
            steps: [
                b('افتح "الضمانات" من صفحة المخزون.', 'Open "Warranties" from the inventory page.'),
                b('الجدول بيبين المنتج والعميل ورقم الفاتورة والرقم التسلسلي وتاريخ بداية الضمان ونهايته وعدد المطالبات.', 'The table shows product, customer, invoice number, serial number, start and end dates and number of claims.'),
            ],
            audience: ['shop'],
        },
    ],
};
