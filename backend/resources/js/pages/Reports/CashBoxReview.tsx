import { ApiError, apiRequest } from '@/lib/http';
import { apiErrorText, cashCategoryLabel } from '@/pages/Finance/shared';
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

export function CashBoxReview({ ar, from, to, currency, mode, onConverted, filter, onClearFilter }: {
    ar: boolean; from: string; to: string; currency: string; mode: 'adjustments' | 'statement'; onConverted: () => void;
    filter: { category?: string; method?: string; side?: string }; onClearFilter: () => void;
}) {
    const t = (a: string, e: string) => ar ? a : e;
    const money = (v: number | string) => formatAmount(Number(v)) + ' ' + currency;
    const [page, setPage] = useState(1);
    const [adjustmentPage, setAdjustmentPage] = useState(1);
    const [review, setReview] = useState<Review | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [actionError, setActionError] = useState('');
    const [similarWarning, setSimilarWarning] = useState(false);
    const [confirmedDistinct, setConfirmedDistinct] = useState(false);
    const [refreshVersion, setRefreshVersion] = useState(0);
    const [selected, setSelected] = useState<Adjustment | null>(null);
    const [checked, setChecked] = useState<Adjustment[]>([]);
    const [bulkOpen, setBulkOpen] = useState(false);
    const [method, setMethod] = useState('cash');
    const [busy, setBusy] = useState(false);
    const category = (key: string) => key === 'savings_contribution' ? t('قسط جمعية','Savings contribution') : key === 'savings_payout' ? t('استلام جمعية','Savings payout') : key === 'staff_disbursement' ? t('دفعات وسلف الموظفين', 'Staff payments and advances') : cashCategoryLabel(key, ar);
    const methodLabel = (key: string) => (({cash: t('نقداً', 'Cash'), bank_transfer: t('حوالة بنكية', 'Bank transfer'), check: t('شيك معتمد', 'Posted cheque'), staff_unspecified: t('دفعة موظف غير محددة', 'Unspecified staff payment'), other: t('أخرى', 'Other')} as Record<string, string>)[key] ?? key);
    const filterKey = JSON.stringify(filter);
    useEffect(() => { setPage(1); setAdjustmentPage(1); setChecked([]); setBulkOpen(false); setSelected(null); }, [from, to, filterKey]);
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
    }, [from, to, page, adjustmentPage, filterKey, refreshVersion]);

    const eligible = (a: Adjustment) => !a.offset_group && !a.financial_document_id && (
        (a.side === 'supplier' && a.direction === 'owed_to_us' && review?.can_pay) ||
        (a.side === 'customer' && a.direction === 'we_owe' && review?.can_receive));
    const convert = async () => {
        if (!selected || busy || (similarWarning && !confirmedDistinct)) return;
        setBusy(true); setActionError('');
        try {
            await apiRequest('/api/reports/cash-box/review/' + selected.id + '/convert', {
                method: 'POST', body: JSON.stringify({method, amount: selected.amount, date: selected.adjustment_date, confirmed: true, ...(similarWarning && confirmedDistinct ? {acknowledge_similar: true} : {})}),
            });
            setSelected(null);
            setChecked(current => current.filter(a => a.id !== selected.id));
            setRefreshVersion(v => v + 1);
            onConverted();
        } catch (e) {
            setActionError(apiErrorText(e));
            setSimilarWarning(e instanceof ApiError && (e.fieldErrorCodes.adjustment ?? []).includes('cash_review_similar_payment'));
            setConfirmedDistinct(false);
        } finally { setBusy(false); }
    };
    const pageEligible = review?.adjustments.data.filter(eligible) ?? [];
    const allPageChecked = pageEligible.length > 0 && pageEligible.every(a => checked.some(c => c.id === a.id));
    const checkedIncoming = checked.filter(a => a.side === 'customer').reduce((sum, a) => sum + Number(a.amount), 0);
    const checkedOutgoing = checked.filter(a => a.side === 'supplier').reduce((sum, a) => sum + Number(a.amount), 0);
    const toggle = (a: Adjustment) => setChecked(current => current.some(c => c.id === a.id) ? current.filter(c => c.id !== a.id) : current.length < 100 ? [...current, a] : current);
    const togglePage = () => setChecked(current => allPageChecked ? current.filter(c => !pageEligible.some(a => a.id === c.id)) : [...current, ...pageEligible.filter(a => !current.some(c => c.id === a.id))].slice(0, 100));
    const convertBatch = async () => {
        if (busy || !checked.length || !method) return;
        setBusy(true); setActionError('');
        try {
            await apiRequest('/api/reports/cash-box/review/convert-batch', {
                method: 'POST', body: JSON.stringify({method, confirmed: true, entries: checked.map(a => ({id: a.id, amount: a.amount, date: a.adjustment_date}))}),
            });
            setBulkOpen(false); setChecked([]);
            setRefreshVersion(v => v + 1);
            onConverted();
        } catch (e) {
            setActionError(apiErrorText(e) + ' ' + t('لم يتم تحويل أي قيد من هذه المجموعة.','No entry in this batch was converted.'));
        } finally { setBusy(false); }
    };
    const pagination = (p: Page<unknown>, change: (n: number) => void) => <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs">
        <span>{p.total} · {p.current_page}/{Math.max(1,p.last_page)}</span>
        <div className="flex gap-2"><button className={buttonClass} disabled={p.current_page <= 1 || loading} onClick={() => change(p.current_page - 1)}>{t('السابق', 'Previous')}</button><button className={buttonClass} disabled={p.current_page >= p.last_page || loading} onClick={() => change(p.current_page + 1)}>{t('التالي', 'Next')}</button></div>
    </div>;
    return <section className={panelClass}>
        <h2 className="text-lg font-bold">{mode==='statement'?t('كشف حركة الصندوق','Cash statement'):t('مراجعة قيود الفروقات','Review differences')}</h2>
        <p className="mt-1 text-sm text-[var(--ac-text-muted)]">{mode==='statement'?t('الرصيد التراكمي يشمل كل طرق الدفع والحركات السابقة، حتى عند تصفية الجدول.','Running balances include all payment methods and earlier movements, even when filtered.'):t('حوّل الدفعات الفعلية غير المسجلة فقط، بعد التحقق من السند.','Convert only verified payments not already recorded.')}</p>
        {loading && <p className="mt-3 text-sm">{t('جارٍ تحميل السجلات...', 'Loading records...')}</p>}
        {error && <p role="alert" className="mt-3 text-sm text-red-600">{error}</p>}
        {!loading && !error && review && (mode === 'adjustments' ? <>
            <div className="mt-3 grid gap-2 sm:grid-cols-2"><div className="rounded-xl border border-[var(--ac-line)] p-3"><p className="text-xs">{t('قيود قد تكون دفعات لموردين', 'Possible supplier payments')}</p><b dir="ltr">{money(review.possible_outgoing)}</b></div><div className="rounded-xl border border-[var(--ac-line)] p-3"><p className="text-xs">{t('قيود قد تكون قبوضات عملاء', 'Possible customer receipts')}</p><b dir="ltr">{money(review.possible_incoming)}</b></div></div>
            <p className="my-3 text-xs text-[var(--ac-text-muted)]">{t('هذه احتمالات وليست دفعات مؤكدة. حوّل فقط ما دفعته أو قبضته بالفعل. المقاصات والخصومات المرتبطة بالفواتير لا تُحوّل هنا.', 'These are candidates, not confirmed payments. Convert only actual payments or receipts. Offsets and invoice-linked discounts cannot be converted here.')}</p>
            <div className="mb-3 rounded-xl border border-[var(--ac-line)] p-3 print:hidden">
                <div className="flex flex-wrap items-center gap-2">
                    <button type="button" className={buttonClass} disabled={!pageEligible.length || busy || (!allPageChecked && checked.length >= 100)} onClick={togglePage}>{allPageChecked ? t('إلغاء تحديد الصفحة','Deselect page') : t('تحديد جميع القيود القابلة للتحويل في الصفحة','Select all eligible on this page')}</button>
                    <button type="button" className={buttonClass} disabled={!checked.length || busy} onClick={() => setChecked([])}>{t('إلغاء التحديد','Clear selection')}</button>
                    <button type="button" className={buttonClass + ' text-[var(--ac-accent)]'} disabled={!checked.length || busy} onClick={() => {setMethod('');setActionError('');setBulkOpen(true);}}>{t('تحويل كامل المبالغ المحددة','Convert full selected amounts')} ({checked.length})</button>
                </div>
                <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{t('يمكن التحديد من أكثر من صفحة، بحد 100 قيد لكل عملية. لا تحدد الخصومات أو فروقات الأسعار الحقيقية.', 'Select across pages, up to 100 per batch. Do not select genuine discounts or price differences.')}</p>
                <p className="mt-2 text-sm">{t('قبوضات محددة: ','Selected receipts: ')}<b dir="ltr">{money(checkedIncoming)}</b> · {t('مدفوعات محددة: ','Selected payments: ')}<b dir="ltr">{money(checkedOutgoing)}</b></p>
            </div>
            <div className="overflow-x-auto"><table className="w-full min-w-[700px] text-xs"><thead className="bg-[var(--ac-surface-soft)]"><tr><th className="p-2"><input type="checkbox" aria-label={t('تحديد الصفحة','Select page')} checked={allPageChecked} disabled={!pageEligible.length || busy || (!allPageChecked && checked.length >= 100)} onChange={togglePage}/></th>{[t('التاريخ / القيد','Date / entry'),t('الطرف','Party'),t('المبلغ','Amount'),t('السبب والملاحظات','Reason and notes'),t('الإجراء','Action')].map(h => <th key={h} className="p-2 text-start">{h}</th>)}</tr></thead><tbody>
                {review.adjustments.data.map(a => <tr key={a.id} className="border-t border-[var(--ac-line)]"><td className="p-2">{eligible(a) && <input type="checkbox" aria-label={t("تحديد ","Select ") + a.number} checked={checked.some(c => c.id === a.id)} disabled={busy || (checked.length >= 100 && !checked.some(c => c.id === a.id))} onChange={() => toggle(a)}/>}</td><td className="p-2">{a.adjustment_date}<br/>{a.number}</td><td className="p-2"><Link href={'/app/parties/' + a.party_id} className="text-[var(--ac-accent)]">{a.party_name || '#' + a.party_id}</Link><br/>{a.side === 'supplier' ? t('مورد','Supplier') : t('عميل','Customer')}</td><td className="p-2" dir="ltr">{money(a.amount)}</td><td className="p-2 whitespace-pre-wrap">{a.reason}<br/>{a.notes}</td><td className="p-2">{eligible(a) ? <button className={buttonClass} onClick={() => {setSelected(a);setMethod('cash');setActionError('');setSimilarWarning(false);setConfirmedDistinct(false);}}>{a.side === 'supplier' ? t('تحويل إلى دفع','Convert to payment') : t('تحويل إلى قبض','Convert to receipt')}</button> : t('مراجعة فقط','Review only')}</td></tr>)}
                {!review.adjustments.data.length && <tr><td colSpan={6} className="p-4 text-center">{t('لا توجد قيود فروقات في الفترة','No difference entries in the period')}</td></tr>}
            </tbody></table></div>{pagination(review.adjustments,setAdjustmentPage)}
        </> : <>
            <p className="my-3 text-xs text-[var(--ac-text-muted)]">{t('حركات اليوم الواحد مرتبة حسب نوع السجل ورقمه، وليس حسب الساعة.', 'Same-day entries are ordered by record type and ID, not time.')}</p>
            {filterKey !== '{}' && <button className={buttonClass + ' mb-2'} onClick={onClearFilter}>{t('إلغاء تصفية الحركات','Clear movement filter')}</button>}
            <div className="lg:max-h-[65vh] lg:overflow-auto lg:rounded-xl lg:border lg:border-[var(--ac-line)] print:max-h-none print:overflow-visible">
                <table className="block w-full text-sm lg:table print:table">
                    <thead className="sticky top-0 z-10 hidden bg-[var(--ac-surface-soft)] lg:table-header-group print:static print:table-header-group">
                        <tr>
                            {[t('التاريخ','Date'), t('الطرف والبيان','Party and description'), t('السند','Reference'), t('طريقة الدفع','Method'),
                              t('مقبوض','Received'), t('مدفوع','Paid'), t('الرصيد التراكمي','Running balance')].map((label, i) =>
                                <th key={label} className={'bg-[var(--ac-surface-soft)] px-3 py-3 font-semibold ' + (i >= 4 ? 'text-right' : 'text-start')}>
                                    {label}{i >= 4 && <small className="block font-normal">{currency}</small>}
                                </th>)}
                        </tr>
                    </thead>
                    <tbody className="block space-y-3 lg:table-row-group lg:space-y-0 print:table-row-group">
                        {review.statement.data.map(m => (
                            <tr key={m.source + ':' + m.id} className="grid grid-cols-2 items-center gap-2 rounded-xl border border-[var(--ac-line)] p-3 hover:bg-[var(--ac-surface-soft)] lg:table-row lg:border-x-0 lg:border-b-0 lg:even:bg-[var(--ac-surface-soft)] print:table-row print:break-inside-avoid">
                                <td className="whitespace-nowrap tabular-nums lg:p-3"><bdi dir="ltr">{m.movement_day}</bdi></td>
                                <td className="col-span-2 row-start-2 min-w-0 [overflow-wrap:anywhere] lg:min-w-40 lg:max-w-xs lg:p-3">
                                    <div className="font-semibold">{m.party_name || category(m.category)}</div>
                                    {m.party_name && <div className="mt-1 text-xs text-[var(--ac-text-muted)]">{category(m.category)}</div>}
                                    {m.notes && <>
                                        <details className="mt-1 text-xs print:hidden">
                                            <summary className="cursor-pointer text-[var(--ac-accent)] hover:underline">{t('الملاحظات','Notes')}</summary>
                                            <p className="mt-2 whitespace-pre-wrap leading-5">{m.notes}</p>
                                        </details>
                                        <p className="hidden whitespace-pre-wrap text-xs print:block">{m.notes}</p>
                                    </>}
                                </td>
                                <td className="text-end font-medium lg:p-3 lg:text-start">
                                    <bdi>{m.source === 'cash' ? <Link className="text-[var(--ac-accent)]" href={'/app/' + (Number(m.incoming) > 0 ? 'receipts/' : 'payments/') + m.id}>{m.number || '#' + m.id}</Link> : m.source === 'partner' ? <Link className="text-[var(--ac-accent)]" href="/app/finance/partners">{t('شريك','Partner')} #{m.id}</Link> : m.source === 'savings' ? <Link className="text-[var(--ac-accent)]" href="/app/finance/savings-groups">{t('جمعية','Savings group')} #{m.id}</Link> : t('موظف','Staff')}</bdi>
                                </td>
                                <td className="col-span-2 lg:p-3">
                                    <span className="inline-block rounded-md border border-[var(--ac-line)] bg-[var(--ac-surface)] px-2 py-1 text-xs font-medium">{methodLabel(m.method)}</span>
                                </td>
                                {[m.incoming, m.outgoing, m.running_balance].map((value, i) => (
                                    <td key={i} className={'min-w-0 border-t border-[var(--ac-line)] pt-2 font-semibold tabular-nums lg:border-0 lg:p-3 lg:text-right ' +
                                        (i === 2 ? 'col-span-2 font-bold ' : i === 0 ? 'text-emerald-700 dark:text-emerald-400 ' : 'text-red-700 dark:text-red-400 ')}>
                                        <span className="block text-xs font-normal text-[var(--ac-text-muted)] lg:hidden print:hidden">
                                            {[t('مقبوض','Received'), t('مدفوع','Paid'), t('الرصيد التراكمي','Running balance')][i]}
                                        </span>
                                        {i !== 2 && Number(value) === 0
                                            ? <span className="text-[var(--ac-text-muted)]">—</span>
                                            : <bdi dir="ltr" className="[overflow-wrap:anywhere]">{formatAmount(Number(value))}<span className="lg:hidden print:hidden"> {currency}</span></bdi>}
                                    </td>
                                ))}
                            </tr>
                        ))}
                        {!review.statement.data.length && <tr><td colSpan={7} className="p-6 text-center">{t('لا توجد حركات','No movements')}</td></tr>}
                    </tbody>
                </table>
            </div>
            {pagination(review.statement,setPage)}
        </>)}
        {bulkOpen && <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 grid place-items-center bg-black/50 p-4 print:hidden"><div className="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5 text-[var(--ac-text)]">
            <h3 className="font-bold">{t('تأكيد تحويل كامل المبالغ المحددة','Confirm full selected amounts')} ({checked.length})</h3>
            <p className="mt-2 text-sm">{t('قبوضات: ','Receipts: ')}<b dir="ltr">{money(checkedIncoming)}</b> · {t('مدفوعات: ','Payments: ')}<b dir="ltr">{money(checkedOutgoing)}</b></p>
            <div className="mt-3 max-h-44 overflow-y-auto rounded-lg border border-[var(--ac-line)] p-2 text-xs">{checked.map(a => <div key={a.id} className="flex flex-wrap justify-between gap-2 border-b border-[var(--ac-line)] p-2"><span>{a.party_name} · {a.number} · {a.adjustment_date} · {a.side === 'supplier' ? t('دفع','Payment') : t('قبض','Receipt')}</span><b dir="ltr">{money(a.amount)}</b></div>)}</div>
            <p className="mt-3 text-sm">{t('أكد فقط إن جميع المبالغ انتقلت فعلياً بنفس طريقة الدفع المختارة ولم تسجل بسند آخر. يحتفظ كل قيد بطرفه وتاريخه ومبلغه. إذا فشل أي قيد تُلغى المجموعة كلها.','Confirm only if all money actually moved using the selected method and is not recorded elsewhere. Each entry retains its party, date and amount. If any entry fails, the whole batch is rolled back.')}</p>
            <label className="mt-3 block text-sm">{t('طريقة الدفع الفعلية لكل المحدد','Actual method for every selected entry')}<select className={inputClass + ' mt-1 w-full'} value={method} onChange={e=>setMethod(e.target.value)} disabled={busy}><option value="">{t('اختر الطريقة','Choose method')}</option><option value="cash">{t('نقداً','Cash')}</option><option value="bank_transfer">{t('حوالة بنكية','Bank transfer')}</option></select></label>
            {actionError && <p role="alert" className="mt-2 text-sm text-red-600">{actionError}</p>}
            <div className="mt-4 flex gap-2"><button className={buttonClass + ' text-[var(--ac-accent)]'} onClick={convertBatch} disabled={busy || !method}>{busy ? t('جارٍ التحويل','Converting') : t('أؤكد تحويل جميع المحدد','Confirm all selected')}</button><button className={buttonClass} disabled={busy} onClick={()=>setBulkOpen(false)}>{t('إلغاء','Cancel')}</button></div>
        </div></div>}
        {selected && <div role="dialog" aria-modal="true" className="fixed inset-0 z-50 grid place-items-center bg-black/50 p-4 print:hidden"><div className="w-full max-w-md rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5 text-[var(--ac-text)]">
            <h3 className="font-bold">{t('تأكيد تحويل قيد الفروقات','Confirm conversion')}</h3><p className="mt-2 text-sm">{selected.number} · {selected.party_name} · {money(selected.amount)} · {selected.adjustment_date}</p>
            <p className="mt-2 text-sm">{t('أؤكد أن المبلغ انتقل فعلياً ولم يسجل بسند آخر. سيتم إلغاء القيد القديم وإنشاء سند بنفس التاريخ والمبلغ.','I confirm money actually moved and is not recorded elsewhere. The old difference will be voided and a movement created for the same date and amount.')}</p>
            <label className="mt-3 block text-sm">{t('طريقة الدفع الفعلية','Actual payment method')}<select className={inputClass + ' mt-1 w-full'} value={method} onChange={e=>setMethod(e.target.value)} disabled={busy}><option value="cash">{t('نقداً','Cash')}</option><option value="bank_transfer">{t('حوالة بنكية','Bank transfer')}</option></select></label>
            {actionError && <p role="alert" className="mt-2 whitespace-pre-wrap text-sm text-red-600">{actionError}</p>}
            {similarWarning && <label className="mt-3 flex items-start gap-2 rounded-lg border border-amber-500/40 p-3 text-xs"><input type="checkbox" checked={confirmedDistinct} disabled={busy} onChange={e=>setConfirmedDistinct(e.target.checked)}/>{t('راجعت السندات المذكورة وأؤكد أن هذه دفعة مختلفة انتقلت فعلياً ولم تسجل سابقاً.','I reviewed the listed movements and confirm this is a separate actual payment not previously recorded.')}</label>}
            <div className="mt-4 flex gap-2"><button className={buttonClass + ' text-[var(--ac-accent)]'} onClick={convert} disabled={busy || (similarWarning && !confirmedDistinct)}>{busy ? t('جارٍ الحفظ','Saving') : t('أؤكد التحويل','Confirm conversion')}</button><button className={buttonClass} disabled={busy} onClick={()=>setSelected(null)}>{t('إلغاء','Cancel')}</button></div>
        </div></div>}
    </section>;
}
