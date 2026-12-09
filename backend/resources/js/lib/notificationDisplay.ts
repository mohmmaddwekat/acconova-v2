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
        document_expiry: ['تنبيه انتهاء وثيقة', 'Document expiry alert'],
        scheduled_report_ready: ['تقرير مجدول جاهز', 'Scheduled report ready'],
        low_stock: ['مخزون منخفض', 'Low stock'],
        out_of_stock: ['نفاد مخزون', 'Out of stock'],
        payment_due: ['دفعة مستحقة', 'Payment due'],
        payment_soon: ['دفعة قريبة', 'Payment due soon'],
        payment_recorded: ['تم تسجيل دفعة', 'Payment recorded'],
    };

    if (titles[notice.kind]) {
        return ar
            ? titles[notice.kind][0]
            : titles[notice.kind][1];
    }

    const translated =
        t(
            `notifications.kind.${notice.kind}`,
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
    const name = firstText(notice.data, ['name', 'title', 'subject', 'label', 'product_name', 'party_name', 'document_number', 'number']);
    const detail = firstText(notice.data, ['detail', 'body', 'message', 'description', 'reason', 'summary', 'notes']);
    const amount = firstText(notice.data, ['amount']);
    return { title: kind, name: name && name !== kind ? name : '', detail: detail && detail !== name && detail !== kind ? detail : '', amount };
}
