export type AdminEvent = {
    id: string;
    type: string;
    at: string;
    href: string;
    name: string | null;
    detail: string | null;
    amount_minor: number | null;
    currency: string | null;
};

type Copy = { ar: string; en: string };

const titles: Record<string, Copy> = {
    organization_created: { ar: 'مساحة عمل جديدة', en: 'New workspace' },
    user_registered: { ar: 'مستخدم جديد سجّل', en: 'New user signed up' },
    manual_payment_requested: { ar: 'طلب دفع يدوي بانتظار المراجعة', en: 'Manual payment request awaiting review' },
    manual_payment_confirmed: { ar: 'تم تأكيد دفعة يدوية', en: 'Manual payment confirmed' },
    contact_message: { ar: 'رسالة تواصل جديدة', en: 'New contact message' },
    payment_problem: { ar: 'مشكلة بالدفع في اشتراك', en: 'Subscription payment problem' },
    commission_earned: { ar: 'عمولة جديدة لموظف', en: 'New staff commission' },
};

/**
 * Human wording for a platform-admin feed event.
 */
export function describeAdminEvent(event: AdminEvent, ar: boolean, locale: string): { title: string; line: string } {
    const copy = titles[event.type] ?? { ar: event.type, en: event.type };
    const amount = event.amount_minor !== null && event.currency
        ? new Intl.NumberFormat(locale, { style: 'currency', currency: event.currency }).format(event.amount_minor / 100)
        : null;

    return {
        title: ar ? copy.ar : copy.en,
        line: [event.name, event.detail, amount].filter(Boolean).join(' · '),
    };
}

export function relativeTime(value: string, locale: string): string {
    const seconds = Math.round((new Date(value).getTime() - Date.now()) / 1000);
    const units: [Intl.RelativeTimeFormatUnit, number][] = [['day', 86400], ['hour', 3600], ['minute', 60]];
    const formatter = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });

    for (const [unit, size] of units) {
        if (Math.abs(seconds) >= size) {
            return formatter.format(Math.round(seconds / size), unit);
        }
    }

    return formatter.format(0, 'second');
}
