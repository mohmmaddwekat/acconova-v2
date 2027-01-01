import { ClosingTools } from './ClosingTools';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { formatAmount } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { Link } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';

type Month = {
    month: string;
    closed: boolean;
    can_close: boolean;
    last_event: { action: string; reason: string | null; user: string | null; at: string } | null;
};

type Review = {
    month: string;
    closed: boolean;
    unposted: Array<{ source_type: string; source_id: number; number: string; action: 'post' | 'reverse' | 'repost' }>;
    unposted_count: number;
    receivables: { matches: boolean; difference: number|null; parties: number|null };
    payables: { matches: boolean; difference: number|null; parties: number|null };
    reconciliation_unavailable_reason: string|null;
    bank_unmatched: number;
    pending_assets: number;
    ready: boolean;
};

export default function MonthClose() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);

    const [version, setVersion] = useState(0);
    const [months, setMonths] = useState<Month[]>([]);
    const [canManage, setCanManage] = useState(false);
    const [selected, setSelected] = useState<string | null>(null);
    const [review, setReview] = useState<Review | null>(null);
    const [acknowledge, setAcknowledge] = useState(false);
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    const loadMonths = useCallback(() => {
        apiRequest<{ data: { months: Month[]; can_manage: boolean } }>('/api/accounting-periods')
            .then((response) => {
                setMonths(response.data.months);
                setCanManage(response.data.can_manage);
            })
            .catch(() => setError(text('تعذّر تحميل الأشهر.', 'The months could not be loaded.')));
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(loadMonths, [loadMonths]);

    useEffect(() => {
        if (! selected) {
            setReview(null);

            return;
        }

        let cancelled = false;
        setReview(null);
        setAcknowledge(false);
        setReason('');
        setError('');

        apiRequest<{ data: Review }>('/api/accounting-periods/' + selected)
            .then((response) => ! cancelled && setReview(response.data))
            .catch(() => ! cancelled && setError(text('تعذّرت مراجعة الشهر.', 'The month could not be reviewed.')));

        return () => {
            cancelled = true;
        };
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [selected]);

    async function act(kind: 'close' | 'reopen'): Promise<void> {
        if (! selected) {
            return;
        }

        setBusy(true);
        setError('');

        try {
            const response = await apiRequest<{ data: Review }>('/api/accounting-periods/' + selected + '/' + kind, {
                method: 'POST',
                body: JSON.stringify(kind === 'close' ? { acknowledge_open_items: acknowledge } : { reason }),
            });

            setVersion(value => value + 1);
            setReview(response.data);
            setReason('');
            loadMonths();
        } catch (failure) {
            setError(failure instanceof Error ? failure.message : text('تعذّر تنفيذ العملية.', 'The action failed.'));
        } finally {
            setBusy(false);
        }
    }

    const reconciliationUrl = review ? '/app/reports/ledger-reconciliation?from=' + review.month + '-01&to=' + review.month + '-' + new Date(Number(review.month.slice(0, 4)), Number(review.month.slice(5)), 0).getDate() : '';
    const actionName = { post: text('لم يُرحَّل', 'not posted'), reverse: text('ملغى وما زال مرحَّلاً', 'cancelled but still posted'), repost: text('تغيّر بعد الترحيل', 'changed after posting') };

    const check = (ok: boolean, good: string, bad: string, href?: string) => (
        <li className="flex items-start gap-2">
            <span className={'mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold ' + (ok ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700')}>{ok ? '✓' : '!'}</span>
            <span>{ok ? good : href ? <Link href={href} className="font-semibold text-[var(--ac-accent)]">{bad}</Link> : bad}</span>
        </li>
    );

    return (
        <ReportShell
            ar={ar}
            title={text('الإقفال الشهري والسنوي', 'Month and year close')}
            question={text('راجع الشهر ثم أقفله. الشهر المقفل لا تُضاف إليه فواتير ولا دفعات ولا تُلغى منه، وإعادة فتحه تحتاج صلاحية وسبباً مسجّلاً.', 'Review the month, then close it. A closed month takes no new invoices or payments and nothing can be cancelled in it. Reopening needs permission and a recorded reason.')}
            error={error}
            hasData
        >
            {canManage && <ClosingTools key={version} changed={() => { setSelected(null); setReview(null); loadMonths(); }} select={setSelected} />}
            <section className="mt-5 grid gap-5 lg:grid-cols-[320px_1fr]">
                <ul className="space-y-2">
                    {months.map((month) => (
                        <li key={month.month}>
                            <button type="button" onClick={() => setSelected(month.month)} className={'flex w-full items-center justify-between rounded-[14px] border px-4 py-3 text-start text-sm ' + (selected === month.month ? 'border-[var(--ac-accent)] bg-[var(--ac-accent-soft)]' : 'border-[var(--ac-line)] bg-[var(--ac-surface)]')}>
                                <bdi dir="ltr" className="font-semibold">{month.month}</bdi>
                                <span className={'rounded-full px-2.5 py-0.5 text-[11px] font-bold ' + (month.closed ? 'bg-emerald-50 text-emerald-700' : 'bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]')}>
                                    {month.closed ? text('مقفل', 'Closed') : month.can_close ? text('مفتوح', 'Open') : text('جارٍ', 'In progress')}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>

                <div>
                    {! selected && <p className="rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-6 text-sm text-[var(--ac-text-muted)]">{text('اختر شهراً لتراجعه.', 'Pick a month to review it.')}</p>}

                    {selected && ! review && ! error && <p className="text-sm text-[var(--ac-text-muted)]">{text('جارٍ المراجعة…', 'Reviewing…')}</p>}

                    {review && (
                        <div className="rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5 shadow-[var(--ac-shadow-soft)]">
                            <h2 className="text-base font-bold">{text('مراجعة شهر ', 'Review of ')}<bdi dir="ltr">{review.month}</bdi></h2>

                            <ul className="mt-4 space-y-3 text-sm leading-6">
                                {check(review.unposted_count === 0, text('كل مستندات الشهر مرحَّلة للأستاذ.', 'Every document of the month is posted to the ledger.'), text(review.unposted_count + ' مستند غير مرحَّل أو تغيّر بعد الترحيل.', review.unposted_count + ' documents are not posted or changed after posting.'))}
                                {review.reconciliation_unavailable_reason ? check(false, '', review.reconciliation_unavailable_reason==='multiple_currencies'?text('مطابقة الذمم غير متاحة لوجود عملات متعددة؛ لا يعتبر الشهر جاهزاً تلقائياً.','Party reconciliation unavailable for multiple currencies; the month is not automatically ready.') : text('مطابقة الذمم غير متاحة بسبب تاريخ رصيد افتتاحي لاحق.','Party reconciliation unavailable because an opening balance is dated later.'), reconciliationUrl) : <>
                                {check(review.receivables.matches, text('ذمم العملاء تطابق الأستاذ.', 'Customer balances match the ledger.'), text('فرق في ذمم العملاء: ' + formatAmount(review.receivables.difference??0) + ' (' + review.receivables.parties + ' طرف).', 'Customer balance difference: ' + formatAmount(review.receivables.difference??0) + ' (' + review.receivables.parties + ' parties).'), reconciliationUrl)}
                                {check(review.payables.matches, text('ذمم الموردين تطابق الأستاذ.', 'Supplier balances match the ledger.'), text('فرق في ذمم الموردين: ' + formatAmount(review.payables.difference??0) + ' (' + review.payables.parties + ' طرف).', 'Supplier balance difference: ' + formatAmount(review.payables.difference??0) + ' (' + review.payables.parties + ' parties).'), reconciliationUrl)}
                                </>}
                                {check(!review.pending_assets, text('لا أقساط إهلاك معلّقة.', 'No pending depreciation.'), text('رحّل الإهلاك أولًا من سجل الأصول. عدد الأصول ', 'Post depreciation from the asset register first. Assets ') + review.pending_assets)}
                                {check(review.bank_unmatched === 0, text('كل بنود كشف البنك مطابَقة.', 'Every bank statement line is matched.'), text(review.bank_unmatched + ' بند بنكي لم يُطابَق بعد.', review.bank_unmatched + ' bank lines are still unmatched.'), '/app/finance/bank-reconciliation')}
                            </ul>

                            {review.unposted.length > 0 && (
                                <ul className="mt-4 max-h-48 space-y-1 overflow-y-auto rounded-[12px] bg-[var(--ac-surface-soft)] p-3 text-xs">
                                    {review.unposted.map((item) => <li key={item.source_type + item.source_id}>{item.number} <span className="text-[var(--ac-text-muted)]">· {actionName[item.action]}</span></li>)}
                                    {review.unposted_count > review.unposted.length && <li className="text-[var(--ac-text-muted)]">… {review.unposted_count - review.unposted.length}</li>}
                                </ul>
                            )}

                            {canManage && ! review.closed && (
                                <div className="mt-5 space-y-3 border-t border-[var(--ac-line)] pt-4">
                                    {!review.pending_assets && !review.ready && (
                                        <label className="flex items-start gap-2 text-xs text-[var(--ac-text-muted)]">
                                            <input type="checkbox" checked={acknowledge} onChange={(event) => setAcknowledge(event.target.checked)} className="mt-0.5" />
                                            {text('أقفل الشهر رغم البنود المفتوحة أعلاه.', 'Close the month even though the items above are still open.')}
                                        </label>
                                    )}
                                    <button type="button" disabled={busy || review.pending_assets > 0 || (! review.ready && ! acknowledge)} onClick={() => act('close')} className="h-10 rounded-[12px] bg-[var(--ac-accent)] px-5 text-sm font-semibold text-white disabled:opacity-40">
                                        {text('إقفال الشهر', 'Close the month')}
                                    </button>
                                </div>
                            )}

                            {canManage && review.closed && (
                                <div className="mt-5 space-y-3 border-t border-[var(--ac-line)] pt-4">
                                    <p className="text-sm font-semibold text-emerald-700">{text('هذا الشهر مقفل.', 'This month is closed.')}</p>
                                    <input value={reason} onChange={(event) => setReason(event.target.value)} placeholder={text('سبب إعادة الفتح (مطلوب)', 'Reason for reopening (required)')} className="h-10 w-full rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-sm" />
                                    <button type="button" disabled={busy || reason.trim().length < 5} onClick={() => act('reopen')} className="h-10 rounded-[12px] border border-[var(--ac-line)] px-5 text-sm font-semibold disabled:opacity-40">
                                        {text('إعادة فتح الشهر', 'Reopen the month')}
                                    </button>
                                </div>
                            )}

                            {! canManage && <p className="mt-5 text-xs text-[var(--ac-text-muted)]">{text('إقفال الشهر وإعادة فتحه للمالك والمدير فقط.', 'Only an owner or admin can close or reopen a month.')}</p>}

                            {months.find((item) => item.month === review.month)?.last_event && (
                                <p className="mt-3 text-[11px] text-[var(--ac-text-muted)]">
                                    {(() => {
                                        const event = months.find((item) => item.month === review.month)!.last_event!;

                                        return (event.action === 'closed' ? text('أُقفل', 'Closed') : text('أُعيد فتحه', 'Reopened')) + ' · ' + (event.user ?? '') + ' · ' + event.at.slice(0, 10) + (event.reason ? ' · ' + event.reason : '');
                                    })()}
                                </p>
                            )}
                        </div>
                    )}
                </div>
            </section>
        </ReportShell>
    );
}
