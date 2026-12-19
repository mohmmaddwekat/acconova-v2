import { t } from './i18n';

export function noticeTitle(
    notice: { kind: string },
    ar: boolean,
): string {
    const titles: Record<
        string,
        [string, string]
    > = {
        mention: ['تم ذكرك في سجل داخلي', 'You were mentioned'],
        follow_up_due: ['موعد متابعة مستحق', 'Follow-up reminder due'],
        approval_required: ['موافقة مطلوبة', 'Approval required'],
        approval_approved: ['تمت الموافقة', 'Approval approved'],
        approval_rejected: ['تم رفض الموافقة', 'Approval rejected'],
        approval_progress: ['تقدم في الموافقة', 'Approval progress'],
        inventory_expiry: ['تنبيه صلاحية مخزون', 'Inventory expiry alert'],
        contract_expiry: ['تنبيه انتهاء عقد', 'Contract expiry alert'],
        proc_contract_soon: ['اقترب انتهاء عقد مشتريات', 'Procurement contract ending soon'],
        proc_contract_due: ['ينتهي عقد مشتريات اليوم', 'Procurement contract ends today'],
        proc_contract_overdue: ['عقد مشتريات نشط منتهي التاريخ', 'Active procurement contract past end date'],
        proc_obligation_soon: ['التزام عقد قريب', 'Contract obligation due soon'],
        proc_obligation_due: ['التزام عقد مستحق اليوم', 'Contract obligation due today'],
        proc_obligation_overdue: ['التزام عقد متأخر', 'Contract obligation overdue'],
        document_expiry: ['تنبيه انتهاء وثيقة', 'Document expiry alert'],
        scheduled_report_ready: ['تقرير مجدول جاهز', 'Scheduled report ready'],
        low_stock: ['مخزون منخفض', 'Low stock'],
        out_of_stock: ['نفاد مخزون', 'Out of stock'],
        payment_due: ['دفعة مستحقة', 'Payment due'],
        payment_soon: ['دفعة قريبة', 'Payment due soon'],
        payment_recorded: ['تم تسجيل دفعة', 'Payment recorded'],
        collection_alert: ['عميل متأخر بالدفع', 'Customer late on payment'],
        product_update: ['جديد في AccoNova', 'New in AccoNova'],
    };

    if (titles[notice.kind]) {
        return ar
            ? titles[notice.kind][0]
            : titles[notice.kind][1];
    }

    const translated =
        t(
            `notifications.kind.${notice.kind}` as Parameters<typeof t>[0],
        );

    return translated ===
        `notifications.kind.${notice.kind}`
        ? notice.kind.replaceAll('_', ' ')
        : translated;
}


type NotificationData = Record<string, unknown> | null | undefined;

function firstText(data: NotificationData, keys: string[]): string {
    for (const key of keys) {
        const value = data?.[key];
        if (typeof value === 'string' && value.trim()) return value.trim();
        if (typeof value === 'number' && Number.isFinite(value)) return String(value);
    }
    return '';
}

export function notificationDisplay(notice: { kind: string; data?: NotificationData }, ar: boolean) {
    const kind = noticeTitle(notice, ar);
    if (notice.kind === 'product_update') {
        const phase = notice.data?.phase === 'coming_soon' ? (ar ? 'قريباً: ' : 'Coming soon: ') : '';
        const title = firstText(notice.data, [ar ? 'title_ar' : 'title_en', 'title_en', 'title_ar']);
        const body = firstText(notice.data, [ar ? 'body_ar' : 'body_en', 'body_en', 'body_ar']);

        return { title: kind, name: phase + title, detail: body, amount: '' };
    }

    const name = firstText(notice.data, ['name', 'title', 'subject', 'label', 'product_name', 'party_name', 'party', 'document_number', 'number']);
    const detail = notice.kind === 'collection_alert'
        ? collectionAlertDetail(notice.data, ar)
        : firstText(notice.data, ['detail', 'body', 'message', 'description', 'reason', 'summary', 'notes']);
    const rawAmount = firstText(notice.data, ['amount']);
    const amount = notice.kind === 'collection_alert' && rawAmount !== '' && Number.isFinite(Number(rawAmount))
        ? (ar ? 'المتأخر: ' : 'Overdue: ') + Number(rawAmount).toLocaleString(ar ? 'ar' : 'en', { maximumFractionDigits: 2 })
        : rawAmount;
    return { title: kind, name: name && name !== kind ? name : '', detail: detail && detail !== name && detail !== kind ? detail : '', amount };
}

const collectionReasons: Record<string, [string, string]> = {
    overdue: ['متأخر عن الدفع', 'Overdue'],
    stopped_paying: ['توقّف عن الدفع', 'Stopped paying'],
    missed_promise: ['أخلف وعده بالدفع', 'Missed a payment promise'],
};

const collectionActions: Record<string, [string, string]> = {
    contact_customer: ['تواصل معه', 'Contact the customer'],
    follow_up_again: ['تابعه مرة ثانية', 'Follow up again'],
    ask_for_reason: ['اسأله عن سبب التوقف', 'Ask why he stopped'],
    call_about_missed_promise: ['اتصل به بخصوص الوعد', 'Call about the missed promise'],
    wait_for_promise: ['انتظر موعد وعده', 'Wait for his promised date'],
    escalate_to_manager: ['ارفع الحالة للمدير', 'Escalate to the manager'],
};

function collectionAlertDetail(data: NotificationData, ar: boolean): string {
    const reason = collectionReasons[String(data?.alert ?? '')];
    const action = collectionActions[String(data?.next_action ?? '')];
    const days = Number(data?.days_late ?? 0);
    const parts = [
        reason ? (ar ? reason[0] : reason[1]) : '',
        days > 0 ? (ar ? `${days} يوماً` : `${days} days`) : '',
        action ? (ar ? `الخطوة: ${action[0]}` : `Next: ${action[1]}`) : '',
    ];

    return parts.filter(Boolean).join(' · ');
}
