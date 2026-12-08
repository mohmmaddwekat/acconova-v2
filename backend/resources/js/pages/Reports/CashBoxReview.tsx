import { apiRequest } from '@/lib/http';
import { cashCategoryLabel } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Movement = { id: number; source: string; number: string | null; movement_day: string; party_name: string | null; category: string; method: string; notes: string | null; incoming: number | string; outgoing: number | string; running_balance: number | string };
type Adjustment = { id: number; party_id: number; number: string; side: string; direction: string; amount: string | number; adjustment_date: string; reason: string; notes: string | null; offset_group: string | null; financial_document_id: number | null; party_name: string | null };
type Page<T> = { data: T[]; current_page: number; last_page: number; total: number };
type Review = { statement: Page<Movement>; adjustments: Page<Adjustment>; possible_incoming: number; possible_outgoing: number; can_receive: boolean; can_pay: boolean };

const inputClass = 'min-w-0 rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] p-2 text-sm';
const buttonClass = 'rounded-lg border border-[var(--ac-line)] px-3 py-2 text-sm font-semibold disabled:opacity-40';
const panelClass = 'mt-4 min-w-0 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4';

export function CashBoxReview({ ar, from, to, currency, today, onConverted, filter, onClearFilter }: {
    ar: boolean; from: string; to: string; currency: string; today: number; onConverted: () => void;
    filter: { category?: string; method?: string; side?: string }; onClearFilter: () => void;
}) {
    const t = (a: string, e: string) => ar ? a : e;
    const money = (v: number | string) => formatAmount(Number(v)) + ' ' + currency;
    const [actual, setActual] = useState('');
    const [page, setPage] = useState(1);
    const [adjustmentPage, setAdjustmentPage] = useState(1);
    const [review, setReview] = useState<Review | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [actionError, setActionError] = useState('');
    const [selected, setSelected] = useState<Adjustment | null>(null);
    const [method, setMethod] = useState('cash');
    const [busy, setBusy] = useState(false);
    const [show, setShow] = useState<'adjustments' | 'statement'>('adjustments');
    const category = (key: string) => key === 'staff_disbursement' ? t('دفعات وسلف الموظفين', 'Staff payments and advances') : cashCategoryLabel(key, ar);
    const methodLabel = (key: string) => (({cash: t('نقداً', 'Cash'), bank_transfer: t('حوالة بنكية', 'Bank transfer'), check: t('شيك مصروف', 'Cleared cheque'), staff_unspecified: t('دفعة موظف غير محددة', 'Unspecified staff payment'), other: t('أخرى', 'Other')} as Record<string, string>)[key] ?? key);
    const filterKey = JSON.stringify(filter);
    useEffect(() => { setPage(1); setAdjustmentPage(1); }, [from, to, filterKey]);
    useEffect(() => { if (filterKey !== '{}') setShow('statement'); }, [filterKey]);
    useEffect(() => {
        const controller = new AbortController();
        const params = new URLSearchParams({from, to, page: String(page), adjustment_page: String(adjustmentPage)});
        Object.entries(filter).forEach(([key, value]) => { if (value) params.set(key, value); });
        setLoading(true);
        setError('');
        apiRequest<{data: Review}>('/api/reports/cash-box/review?' + params.toString(), {signal: controller.signal})
            .then(r => { if (!controller.signal.aborted) setReview(r.data); })
            .catch(() => { if (!controller.signal.aborted) setError(t('تعذر تحميل المراجعة.', 'Could not load review.')); })
            .finally(() => { if (!controller.signal.aborted) setLoading(false); });
        return () => controller.abort();
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [from, to, page, adjustmentPage, filterKey]);

    const eligible = (a: Adjustment) => !a.offset_group && !a.financial_document_id && (
        (a.side === 'supplier' && a.direction === 'owed_to_us' && review?.can_pay) ||
        (a.side === 'customer' && a.direction === 'we_owe' && review?.can_receive));
    const convert = async () => {
        if (!selected || busy) return;
        setBusy(true); setActionError('');
        try {
            await apiRequest('/api/reports/cash-box/review/' + selected.id + '/convert', {
                method: 'POST', body: JSON.stringify({method, amount: selected.amount, date: selected.adjustment_date, confirmed: true}),
            });
            setSelected(null);
            onConverted();
        } catch (e) {
            setActionError(e instanceof Error ? e.message : t('تعذر التحويل', 'Conversion failed'));
        } finally { setBusy(false); }
    };
    const pagination = (p: Page<unknown>, change: (n: number) => void) => <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs">
        <span>{p.total} · {p.current_page}/{Math.max(1,p.last_page)}</span>
        <div className="flex gap-2"><button className={buttonClass} disabled={p.current_page <= 1 || loading} onClick={() => change(p.current_page - 1)}>{t('السابق', 'Previous')}</button><button className={buttonClass} disabled={p.current_page >= p.last_page || loading} onClick={() => change(p.current_page + 1)}>{t('التالي', 'Next')}</button></div>
    </div>;
    return <section className={panelClass}>
        <h2 className="text-lg font-bold">{t('مراجعة ومطابقة الصندوق', 'Cash review and reconciliation')}</h2>
        <p className="mt-1 text-sm text-[var(--ac-text-muted)]">{t('راجع سبب الفرق قبل اعتماد الرصيد. لا يتم تغيير أي رقم تلقائياً.', 'Review discrepancies before trusting the balance. No amounts are changed automatically.')}</p>
        <div className="mt-3 grid gap-3 md:grid-cols-3">
            <div className="rounded-xl border border-[var(--ac-line)] p-3"><p className="text-xs">{t('السيولة المسجلة اليوم (كل الطرق)', 'Recorded liquidity today (all methods)')}</p><b dir="ltr" className="mt-1 block text-lg">{money(today)}</b></div>
            <label className="rounded-xl border border-[var(--ac-line)] p-3 text-xs">{t('السيولة الفعلية اليوم (النقد والبنوك معاً)', 'Actual total liquidity today (cash and banks combined)')}<input className={inputClass + ' mt-2 w-full'} type="number" min="0" step="0.01" value={actual} onChange={e => setActual(e.target.value)} placeholder="0.00" /></label>
            <div className="rounded-xl border border-[var(--ac-line)] p-3"><p className="text-xs">{t('فرق غير مطابق', 'Unreconciled difference')}</p><b dir="ltr" className="mt-1 block text-lg">{actual.trim() !== '' && Number.isFinite(Number(actual)) && Number(actual) >= 0 ? money(today - Number(actual)) : '—'}</b></div>
        </div>
        <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{t('المقارنة مؤقتة ولا تنشئ قيداً؛ أدخل إجمالي النقد والبنوك فقط إذا كان بنفس نطاق الرصيد المسجل.', 'This comparison is temporary and creates no accounting entry; enter actual cash and banks only if the scope matches the recorded total.')}</p>
        <div className="mt-4 flex flex-wrap gap-2 print:hidden">
            <button className={buttonClass + (show === 'adjustments' ? ' text-[var(--ac-accent)]' : '')} onClick={() => setShow('adjustments')}>{t('قيود الفروقات', 'Difference entries')}</button>
            <button className={buttonClass + (show === 'statement' ? ' text-[var(--ac-accent)]' : '')} onClick={() => setShow('statement')}>{t('كشف حركة الصندوق', 'Cash statement')}</button>
        </div>
        {loading && <p className="mt-3 text-sm">{t('جارٍ تحميل السجلات...', 'Loading records...')}</p>}
        {error && <p role="alert" className="mt-3 text-sm text-red-600">{error}</p>}
        {!loading && !error && review && (show === 'adjustments' ? <>
            <div className="mt-3 grid gap-2 sm:grid-cols-2"><div className="rounded-xl border border-[var(--ac-line)] p-3"><p className="text-xs">{t('قيود قد تكون دفعات لموردين', 'Possible supplier payments')}</p><b dir="ltr">{money(review.possible_outgoing)}</b></div><div className="rounded-xl border border-[var(--ac-line)] p-3"><p className="text-xs">{t('قيود قد تكون قبوضات عملاء', 'Possible customer receipts')}</p><b dir="ltr">{money(review.possible_incoming)}</b></div></div>
            <p className="my-3 text-xs text-[var(--ac-text-muted)]">{t('هذه احتمالات وليست دفعات مؤكدة. حوّل فقط ما دفعته أو قبضته بالفعل. المقاصات والخصومات المرتبطة بالفواتير لا تُحوّل هنا.', 'These are candidates, not confirmed payments. Convert only actual payments or receipts. Offsets and invoice-linked discounts cannot be converted here.')}</p>
            <div className="overflow-x-auto"><table className="w-full min-w-[700px] text-xs"><thead className="bg-[var(--ac-surface-soft)]"><tr>{[t('التاريخ / القيد','Date / entry'),t('الطرف','Party'),t('المبلغ','Amount'),t('السبب والملاحظات','Reason and notes'),t('الإجراء','Action')].map(h => <th key={h} className="p-2 text-start">{h}</th>)}</tr></thead><tbody>
                {review.adjustments.data.map(a => <tr key={a.id} className="border-t border-[var(--ac-line)]"><td className="p-2">{a.adjustment_date}<br/>{a.number}</td><td className="p-2"><Link href={'/app/parties/' + a.party_id} className="text-[var(--ac-accent)]">{a.party_name || '#' + a.party_id}</Link><br/>{a.side === 'supplier' ? t('مورد','Supplier') : t('عميل','Customer')}</td><td className="p-2" dir="ltr">{money(a.amount)}</td><td className="p-2 whitespace-pre-wrap">{a.reason}<br/>{a.notes}</td><td className="p-2">{eligible(a) ? <button className={buttonClass} onClick={() => {setSelected(a);setMethod('cash');setActionError('');}}>{a.side === 'supplier' ? t('تحويل إلى دفع','Convert to payment') : t('تحويل إلى قبض','Convert to receipt')}</button> : t('مراجعة فقط','Review only')}</td></tr>)}
                {!review.adjustments.data.length && <tr><td colSpan={5} className="p-4 text-center">{t('لا توجد قيود فروقات في الفترة','No difference entries in the period')}</td></tr>}
            </tbody></table></div>{pagination(review.adjustments,setAdjustmentPage)}
        </> : <>
            <p className="my-3 text-xs text-[var(--ac-text-muted)]">{t('الرصيد التراكمي يشمل كل طرق الدفع والحركات السابقة، حتى عند تصفية الجدول. ترتيب اليوم الواحد حسب نوع السجل ورقمه وليس وقت الحركة.', 'Running balance includes all methods and preceding movements even when filtered. Same-day order is by record type and ID, not time.')}</p>
            {filterKey !== '{}' && <button className={buttonClass + ' mb-2'} onClick={onClearFilter}>{t('إلغاء تصفية الحركات','Clear movement filter')}</button>}
            <div className="overflow-x-auto"><table className="w-full min-w-[720px] text-xs"><thead className="bg-[var(--ac-surface-soft)]"><tr>{[t('التاريخ','Date'),t('الحركة','Movement'),t('الطرف / الملاحظات','Party / notes'),t('مقبوض','In'),t('مدفوع','Out'),t('الرصيد','Balance')].map(h => <th key={h} className="p-2 text-start">{h}</th>)}</tr></thead><tbody>{review.statement.data.map(m => <tr key={m.source + m.id} className="border-t border-[var(--ac-line)]"><td className="p-2">{m.movement_day}</td><td className="p-2">{m.source === 'cash' ? <Link className="text-[var(--ac-accent)]" href={'/app/' + (Number(m.incoming) > 0 ? 'receipts/' : 'payments/') + m.id}>{m.number}</Link> : t('موظف','Staff')}<br/>{category(m.category)} · {methodLabel(m.method)}</td><td className="p-2">{m.party_name}<br/>{m.notes}</td>{[m.incoming,m.outgoing,m.running_balance].map((v,i) => <td key={i} dir="ltr" className="p-2 text-end tabular-nums">{money(v)}</td>)}</tr>)}{!review.statement.data.length && <tr><td colSpan={6} className="p-4 text-center">{t('لا توجد حركات','No movements')}</td></tr>}</tbody></table></div>{pagination(review.statement,setPage)}
        </>)}
        {selected && <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 grid place-items-center bg-black/50 p-4 print:hidden"><div className="w-full max-w-md rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5 text-[var(--ac-text)]">
            <h3 className="font-bold">{t('تأكيد تحويل قيد الفروقات','Confirm conversion')}</h3><p className="mt-2 text-sm">{selected.number} · {selected.party_name} · {money(selected.amount)} · {selected.adjustment_date}</p>
            <p className="mt-2 text-sm">{t('أؤكد أن المبلغ انتقل فعلياً ولم يسجل بسند آخر. سيتم إلغاء القيد القديم وإنشاء سند بنفس التاريخ والمبلغ.','I confirm money actually moved and is not recorded elsewhere. The old difference will be voided and a movement created for the same date and amount.')}</p>
            <label className="mt-3 block text-sm">{t('طريقة الدفع الفعلية','Actual payment method')}<select className={inputClass + ' mt-1 w-full'} value={method} onChange={e=>setMethod(e.target.value)} disabled={busy}><option value="cash">{t('نقداً','Cash')}</option><option value="bank_transfer">{t('حوالة بنكية','Bank transfer')}</option></select></label>
            {actionError && <p role="alert" className="mt-2 text-sm text-red-600">{actionError}</p>}
            <div className="mt-4 flex gap-2"><button className={buttonClass + ' text-[var(--ac-accent)]'} onClick={convert} disabled={busy}>{busy ? t('جارٍ الحفظ','Saving') : t('أؤكد التحويل','Confirm conversion')}</button><button className={buttonClass} disabled={busy} onClick={()=>setSelected(null)}>{t('إلغاء','Cancel')}</button></div>
        </div></div>}
    </section>;
}
