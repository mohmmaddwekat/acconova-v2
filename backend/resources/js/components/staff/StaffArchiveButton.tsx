import { ModalPortal } from '@/components/feedback/ModalPortal';
import { ApiError, apiRequest } from '@/lib/http';
import { Archive, RotateCcw, Trash2, X } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

type ArchivedStaff = {
    id: number;
    name: string;
    job_title: string | null;
    basis: string;
    archived_at: string | null;
    records: { entries: number; attendance: number; adjustments: number };
};

/**
 * The staff archive: archived employees can be brought back, or deleted for good together with every record
 * that belongs to them (salary and payment entries, attendance, adjustments).
 */
export function StaffArchiveButton({ ar, onChanged }: { ar: boolean; onChanged: () => void }) {
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const [open, setOpen] = useState(false);
    const [rows, setRows] = useState<ArchivedStaff[]>([]);
    const [loading, setLoading] = useState(false);
    const [busyId, setBusyId] = useState<number | null>(null);
    const [error, setError] = useState('');
    const [deleting, setDeleting] = useState<ArchivedStaff | null>(null);
    const [reason, setReason] = useState('');
    const [typedName, setTypedName] = useState('');

    const load = useCallback(() => {
        setLoading(true);
        apiRequest<{ data: ArchivedStaff[] }>('/api/staff-archive')
            .then((response) => setRows(response.data))
            .catch((failure) => setError(failure instanceof ApiError ? failure.message : text('تعذّر تحميل الأرشيف.', 'Could not load the archive.')))
            .finally(() => setLoading(false));
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (open) {
            setError('');
            load();
        }
    }, [open, load]);

    async function restore(row: ArchivedStaff): Promise<void> {
        setBusyId(row.id);
        setError('');

        try {
            await apiRequest('/api/staff/' + String(row.id) + '/restore', { method: 'POST' });
            setRows((current) => current.filter((item) => item.id !== row.id));
            onChanged();
        } catch (failure) {
            setError(failure instanceof ApiError ? failure.message : text('تعذّرت الاستعادة.', 'Could not restore.'));
        } finally {
            setBusyId(null);
        }
    }

    async function destroy(): Promise<void> {
        if (! deleting) {
            return;
        }

        setBusyId(deleting.id);
        setError('');

        try {
            await apiRequest('/api/staff/' + String(deleting.id) + '/permanent', {
                method: 'DELETE',
                body: JSON.stringify({ reason: reason.trim() }),
            });
            setRows((current) => current.filter((item) => item.id !== deleting.id));
            setDeleting(null);
            setReason('');
            setTypedName('');
            onChanged();
        } catch (failure) {
            setError(failure instanceof ApiError ? failure.message : text('تعذّر الحذف.', 'Could not delete.'));
        } finally {
            setBusyId(null);
        }
    }

    return (
        <>
            <button type="button" onClick={() => setOpen(true)} className="inline-flex items-center gap-2 rounded-[13px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-4 py-2 text-xs font-semibold text-[var(--ac-text)] hover:bg-[var(--ac-bg-soft)]">
                <Archive size={14} />
                {text('الأرشيف', 'Archive')}
            </button>

            {open && (
                <ModalPortal>
                    <div className="fixed inset-0 z-[120] flex items-end justify-center bg-black/40 p-0 sm:items-center sm:p-6" role="dialog" aria-modal="true">
                        <div className="max-h-[90vh] w-full max-w-2xl overflow-auto rounded-t-[26px] border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-2xl sm:rounded-[26px]">
                            <div className="flex items-center justify-between gap-3 border-b border-[var(--ac-line)] p-4">
                                <strong className="text-base">{text('أرشيف الموظفين', 'Staff archive')}</strong>
                                <button type="button" aria-label={text('إغلاق', 'Close')} onClick={() => setOpen(false)} className="flex size-9 items-center justify-center rounded-[12px] bg-[var(--ac-bg-soft)]"><X size={16} /></button>
                            </div>
                            <div className="space-y-3 p-4">
                                {error && <div className="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">{error}</div>}
                                <p className="text-xs text-[var(--ac-text-muted)]">
                                    {text('الموظف المؤرشف يختفي من القوائم. يمكنك استعادته، أو حذفه نهائياً مع كل ما سُجّل له (الرواتب والدفعات والحضور والتسويات). الحذف النهائي لا يُتراجع عنه.', 'An archived employee is hidden from the lists. You can restore them, or delete them for good with everything recorded for them (salary, payments, attendance, adjustments). A permanent deletion cannot be undone.')}
                                </p>
                                {loading && <div className="text-xs text-[var(--ac-text-muted)]">{text('جارٍ التحميل…', 'Loading…')}</div>}
                                {! loading && rows.length === 0 && <div className="rounded-xl bg-[var(--ac-bg-soft)] p-6 text-center text-xs text-[var(--ac-text-muted)]">{text('لا يوجد موظفون مؤرشفون.', 'No archived employees.')}</div>}
                                {rows.map((row) => (
                                    <div key={row.id} className="flex flex-wrap items-center justify-between gap-3 rounded-[14px] border border-[var(--ac-line)] p-3">
                                        <div className="min-w-0">
                                            <div className="truncate text-sm font-bold">{row.name}</div>
                                            <div className="text-[11px] text-[var(--ac-text-muted)]">
                                                {row.job_title ? row.job_title + ' · ' : ''}
                                                {text('سجلات: ', 'Records: ')}{row.records.entries + row.records.attendance + row.records.adjustments}
                                                {row.archived_at ? ' · ' + row.archived_at.slice(0, 10) : ''}
                                            </div>
                                        </div>
                                        <div className="flex gap-2">
                                            <button type="button" disabled={busyId === row.id} onClick={() => void restore(row)} className="inline-flex items-center gap-1.5 rounded-[12px] border border-[var(--ac-line)] px-3 py-2 text-xs font-bold disabled:opacity-50">
                                                <RotateCcw size={13} />{text('استعادة', 'Restore')}
                                            </button>
                                            <button type="button" disabled={busyId === row.id} onClick={() => { setDeleting(row); setReason(''); setTypedName(''); }} className="inline-flex items-center gap-1.5 rounded-[12px] bg-red-700 px-3 py-2 text-xs font-bold text-white disabled:opacity-50">
                                                <Trash2 size={13} />{text('حذف نهائي', 'Delete for good')}
                                            </button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                </ModalPortal>
            )}

            {deleting && (
                <ModalPortal>
                    <div className="fixed inset-0 z-[130] flex items-center justify-center bg-black/50 p-4" role="alertdialog" aria-modal="true">
                        <div className="w-full max-w-md space-y-3 rounded-[22px] border border-red-200 bg-[var(--ac-surface)] p-5 shadow-2xl">
                            <h3 className="text-base font-bold text-red-700">{text('حذف «' + deleting.name + '» نهائياً؟', 'Delete “' + deleting.name + '” for good?')}</h3>
                            <p className="text-xs leading-6 text-[var(--ac-text-muted)]">
                                {text('سيُحذف الموظف مع ', 'The employee will be deleted together with ')}
                                <b>{deleting.records.entries}</b>{text(' حركة مالية (رواتب ودفعات)، ', ' payroll entries, ')}
                                <b>{deleting.records.attendance}</b>{text(' يوم حضور، ', ' attendance days, ')}
                                <b>{deleting.records.adjustments}</b>{text(' تسوية. لا يمكن التراجع، وسيبقى سطر في سجل التدقيق يوثّق ما حُذف.', ' adjustments. This cannot be undone; a line in the audit log keeps a record of what was removed.')}
                            </p>
                            <label className="block text-xs font-semibold">
                                {text('سبب الحذف', 'Reason')}
                                <input className="mt-1 h-10 w-full rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-bg)] px-3 text-sm" value={reason} onChange={(event) => setReason(event.target.value)} />
                            </label>
                            <label className="block text-xs font-semibold">
                                {text('اكتب اسم الموظف للتأكيد', 'Type the employee name to confirm')}
                                <input className="mt-1 h-10 w-full rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-bg)] px-3 text-sm" value={typedName} onChange={(event) => setTypedName(event.target.value)} />
                            </label>
                            <div className="flex justify-end gap-2">
                                <button type="button" className="min-h-10 rounded-[12px] border border-[var(--ac-line)] px-4 text-sm font-bold" onClick={() => setDeleting(null)}>{text('إلغاء', 'Cancel')}</button>
                                <button
                                    type="button"
                                    disabled={busyId === deleting.id || reason.trim().length < 3 || typedName.trim() !== deleting.name.trim()}
                                    className="min-h-10 rounded-[12px] bg-red-700 px-4 text-sm font-bold text-white disabled:opacity-40"
                                    onClick={() => void destroy()}
                                >
                                    {text('حذف نهائي', 'Delete for good')}
                                </button>
                            </div>
                        </div>
                    </div>
                </ModalPortal>
            )}
        </>
    );
}
