import type { Bilingual, GuideEntry } from '../types';
import { b } from './helpers';

// Keep platform instructions out of the customer-facing guide and search results.
const instructions: Record<string, [Bilingual, Bilingual, Bilingual]> = {
    overview: [
        b('نظرة عامة', 'Overview'),
        b('راجع أعداد المؤسسات والمستخدمين والاشتراكات.', 'Review organization, user and subscription counts.'),
        b('افتح القسم المرتبط بالمؤشر لمراجعة السجلات.', 'Open the relevant section to inspect records.'),
    ],
    users: [
        b('المستخدمون', 'Users'),
        b('ابحث بالبريد وتأكد من هوية المستخدم.', 'Search by email and verify identity.'),
        b('راجع المساحات المرتبطة به وحالة الحساب قبل أي تعديل.', 'Review memberships and account status before editing.'),
    ],
    organizations: [
        b('المؤسسات', 'Organizations'),
        b('حدّد المؤسسة بالاسم وراجع المالك.', 'Find the organization and check its owner.'),
        b('تحقق من حالة الاشتراك قبل تغيير الوصول.', 'Check subscription status before changing access.'),
    ],
    subscriptions: [
        b('الاشتراكات', 'Subscriptions'),
        b('حدّد المؤسسة وراجع الباقة ومدة الاشتراك.', 'Verify the organization, plan and term.'),
        b('طابق تاريخ الانتهاء وسجل الدفع قبل التجديد.', 'Check expiry and payments before renewal.'),
    ],
    plans: [
        b('الباقات', 'Plans'),
        b('راجع السعر والعملة والسعات لكل باقة.', 'Review price, currency and capacity.'),
        b('تحقق من المزايا المتأثرة قبل حفظ التغييرات.', 'Verify affected features before saving.'),
    ],
    'manual-payments': [
        b('الدفعات اليدوية', 'Manual payments'),
        b('طابق الإثبات مع المؤسسة والمبلغ والعملة.', 'Match proof with the organization, amount and currency.'),
        b('تأكد من عدم تكرار المرجع قبل الموافقة أو الرفض.', 'Check for duplicate references before deciding.'),
    ],
    releases: [
        b('الإصدارات', 'Releases'),
        b('جهّز نص الإصدار وراجع اللغة والجمهور.', 'Review the release text, language and audience.'),
        b('تحقّق من الموعد وحالة النشر قبل الإعلان.', 'Check timing and publication status before announcing.'),
    ],
    promotions: [
        b('العروض', 'Promotions'),
        b('حدّد رمز العرض ونوع الخصم والفترة.', 'Check the promotion code, discount and dates.'),
        b('راجع القيود والباقات المؤهلة قبل التفعيل.', 'Check restrictions and eligible plans before activation.'),
    ],
    tools: [
        b('متجر الأدوات', 'Tools marketplace'),
        b('اختر الأداة والإصدار وراجع الملفات والصلاحيات.', 'Choose a tool and release and review files and permissions.'),
        b(
            'جرّب المعاينة وراجع دليل المتجر قبل نشر الإصدار.',
            'Test the preview and read the marketplace guide before publishing.',
        ),
    ],
    team: [
        b('فريق المنصة', 'Platform team'),
        b('اختر الموظف وتحقق من المؤسسات المسندة إليه.', 'Check the staff member and assigned organizations.'),
        b('راجع العمولات والتسويات السابقة قبل صرف الراتب.', 'Check commissions and prior adjustments before payroll.'),
    ],
    website: [
        b('صفحات الموقع', 'Website pages'),
        b('اختر الصفحة وراجع محتوى اللغتين.', 'Choose a page and review both languages.'),
        b('تحقق من النصوص والروابط قبل نشر التغيير.', 'Check copy and links before publishing.'),
    ],
    seo: [
        b('ظهور الموقع', 'Search visibility'),
        b('راجع عنوان الصفحة ووصفها.', 'Review the page title and description.'),
        b(
            'طابق الوصف مع المحتوى الفعلي ثم راجع الصفحة العامة.',
            'Match the description to the content and verify the public page.',
        ),
    ],
    contacts: [
        b('صندوق التواصل', 'Contact inbox'),
        b('افتح الرسالة وتحقق من بيانات المرسل.', 'Open a message and verify the sender.'),
        b('راجع حالة المتابعة قبل الرد لتجنّب تكرار التواصل.', 'Check follow-up status before responding.'),
    ],
    notifications: [
        b('الإشعارات', 'Notifications'),
        b('راجع تاريخ النشاط ونوعه والجهة المعنية.', 'Review the time, activity type and affected party.'),
        b('تحقق من السجل الأصلي قبل اتخاذ إجراء.', 'Check the source record before acting.'),
    ],
    system: [
        b('صحة النظام', 'System health'),
        b('راجع نتائج الفحص والوقت المسجل.', 'Review checks and their timestamps.'),
        b('حدّد الخدمة المتأثرة وتحقق من زوال التنبيه بعد المعالجة.', 'Identify the affected service and verify recovery.'),
    ],
    admins: [
        b('مسؤولو المنصة', 'Platform admins'),
        b('طابق بريد المسؤول مع هويته.', 'Confirm the administrator’s identity and email.'),
        b('امنحه الأقسام التي يحتاجها فقط وراجعها قبل الحفظ.', 'Grant only necessary sections and review before saving.'),
    ],
    features: [
        b('المزايا والصلاحيات', 'Features and permissions'),
        b('حدّد الميزة ونطاق التغيير.', 'Choose the feature and scope.'),
        b(
            'تحقق من الباقات والمستخدمين المتأثرين قبل التفعيل أو التعطيل.',
            'Check affected plans and users before toggling access.',
        ),
    ],
    restore: [
        b('الاستعادة', 'Restore'),
        b('طابق المؤسسة والسجل وتاريخ الحذف.', 'Match the organization, record and deletion date.'),
        b('تأكد من عدم وجود نسخة بديلة قبل الاستعادة.', 'Check for a replacement before restoring.'),
    ],
    settings: [
        b('إعدادات المنصة', 'Platform settings'),
        b('راجع القيمة الحالية وحدّد أثرها على المؤسسات.', 'Review the current value and its impact on organizations.'),
        b('غيّر الإعداد المطلوب وتحقق من النتيجة بعد الحفظ.', 'Change the intended setting and verify the result.'),
    ],
    onboarding: [
        b('إنشاء مساحة عمل', 'Create a workspace'),
        b('اكتب اسم المؤسسة وراجع بيانات النشاط.', 'Enter the business name and check organization details.'),
        b(
            'راجع العملة والإعدادات المتاحة قبل بدء إدخال الحركات.',
            'Review available settings and currency before entering transactions.',
        ),
    ],
};

export function adminGuide(section: string): GuideEntry {
    const [title, first, second] = instructions[section] ?? instructions.overview;
    return {
        id: 'help-' + section,
        title,
        paths: [],
        href: '',
        benefit:
            section === 'onboarding'
                ? b('جهّز مساحة مستقلة لمؤسستك.', 'Prepare your business workspace.')
                : b('هذه التعليمات خاصة بإدارة المنصة.', 'These instructions apply to platform administration.'),
        steps: [first, second],
    };
}
