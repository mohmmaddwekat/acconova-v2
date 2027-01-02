import { useState } from 'react';
import { apiRequest, ApiError } from '@/lib/http';
import { formatAmount } from '@/pages/Reports/periods';
import type { CostCorrection, Statement } from './IncomeStatement';

type Item = NonNullable<Statement['estimate']>['items'][number];

export function CostReview({ data, ar }: { data: Statement; ar: boolean }) {
    const t = (arabic: string, english: string) => ar ? arabic : english;
    const items = data.estimate?.items ?? [];
    const history = data.cost_corrections ?? [];
    const latest = new Map(history.map(row => [row.reference, row]));
    const [selected, setSelected] = useState<Item | CostCorrection | null>(null);
    const [price, setPrice] = useState('');
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const undo = selected !== null && 'unit_cost' in selected;
    const valid = reason.trim().length >= 5 && (undo || (Number.isFinite(Number(price)) && Number(price) > 0));
    const label = (item: Item) => {
        switch (item.source) {
            case 'recipe': return t('وصفة التصنيع الحالية', 'Current recipe');
            case 'production': return t('تكلفة مواد الإنتاج', 'Production materials') + ' ' + item.material_period;
            case 'previous_invoice': return t('فاتورة سابقة', 'Earlier invoice') + ' ' + item.source_invoice;
            case 'product': return t('بطاقة المنتج الحالية', 'Current product');
            case 'unlinked': return t('المنتج غير مرتبط بالفاتورة', 'Unlinked product');
            case 'unit_mismatch': return t('وحدة المنتج تختلف عن وحدة البيع', 'Unit mismatch') + ' · ' + item.product_unit;
            case 'incomplete_recipe': return t('تكلفة مواد الوصفة ناقصة', 'Incomplete recipe costs');
            case 'missing_materials': return t('تكلفة المواد غير متوفرة في سجل الإنتاج', 'Production materials missing');
            default: return t('لا توجد تكلفة موثقة', 'No documented cost');
        }
    };
    const choose = (item: Item | CostCorrection) => {
        setSelected(item);
        setPrice('');
        setReason('');
        setError('');
    };
    async function save() {
        if (!selected || !valid || busy) return;
        setBusy(true);
        setError('');
        try {
            await apiRequest('/api/reports/cost-corrections', {
                method: 'POST',
                body: JSON.stringify({
                    from: data.from, to: data.to, currency: data.currency,
                    reference: selected.reference, fingerprint: selected.fingerprint,
                    unit_cost: undo ? null : price, expected_id: latest.get(selected.reference)?.id ?? null,
                    reason: reason.trim(),
                }),
            });
            const target = '/app/reports/income-statement?from=' + data.from + '&to=' + data.to + '#cost-review';
            if (window.location.pathname + window.location.search === target.split('#')[0]) {
                window.location.hash = 'cost-review';
                window.location.reload();
            } else {
                window.location.assign(target);
            }
        } catch (failure) {
            setError(failure instanceof ApiError ? Object.values(failure.errors).flat()[0] ?? failure.message : t('تعذر حفظ التصحيح.', 'Could not save correction.'));
            setBusy(false);
        }
    }
    if (!items.length && !history.length) return null;
    return <section id="cost-review" className="mt-4 scroll-mt-24 rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 text-sm">
        <h2 className="text-base font-bold">{t('مراجعة تكاليف البيع', 'Sales cost review')}</h2>
        <p className="mt-2 text-[var(--ac-text-muted)]">{t('التكاليف المقترحة تقديرية. اعتمد تكلفة المواد للوحدة فقط بناءً على فاتورة شراء أو سجل إنتاج أو مستند موثوق. التصحيح يُحفظ في تقارير الإدارة مع سجل تدقيق ولا يرحّل قيودًا للأستاذ.', 'Suggested costs are estimates. Confirm materials per unit using a purchase invoice, production record or other evidence. Corrections affect management reports with an audit history and do not post ledger entries.')}</p>
        <div className="mt-3 divide-y divide-[var(--ac-line)]">
            {items.map(item => <div key={item.reference} className="flex flex-wrap items-center justify-between gap-3 py-3">
                <div><strong>{item.name}</strong> · <bdi>{item.number} · {item.quantity} {item.unit}</bdi>
                    <p className="text-xs text-[var(--ac-text-muted)]">{label(item)} · {item.price === null ? t('ناقص', 'Missing') : formatAmount(item.price) + ' ' + data.currency}</p>
                </div>
                {data.can_correct_costs && <button type="button" disabled={busy} onClick={() => choose(item)} className="rounded-lg border border-[var(--ac-line)] px-3 py-2 font-bold text-[var(--ac-accent)]">{t('اعتماد تكلفة موثقة', 'Confirm documented cost')}</button>}
            </div>)}
        </div>
        {selected && <div className="my-3 grid gap-3 rounded-xl bg-[var(--ac-surface-soft)] p-4">
            <strong>{undo ? t('إلغاء التصحيح المحفوظ', 'Revoke saved correction') : t('اعتماد تكلفة المواد للوحدة', 'Confirm material unit cost')}</strong>
            {!undo && <label>{t('تكلفة الوحدة', 'Unit cost')} ({data.currency})
                <input type="number" min="0.00000001" step="any" value={price} onChange={e => setPrice(e.target.value)} disabled={busy} className="mt-1 block w-full rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] p-2" />
            </label>}
            <label>{t('مصدر التكلفة أو سبب الإلغاء', 'Evidence or reason for revocation')}
                <textarea maxLength={1000} value={reason} onChange={e => setReason(e.target.value)} disabled={busy} className="mt-1 block w-full rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] p-2" />
            </label>
            {error && <p role="alert" className="text-[var(--ac-danger)]">{error}</p>}
            <div className="flex gap-3">
                <button type="button" disabled={!valid || busy} onClick={() => void save()} className="rounded-lg bg-[var(--ac-accent)] px-4 py-2 font-bold text-white disabled:opacity-50">{busy ? t('جارٍ الحفظ…', 'Saving…') : t('حفظ في سجل التدقيق', 'Save with audit trail')}</button>
                <button type="button" disabled={busy} onClick={() => setSelected(null)}>{t('إلغاء', 'Cancel')}</button>
            </div>
        </div>}
        {history.length > 0 && <details className="mt-3 border-t border-[var(--ac-line)] pt-3">
            <summary className="cursor-pointer font-bold">{t('سجل التدقيق', 'Audit history')} · {history.length}</summary>
            {[...history].reverse().map(row => <div key={row.id} className="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--ac-line)] py-3">
                <div><strong>{row.document_number} · {row.unit_cost === null ? t('تم الإلغاء', 'Revoked') : formatAmount(Number(row.unit_cost)) + ' ' + data.currency}</strong>
                    <p>{row.reason}</p><p className="text-xs text-[var(--ac-text-muted)]">{row.author} · {row.created_at}</p></div>
                {data.can_correct_costs && row.unit_cost !== null && latest.get(row.reference)?.id === row.id && <button type="button" disabled={busy} className="text-[var(--ac-accent)] underline" onClick={() => choose(row)}>{t('إلغاء التصحيح', 'Revoke')}</button>}
            </div>)}
        </details>}
    </section>;
}
