import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { useState } from 'react';

/**
 * Give one workspace extra free days; a reason is required and audited.
 */
export function GiftDaysDialog({ organizationId, organizationName, endsAt, onClose, onDone }: {
    organizationId: number;
    organizationName: string;
    endsAt: string | null;
    onClose: () => void;
    onDone: () => void;
}) {
    const locale = useLocale();
    const ar = locale === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [days, setDays] = useState('7');
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const input = 'mt-1.5 min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm outline-none focus:border-sky-500 dark:border-slate-700 dark:bg-slate-950';

    async function submit(): Promise<void> {
        setBusy(true);
        setError('');

        try {
            await apiRequest(`/admin/organizations/${organizationId}/gift-days`, { method: 'POST', body: JSON.stringify({ days: Number(days), reason }) });
            onDone();
        } catch (failure) {
            const details = failure instanceof ApiError ? Object.values(failure.errors).flat().join(' ') : '';
            setError(details || (failure instanceof Error ? failure.message : text('تعذر التنفيذ.', 'Could not complete.')));
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="fixed inset-0 z-50 flex overflow-y-auto bg-slate-950/60 p-4" role="dialog" aria-modal="true">
            <form className="m-auto w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl dark:bg-slate-900" onSubmit={event => { event.preventDefault(); void submit(); }}>
                <h2 className="text-lg font-black">{text('أيام هدية', 'Gift free days')} — {organizationName}</h2>
                <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    {text('الوصول الحالي ينتهي:', 'Current access ends:')} {endsAt ? new Date(endsAt).toLocaleDateString(locale) : text('لا يوجد اشتراك (سيبدأ تجريبي جديد)', 'no subscription (a new trial will start)')}.
                    {' '}{text('الأيام تُضاف من تاريخ الانتهاء، أو من اليوم إذا انتهى.', 'Days are added to the end date, or from today if it already ended.')}
                </p>
                <label className="mt-4 block text-xs font-bold">{text('عدد الأيام', 'Days')}<input type="number" min={1} max={365} required value={days} onChange={event => setDays(event.target.value)} className={input} /></label>
                <label className="mt-3 block text-xs font-bold">{text('السبب (يُسجَّل بسجل العمليات)', 'Reason (recorded in the audit log)')}<textarea required minLength={3} maxLength={300} rows={2} value={reason} onChange={event => setReason(event.target.value)} className={`${input} py-2`} /></label>
                {error && <p role="alert" className="mt-3 text-sm font-semibold text-red-600">{error}</p>}
                <div className="mt-5 flex gap-2">
                    <button type="submit" disabled={busy} className="inline-flex min-h-10 items-center rounded-xl bg-sky-500 px-4 text-sm font-bold text-white disabled:opacity-50">{text('منح الأيام', 'Gift days')}</button>
                    <button type="button" onClick={onClose} className="inline-flex min-h-10 items-center rounded-xl border border-slate-200 px-4 text-sm font-bold dark:border-slate-700">{text('إلغاء', 'Cancel')}</button>
                </div>
            </form>
        </div>
    );
}
