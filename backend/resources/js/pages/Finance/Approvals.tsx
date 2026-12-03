import { apiRequest } from '@/lib/http';
import { AppShell } from '@/layouts/AppShell';
import { useLocale } from '@/lib/i18n';
import type { AppPageProps } from '@/types/app';
import {
    Head,
    Link,
    usePage,
} from '@inertiajs/react';
import {
    CheckCircle2,
    ShieldCheck,
    XCircle,
} from 'lucide-react';
import {
    useEffect,
    useState,
} from 'react';
import { Select } from '@/components/ui/Select';

type ApprovalRow = {
    id: number;
    subject_type: string;
    subject_id: number;
    category: string;
    status: string;
    reason: string;
    snapshot: Record<string, unknown> | null;
    requested_by: number;
    requested_by_name: string | null;
    required_approvals?: number;
    approved_count?: number;
    subject?: {
        number: string;
        kind: string;
        status: string;
        date: string;
        amount: string;
        currency: string;
        party: string | null;
        method?: string;
    } | null;
    reviewed_by_name: string | null;
    reviewed_at: string | null;
    created_at: string;
};

const money = (value: string | number | null | undefined, currency?: string): string => {
    const number = Number(value ?? 0);

    return number.toLocaleString('en', { maximumFractionDigits: 2 }) + (currency ? ' ' + currency : '');
};

export default function Approvals() {
    const ar = useLocale() === 'ar';
    const {
        workspace,
        auth,
    } = usePage<AppPageProps>().props;
    const activeOrganization =
        workspace.activeOrganization;
    const role =
        activeOrganization?.role
        ?? '';
    const isOwner = role === 'owner';
    const canReview =
        activeOrganization?.permissions
            ? activeOrganization.permissions.includes(
                'finance.approvals.review',
            )
            : [
                'owner',
                'admin',
                'manager',
            ].includes(role);

    const [
        rows,
        setRows,
    ] = useState<ApprovalRow[]>([]);
    const [
        status,
        setStatus,
    ] = useState('pending');
    const [
        loading,
        setLoading,
    ] = useState(true);
    const [
        busy,
        setBusy,
    ] = useState(false);
    const [
        error,
        setError,
    ] = useState('');

    const text = (
        arabic: string,
        english: string,
    ): string =>
        ar
            ? arabic
            : english;

    async function load(): Promise<void> {
        setLoading(true);
        setError('');

        try {
            const response =
                await apiRequest<{
                    data:
                        ApprovalRow[];
                }>(
                    '/api/approval-requests?status='
                    + encodeURIComponent(
                        status,
                    ),
                );

            setRows(
                response.data,
            );
        } catch {
            setError(
                text(
                    'تعذر تحميل طلبات الموافقة.',
                    'Approval requests could not be loaded.',
                ),
            );
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => {
        void load();
    }, [
        status,
    ]);

    async function review(
        id: number,
        decision:
            | 'approved'
            | 'rejected',
    ): Promise<void> {
        if (
            busy
            || ! canReview
        ) {
            return;
        }

        setBusy(true);
        setError('');

        try {
            await apiRequest(
                '/api/approval-requests/'
                + String(
                    id,
                ),
                {
                    method:
                        'PATCH',
                    body:
                        JSON.stringify(
                            {
                                decision,
                            },
                        ),
                },
            );

            await load();
        } catch {
            setError(
                text(
                    'تعذر تسجيل قرار الموافقة.',
                    'Approval decision could not be saved.',
                ),
            );
        } finally {
            setBusy(false);
        }
    }

    const kindName = (kind: string): string => {
        switch (kind) {
            case 'sale_invoice': return text('فاتورة بيع', 'Sales invoice');
            case 'purchase_invoice': return text('فاتورة شراء', 'Purchase invoice');
            case 'payment': return text('سند دفع', 'Payment');
            case 'receipt': return text('سند قبض', 'Receipt');
            default: return kind;
        }
    };

    const methodName = (method: string): string => {
        switch (method) {
            case 'cash': return text('نقداً', 'Cash');
            case 'bank_transfer': return text('تحويل بنكي', 'Bank transfer');
            case 'check': return text('شيك', 'Cheque');
            case 'card': return text('بطاقة', 'Card');
            default: return method;
        }
    };

    const statusName = (value: string): string => {
        switch (value) {
            case 'pending': return text('بانتظار القرار', 'Waiting for a decision');
            case 'approved': return text('تمت الموافقة', 'Approved');
            case 'rejected': return text('مرفوض', 'Rejected');
            default: return value;
        }
    };

    /** The kind of request in plain words. */
    const categoryTitle = (row: ApprovalRow): string => {
        if (row.category === 'high_value_invoice') {
            return row.subject?.kind === 'purchase_invoice' ? text('فاتورة شراء بمبلغ كبير', 'Large purchase invoice') : text('فاتورة بمبلغ كبير', 'Large invoice');
        }

        if (row.category === 'high_discount') {
            return text('خصم كبير على فاتورة بيع', 'Large discount on a sales invoice');
        }

        if (row.category === 'payment') {
            return text('دفعة صادرة تحتاج موافقة', 'Outgoing payment needs approval');
        }

        if (row.category.startsWith('custom_rule_')) {
            return text('قاعدة موافقة خاصة بك', 'Your own approval rule');
        }

        return row.category;
    };

    /** Why it stopped here, in a sentence a person can read, with the numbers. */
    const explanation = (row: ApprovalRow): string => {
        const snapshot = row.snapshot ?? {};
        const subject = row.subject;
        const number = String(snapshot.number ?? subject?.number ?? '');
        const currency = subject?.currency ?? '';

        if (row.category === 'high_value_invoice') {
            return text(
                'قيمة الفاتورة ' + number + ' هي ' + money(snapshot.total as string, currency) + '، وهذا يتجاوز الحد المسموح بلا موافقة (' + money(snapshot.threshold as string, currency) + ').',
                'Invoice ' + number + ' totals ' + money(snapshot.total as string, currency) + ', which is above the limit allowed without approval (' + money(snapshot.threshold as string, currency) + ').',
            );
        }

        if (row.category === 'high_discount') {
            return text(
                'الفاتورة ' + number + ' فيها خصم ' + String(snapshot.max_discount_percent ?? '') + '%، وهذا أعلى من الحد المسموح بلا موافقة (' + String(snapshot.threshold ?? '') + '%).',
                'Invoice ' + number + ' has a ' + String(snapshot.max_discount_percent ?? '') + '% discount, above the limit allowed without approval (' + String(snapshot.threshold ?? '') + '%).',
            );
        }

        if (row.category === 'payment') {
            const method = String(snapshot.method ?? subject?.method ?? '');
            const amount = money((snapshot.amount ?? subject?.amount) as string, currency);

            return method === 'bank_transfer'
                ? text(
                    'الدفعة ' + number + ' بمبلغ ' + amount + ' بتحويل بنكي. التحويلات البنكية الصادرة تحتاج موافقة دائماً.',
                    'Payment ' + number + ' of ' + amount + ' by bank transfer. Outgoing bank transfers always need approval.',
                )
                : text(
                    'الدفعة ' + number + ' بمبلغ ' + amount + ' (' + methodName(method) + ')، وهذا يتجاوز الحد المسموح بلا موافقة (' + money(snapshot.threshold as string, currency) + ').',
                    'Payment ' + number + ' of ' + amount + ' (' + methodName(method) + '), above the limit allowed without approval (' + money(snapshot.threshold as string, currency) + ').',
                );
        }

        return row.reason;
    };

    function subjectHref(
        row: ApprovalRow,
    ): string | null {
        if (
            row.subject_type ===
            'financial_document'
        ) {
            const kind =
                String(
                    row.snapshot?.kind
                    ?? '',
                );

            return kind ===
                'purchase_invoice'
                ? '/app/invoices/purchases/'
                    + String(
                        row.subject_id,
                    )
                : '/app/invoices/sales/'
                    + String(
                        row.subject_id,
                    );
        }

        if (
            row.subject_type ===
            'cash_movement'
        ) {
            return '/app/payments/'
                + String(
                    row.subject_id,
                );
        }

        return null;
    }

    return (
        <AppShell>
            <Head
                title={
                    text(
                        'الموافقات — AccoNova',
                        'Approvals — AccoNova',
                    )
                }
            />

            <main className="mx-auto w-full max-w-[1500px] px-3 py-5 sm:px-5 sm:py-8 lg:px-8 lg:py-10">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex items-start gap-3">
                        <div className="flex size-11 items-center justify-center rounded-[15px] bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]">
                            <ShieldCheck
                                size={
                                    18
                                }
                            />
                        </div>

                        <div>
                            <h1 className="text-2xl font-semibold tracking-[-0.04em] sm:text-3xl">
                                {text(
                                    'مركز الموافقات',
                                    'Approval center',
                                )}
                            </h1>

                            <p className="mt-2 max-w-3xl text-sm leading-6 text-[var(--ac-text-soft)]">
                                {text(
                                    'الفواتير عالية القيمة، الخصومات الكبيرة، والمدفوعات الكبيرة أو التحويلات البنكية تتوقف هنا للمراجعة قبل الاعتماد.',
                                    'High-value invoices, large discounts, and large or bank-transfer payments pause here for review before posting.',
                                )}
                            </p>
                        </div>
                    </div>

                    <Link
                        href="/app/settings?section=finance"
                        className="inline-flex h-10 items-center gap-2 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-xs font-semibold text-[var(--ac-text)] hover:bg-[var(--ac-bg-soft)]"
                    >
                        <ShieldCheck size={14} />
                        {text('إعدادات الموافقات (الحدود)', 'Approval settings (limits)')}
                    </Link>

                    <Select
                        value={
                            status
                        }
                        onChange={
                            event =>
                                setStatus(
                                    event
                                        .target
                                        .value,
                                )
                        }
                        className="h-10 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-xs"
                    >
                        <option value="pending">
                            {text(
                                'بانتظار القرار',
                                'Pending',
                            )}
                        </option>
                        <option value="approved">
                            {text(
                                'موافق عليه',
                                'Approved',
                            )}
                        </option>
                        <option value="rejected">
                            {text(
                                'مرفوض',
                                'Rejected',
                            )}
                        </option>
                        <option value="all">
                            {text(
                                'الكل',
                                'All',
                            )}
                        </option>
                    </Select>
                </div>

                {error && (
                    <div className="mt-4 rounded-[14px] border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-700">
                        {
                            error
                        }
                    </div>
                )}

                <section className="mt-6 overflow-hidden rounded-[22px] border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-[var(--ac-shadow-soft)]">
                    {loading ? (
                        <div className="p-12 text-center text-sm text-[var(--ac-text-muted)]">
                            {text(
                                'جارٍ التحميل...',
                                'Loading...',
                            )}
                        </div>
                    ) : rows.length ===
                        0 ? (
                            <div className="p-12 text-center text-sm text-[var(--ac-text-muted)]">
                                {text(
                                    'لا توجد طلبات موافقة في هذا العرض.',
                                    'No approval requests in this view.',
                                )}
                            </div>
                        ) : (
                            <div className="divide-y divide-[var(--ac-line)]">
                                {rows.map(
                                    row => {
                                        const href =
                                            subjectHref(
                                                row,
                                            );

                                        return (
                                            <div
                                                key={
                                                    row.id
                                                }
                                                className="grid gap-4 p-4 md:grid-cols-[minmax(0,1fr)_auto]"
                                            >
                                                <div>
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="rounded-full bg-[var(--ac-accent-soft)] px-3 py-1 text-xs font-bold text-[var(--ac-accent)]">
                                                            {categoryTitle(row)}
                                                        </span>

                                                        <span className={'rounded-full px-2.5 py-1 text-[11px] font-semibold ' + (row.status === 'pending' ? 'bg-amber-50 text-amber-700' : row.status === 'approved' ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700')}>
                                                            {statusName(row.status)}
                                                        </span>

                                                        <span className="text-[10px] text-[var(--ac-text-muted)]">
                                                            {text('طلب رقم ', 'Request #')}{row.id}
                                                        </span>
                                                    </div>

                                                    {row.subject && (
                                                        <div className="mt-3 grid gap-x-6 gap-y-1 rounded-[14px] bg-[var(--ac-bg-soft)] p-3 text-xs sm:grid-cols-2">
                                                            <div><span className="text-[var(--ac-text-muted)]">{text('النوع: ', 'Type: ')}</span><b>{kindName(row.subject.kind)} {row.subject.number}</b></div>
                                                            <div><span className="text-[var(--ac-text-muted)]">{text('المبلغ: ', 'Amount: ')}</span><b dir="ltr">{money(row.subject.amount, row.subject.currency)}</b></div>
                                                            <div><span className="text-[var(--ac-text-muted)]">{row.subject.kind === 'sale_invoice' || row.subject.kind === 'receipt' ? text('العميل: ', 'Customer: ') : text('الجهة: ', 'Party: ')}</span><b>{row.subject.party ?? text('بدون طرف مسجل', 'No saved party')}</b></div>
                                                            <div><span className="text-[var(--ac-text-muted)]">{text('التاريخ: ', 'Date: ')}</span><b dir="ltr">{row.subject.date}</b></div>
                                                            {row.subject.method && <div><span className="text-[var(--ac-text-muted)]">{text('الطريقة: ', 'Method: ')}</span><b>{methodName(row.subject.method)}</b></div>}
                                                        </div>
                                                    )}

                                                    <p className="mt-3 text-sm leading-6 font-semibold text-[var(--ac-text)]">
                                                        {explanation(row)}
                                                    </p>

                                                    <p className="mt-2 text-[10px] text-[var(--ac-text-muted)]">
                                                        {text(
                                                            'طلبها',
                                                            'Requested by',
                                                        )}
                                                        {' '}
                                                        {
                                                            row.requested_by_name
                                                            ?? '—'
                                                        }
                                                        {' · '}
                                                        {
                                                            row.created_at
                                                        }
                                                    </p>

                                                    {href && (
                                                        <Link
                                                            href={
                                                                href
                                                            }
                                                            className="mt-3 inline-flex min-h-9 items-center rounded-[11px] border border-[var(--ac-accent)] px-4 text-xs font-bold text-[var(--ac-accent)] hover:bg-[var(--ac-accent-soft)]"
                                                        >
                                                            {row.subject
                                                                ? text('افتح ' + kindName(row.subject.kind) + ' ' + row.subject.number + ' لتراجعها قبل القرار', 'Open ' + kindName(row.subject.kind) + ' ' + row.subject.number + ' to review before deciding')
                                                                : text('فتح السجل', 'Open record')}
                                                        </Link>
                                                    )}
                                                </div>

                                                {row.status ===
                                                    'pending'
                                                    && canReview
                                                    && !isOwner
                                                    && auth.user?.id === row.requested_by && (
                                                        <div className="flex items-center rounded-[10px] border border-amber-200 bg-amber-50 px-3 py-2 text-[9px] font-semibold text-amber-800">
                                                            {text(
                                                                'يحتاج مراجعاً آخر — لا يمكنك اعتماد طلبك بنفسك.',
                                                                'A second reviewer is required — you cannot approve your own request.',
                                                            )}
                                                        </div>
                                                    )}

                                                {row.status ===
                                                    'pending'
                                                    && canReview
                                                    && (isOwner
                                                        || auth.user?.id !== row.requested_by) && (
                                                        <div className="flex items-center gap-2">
                                                            <button
                                                                type="button"
                                                                disabled={
                                                                    busy
                                                                }
                                                                onClick={() =>
                                                                    void review(
                                                                        row.id,
                                                                        'approved',
                                                                    )
                                                                }
                                                                className="inline-flex h-9 items-center gap-1.5 rounded-[10px] bg-emerald-50 px-3 text-[10px] font-semibold text-emerald-700 disabled:opacity-50"
                                                            >
                                                                <CheckCircle2
                                                                    size={
                                                                        12
                                                                    }
                                                                />
                                                                {text(
                                                                    'موافقة',
                                                                    'Approve',
                                                                )}
                                                            </button>

                                                            <button
                                                                type="button"
                                                                disabled={
                                                                    busy
                                                                }
                                                                onClick={() =>
                                                                    void review(
                                                                        row.id,
                                                                        'rejected',
                                                                    )
                                                                }
                                                                className="inline-flex h-9 items-center gap-1.5 rounded-[10px] bg-red-50 px-3 text-[10px] font-semibold text-red-700 disabled:opacity-50"
                                                            >
                                                                <XCircle
                                                                    size={
                                                                        12
                                                                    }
                                                                />
                                                                {text(
                                                                    'رفض',
                                                                    'Reject',
                                                                )}
                                                            </button>
                                                        </div>
                                                    )}
                                            </div>
                                        );
                                    },
                                )}
                            </div>
                        )}
                </section>
            </main>
        </AppShell>
    );
}
