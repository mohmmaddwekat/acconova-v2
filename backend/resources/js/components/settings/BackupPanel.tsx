import { requestConfirmation } from '@/lib/confirmation';
import { Select } from '@/components/ui/Select';
import { ApiError, apiRequest } from '@/lib/http';
import { Download, HardDriveDownload, Loader2, Pencil, Play, Plus, RotateCcw, Trash2, Upload } from 'lucide-react';
import { useCallback, useEffect, useState, type ReactNode } from 'react';

type Group = { key: string; ar: string; en: string };
type Job = {
    id: number;
    name: string;
    run_type: 'manual' | 'scheduler';
    schedule_type: 'daily' | 'weekly' | 'monthly' | null;
    day_of_week: number | null;
    day_of_month: number | null;
    hour: number;
    minute: number;
    groups: string[];
    keep_last: number;
    email_to: string | null;
    email_only_errors: boolean;
    next_run_at: string | null;
    last_run_at: string | null;
};
type Run = {
    id: number;
    backup_job_id: number | null;
    job_name: string;
    run_type: 'manual' | 'scheduler' | 'safety' | 'restore';
    status: 'running' | 'completed' | 'failed';
    file_name: string | null;
    size_bytes: number;
    tables_count: number;
    rows_count: number;
    error: string | null;
    started_at: string | null;
};
type RestoreDraft = { token: string | null; runId: number | null; groups: string[]; available: string[]; rows: number; createdAt: string; confirm: string; workspace: string };
type Overview = { groups: Group[]; jobs: Job[]; runs: Run[] };
type Draft = Omit<Job, 'id' | 'next_run_at' | 'last_run_at'> & { id?: number };

const control =
    'mt-1.5 h-10 w-full rounded-[11px] border border-[var(--acs-line)] bg-[var(--acs-control)] px-3 text-xs text-[var(--acs-text)] outline-none transition focus:border-[var(--acs-accent)]';
const primary =
    'inline-flex h-10 items-center justify-center gap-2 rounded-[11px] bg-[var(--acs-accent)] px-4 text-xs font-bold text-white transition hover:opacity-90 disabled:opacity-50';
const outline =
    'inline-flex h-10 items-center justify-center gap-2 rounded-[11px] border border-[var(--acs-line-strong)] bg-[var(--acs-control)] px-4 text-xs font-bold text-[var(--acs-text)] transition hover:bg-[var(--acs-surface-soft)] disabled:opacity-50';
const iconButton =
    'grid size-8 place-items-center rounded-lg text-[var(--acs-text-muted)] transition hover:bg-[var(--acs-surface-soft)] hover:text-[var(--acs-text)] disabled:opacity-40';

const blank: Draft = { name: '', run_type: 'manual', schedule_type: 'weekly', day_of_week: 0, day_of_month: 1, hour: 2, minute: 0, groups: [], keep_last: 10, email_to: null, email_only_errors: false };

function Card({ title, description, action, children }: { title: string; description: string; action?: ReactNode; children: ReactNode }) {
    return (
        <section className="overflow-hidden rounded-[18px] border border-[var(--acs-line)] bg-[var(--acs-surface)]">
            <div className="flex flex-wrap items-start justify-between gap-3 border-b border-[var(--acs-line-soft)] px-5 py-4">
                <div>
                    <h2 className="text-sm font-bold text-[var(--acs-text)]">{title}</h2>
                    <p className="mt-1 text-[11px] leading-5 text-[var(--acs-text-muted)]">{description}</p>
                </div>
                {action}
            </div>
            <div className="p-5">{children}</div>
        </section>
    );
}

export function BackupPanel({ ar, canManage, canRestore }: { ar: boolean; canManage: boolean; canRestore: boolean }) {
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const [data, setData] = useState<Overview | null>(null);
    const [draft, setDraft] = useState<Draft | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [restore, setRestore] = useState<RestoreDraft | null>(null);

    const load = useCallback(async (): Promise<void> => {
        try {
            setData(await apiRequest<Overview>('/api/workspace-backups'));
        } catch (failure) {
            setError(failure instanceof ApiError ? failure.message : text('تعذر تحميل النسخ الاحتياطية', 'Could not load the backups'));
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (canManage) void load();
    }, [canManage, load]);

    const running = data?.runs.some(run => run.status === 'running') ?? false;

    useEffect(() => {
        if (! running) return undefined;

        const timer = window.setInterval(() => void load(), 3000);

        return () => window.clearInterval(timer);
    }, [running, load]);

    if (! canManage) {
        return <p className="rounded-[14px] border border-dashed border-[var(--acs-line)] p-5 text-xs text-[var(--acs-text-muted)]">{text('النسخ الاحتياطي متاح لمالك مساحة العمل والمدير فقط.', 'Backups are available to the workspace owner and admins only.')}</p>;
    }

    const groupName = (key: string): string => {
        const group = data?.groups.find(item => item.key === key);

        return group ? (ar ? group.ar : group.en) : key;
    };
    const when = (value: string | null): string => value ? new Date(value).toLocaleString(ar ? 'ar' : 'en', { dateStyle: 'medium', timeStyle: 'short' }) : '-';
    const size = (bytes: number): string => bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
    const days = [text('الأحد', 'Sunday'), text('الاثنين', 'Monday'), text('الثلاثاء', 'Tuesday'), text('الأربعاء', 'Wednesday'), text('الخميس', 'Thursday'), text('الجمعة', 'Friday'), text('السبت', 'Saturday')];

    const scheduleLabel = (job: Job): string => {
        if (job.run_type === 'manual') return text('يدوي', 'Manual');

        const time = `${String(job.hour).padStart(2, '0')}:${String(job.minute).padStart(2, '0')}`;

        if (job.schedule_type === 'weekly') return text(`أسبوعياً، ${days[job.day_of_week ?? 0]} ${time}`, `Weekly, ${days[job.day_of_week ?? 0]} ${time}`);
        if (job.schedule_type === 'monthly') return text(`شهرياً، يوم ${job.day_of_month} ${time}`, `Monthly, day ${job.day_of_month} ${time}`);

        return text(`يومياً ${time}`, `Daily ${time}`);
    };

    async function save(): Promise<void> {
        if (! draft) return;

        setBusy(true);
        setError('');

        try {
            await apiRequest(draft.id ? `/api/workspace-backups/jobs/${draft.id}` : '/api/workspace-backups/jobs', { method: draft.id ? 'PATCH' : 'POST', body: JSON.stringify(draft) });
            setDraft(null);
            await load();
        } catch (failure) {
            setError(failure instanceof ApiError ? failure.message : text('تعذر الحفظ', 'Could not save'));
        } finally {
            setBusy(false);
        }
    }

    const restoreError = (failure: unknown): string => {
        const code = failure instanceof ApiError ? failure.code ?? failure.message : '';

        if (code === 'other_workspace') return text('هذه النسخة تخص مساحة عمل أخرى ولا يمكن استرجاعها هنا.', 'This backup belongs to another workspace and cannot be restored here.');
        if (code === 'not_a_backup') return text('هذا الملف ليس نسخة احتياطية صالحة من النظام.', 'This file is not a valid backup from the system.');
        if (code === 'too_large') return text('الملف أكبر من الحد المسموح.', 'The file is larger than the allowed limit.');
        if (code === 'confirm') return text('اسم مساحة العمل غير مطابق.', 'The workspace name does not match.');

        return failure instanceof ApiError ? failure.message : text('تعذر تنفيذ العملية', 'Could not complete the action');
    };

    async function inspect(source: { file?: File; runId?: number }): Promise<void> {
        setError('');
        setBusy(true);

        try {
            const body = new FormData();

            if (source.file) body.append('file', source.file); else body.append('run_id', String(source.runId));

            const summary = await apiRequest<{ created_at: string; groups: string[]; rows: number; token: string | null; workspace: string }>('/api/workspace-backups/restore/inspect', { method: 'POST', body });

            setRestore({ token: summary.token, runId: source.runId ?? null, groups: summary.groups, available: summary.groups, rows: summary.rows, createdAt: summary.created_at, confirm: '', workspace: summary.workspace });
        } catch (failure) {
            setError(restoreError(failure));
        } finally {
            setBusy(false);
        }
    }

    async function runRestore(): Promise<void> {
        if (! restore) return;

        setBusy(true);
        setError('');

        try {
            await apiRequest('/api/workspace-backups/restore', { method: 'POST', body: JSON.stringify({ token: restore.token, run_id: restore.runId, groups: restore.groups, confirm: restore.confirm }) });
            setRestore(null);
            await load();
        } catch (failure) {
            setError(restoreError(failure));
        } finally {
            setBusy(false);
        }
    }

    async function act(path: string, method: 'POST' | 'DELETE', confirmText?: string): Promise<void> {
        if (confirmText && ! (await requestConfirmation(confirmText))) return;

        setError('');

        try {
            await apiRequest(path, { method });
            await load();
        } catch (failure) {
            setError(failure instanceof ApiError ? failure.message : text('تعذر تنفيذ العملية', 'Could not complete the action'));
        }
    }

    const statusChip = (status: Run['status']): ReactNode => {
        const style = status === 'completed' ? 'bg-emerald-500/10 text-emerald-600' : status === 'failed' ? 'bg-red-500/10 text-red-600' : 'bg-amber-500/10 text-amber-600';
        const label = status === 'completed' ? text('مكتمل', 'Completed') : status === 'failed' ? text('فشل', 'Failed') : text('جاري', 'Running');

        return <span className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-semibold ${style}`}>{status === 'running' && <Loader2 size={11} className="animate-spin" />}{label}</span>;
    };

    return (
        <div className="space-y-5">
            {error && <p role="alert" className="rounded-[12px] bg-red-500/10 px-4 py-3 text-xs font-semibold text-red-600">{error}</p>}

            <Card
                title={text('مهام النسخ الاحتياطي', 'Backup jobs')}
                description={text('حدّد ما يُنسخ ومتى. كل نسخة تخص مساحة العمل هذه فقط وتُحفظ على السيرفر وتقدر تنزّلها.', 'Choose what is copied and when. Each backup covers this workspace only, is kept on the server and can be downloaded.')}
                action={! draft && <button type="button" className={primary} onClick={() => setDraft({ ...blank, groups: data?.groups.map(group => group.key) ?? [] })}><Plus size={15} />{text('مهمة جديدة', 'New job')}</button>}
            >
                {draft ? (
                    <div className="space-y-4">
                        <div className="grid gap-4 md:grid-cols-2">
                            <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">{text('الاسم', 'Name')}
                                <input className={control} value={draft.name} maxLength={120} onChange={event => setDraft({ ...draft, name: event.target.value })} placeholder={text('نسخة كاملة', 'Full backup')} />
                            </label>
                            <div className="text-[11px] font-semibold text-[var(--acs-text-soft)]">{text('نوع التشغيل', 'Run type')}
                                <div className="mt-1.5 grid grid-cols-2 gap-2">
                                    {(['manual', 'scheduler'] as const).map(type => (
                                        <button key={type} type="button" aria-pressed={draft.run_type === type} onClick={() => setDraft({ ...draft, run_type: type })} className={`h-10 rounded-[11px] border text-xs font-bold transition ${draft.run_type === type ? 'border-[var(--acs-accent)] bg-[var(--acs-accent-soft)] text-[var(--acs-accent)]' : 'border-[var(--acs-line)] text-[var(--acs-text-muted)] hover:bg-[var(--acs-surface-soft)]'}`}>
                                            {type === 'manual' ? text('يدوي', 'Manual') : text('مجدول', 'Scheduled')}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        </div>

                        {draft.run_type === 'scheduler' && (
                            <div className="grid gap-4 md:grid-cols-4">
                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">{text('التكرار', 'Repeat')}
                                    <Select className={control} value={draft.schedule_type ?? 'weekly'} onChange={event => setDraft({ ...draft, schedule_type: event.target.value as Draft['schedule_type'] })}>
                                        <option value="daily">{text('يومياً', 'Daily')}</option>
                                        <option value="weekly">{text('أسبوعياً', 'Weekly')}</option>
                                        <option value="monthly">{text('شهرياً', 'Monthly')}</option>
                                    </Select>
                                </label>
                                {draft.schedule_type === 'weekly' && (
                                    <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">{text('اليوم', 'Day')}
                                        <Select className={control} value={String(draft.day_of_week ?? 0)} onChange={event => setDraft({ ...draft, day_of_week: Number(event.target.value) })}>{days.map((day, index) => <option key={day} value={index}>{day}</option>)}</Select>
                                    </label>
                                )}
                                {draft.schedule_type === 'monthly' && (
                                    <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">{text('يوم الشهر', 'Day of month')}
                                        <input className={control} type="number" min={1} max={31} value={draft.day_of_month ?? 1} onChange={event => setDraft({ ...draft, day_of_month: Math.min(31, Math.max(1, Number(event.target.value) || 1)) })} />
                                    </label>
                                )}
                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">{text('الساعة', 'Hour')}
                                    <input className={control} type="number" min={0} max={23} value={draft.hour} onChange={event => setDraft({ ...draft, hour: Math.min(23, Math.max(0, Number(event.target.value) || 0)) })} />
                                </label>
                                <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">{text('الدقيقة', 'Minute')}
                                    <input className={control} type="number" min={0} max={59} value={draft.minute} onChange={event => setDraft({ ...draft, minute: Math.min(59, Math.max(0, Number(event.target.value) || 0)) })} />
                                </label>
                            </div>
                        )}

                        <fieldset>
                            <legend className="flex items-center gap-3 text-[11px] font-semibold text-[var(--acs-text-soft)]">
                                {text('ما الذي يُنسخ', 'What to copy')}
                                <label className="flex items-center gap-1.5 font-normal"><input type="checkbox" checked={draft.groups.length === (data?.groups.length ?? 0)} onChange={event => setDraft({ ...draft, groups: event.target.checked ? data?.groups.map(group => group.key) ?? [] : [] })} />{text('الكل', 'All')}</label>
                            </legend>
                            <div className="mt-2 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                {data?.groups.map(group => (
                                    <label key={group.key} className="flex items-center gap-2 rounded-[11px] border border-[var(--acs-line)] px-3 py-2.5 text-xs text-[var(--acs-text)]">
                                        <input type="checkbox" checked={draft.groups.includes(group.key)} onChange={event => setDraft({ ...draft, groups: event.target.checked ? [...draft.groups, group.key] : draft.groups.filter(item => item !== group.key) })} />
                                        {ar ? group.ar : group.en}
                                    </label>
                                ))}
                            </div>
                        </fieldset>

                        <div className="grid gap-4 md:grid-cols-3">
                            <label className="text-[11px] font-semibold text-[var(--acs-text-soft)]">{text('عدد النسخ المحفوظة', 'Backups to keep')}
                                <input className={control} type="number" min={1} max={60} value={draft.keep_last} onChange={event => setDraft({ ...draft, keep_last: Math.min(60, Math.max(1, Number(event.target.value) || 1)) })} />
                            </label>
                            <label className="text-[11px] font-semibold text-[var(--acs-text-soft)] md:col-span-2">{text('إرسال نتيجة كل نسخة إلى (اختياري)', 'Email the result of each run to (optional)')}
                                <input className={control} dir="ltr" type="email" value={draft.email_to ?? ''} onChange={event => setDraft({ ...draft, email_to: event.target.value || null })} placeholder="name@example.com" />
                            </label>
                        </div>
                        {draft.email_to && <label className="flex items-center gap-2 text-xs text-[var(--acs-text)]"><input type="checkbox" checked={draft.email_only_errors} onChange={event => setDraft({ ...draft, email_only_errors: event.target.checked })} />{text('أرسل عند الفشل فقط', 'Send only when a run fails')}</label>}

                        <div className="flex flex-wrap gap-2">
                            <button type="button" className={primary} disabled={busy || draft.name.trim() === '' || draft.groups.length === 0} onClick={() => void save()}>{text('حفظ', 'Save')}</button>
                            <button type="button" className={outline} onClick={() => setDraft(null)}>{text('إلغاء', 'Cancel')}</button>
                        </div>
                    </div>
                ) : data === null ? (
                    <p className="text-xs text-[var(--acs-text-muted)]">{text('جاري التحميل…', 'Loading…')}</p>
                ) : data.jobs.length === 0 ? (
                    <p className="text-xs text-[var(--acs-text-muted)]">{text('لا توجد مهام بعد. أنشئ مهمة لتبدأ أول نسخة.', 'No jobs yet. Create one to make your first backup.')}</p>
                ) : (
                    <ul className="divide-y divide-[var(--acs-line-soft)]">
                        {data.jobs.map(job => (
                            <li key={job.id} className="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                <div className="min-w-0">
                                    <p className="text-sm font-bold text-[var(--acs-text)]">{job.name}</p>
                                    <p className="mt-0.5 text-[11px] text-[var(--acs-text-muted)]">{scheduleLabel(job)} · {text('آخر تشغيل', 'Last run')}: {when(job.last_run_at)}{job.next_run_at ? ` · ${text('التالي', 'Next')}: ${when(job.next_run_at)}` : ''}</p>
                                    <p className="mt-0.5 text-[11px] text-[var(--acs-text-muted)]">{job.groups.map(groupName).join('، ')}</p>
                                </div>
                                <div className="flex items-center gap-1">
                                    <button type="button" className={outline} onClick={() => void act(`/api/workspace-backups/jobs/${job.id}/run`, 'POST')}><Play size={14} />{text('تشغيل الآن', 'Run now')}</button>
                                    <button type="button" className={iconButton} aria-label={text('تعديل', 'Edit')} onClick={() => setDraft({ ...job })}><Pencil size={15} /></button>
                                    <button type="button" className={iconButton} aria-label={text('حذف', 'Delete')} onClick={() => void act(`/api/workspace-backups/jobs/${job.id}`, 'DELETE', text('حذف هذه المهمة؟ النسخ التي أنشأتها تبقى.', 'Delete this job? The backups it made stay.'))}><Trash2 size={15} /></button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>

            <Card title={text('النسخ المحفوظة', 'Saved backups')} description={text('ملفات ZIP على السيرفر. نزّلها واحتفظ بنسخة خارج النظام أيضاً.', 'ZIP files on the server. Download them and keep a copy outside the system too.')}>
                {data === null || data.runs.length === 0 ? (
                    <p className="text-xs text-[var(--acs-text-muted)]">{text('لا توجد نسخ بعد.', 'No backups yet.')}</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-start text-xs">
                            <thead>
                                <tr className="text-[11px] text-[var(--acs-text-muted)]">
                                    <th className="py-2 text-start font-semibold">{text('الملف', 'File')}</th>
                                    <th className="py-2 text-start font-semibold">{text('الحالة', 'Status')}</th>
                                    <th className="py-2 text-start font-semibold">{text('الحجم', 'Size')}</th>
                                    <th className="py-2 text-start font-semibold">{text('المهمة', 'Job')}</th>
                                    <th className="w-20" />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-[var(--acs-line-soft)]">
                                {data.runs.map(run => (
                                    <tr key={run.id}>
                                        <td className="py-3 pe-3">
                                            <p className="font-semibold text-[var(--acs-text)]" dir="ltr">{run.file_name ?? run.job_name}</p>
                                            <p className="text-[11px] text-[var(--acs-text-muted)]">{when(run.started_at)}{run.status === 'completed' ? ` · ${run.tables_count} ${text('جدول', 'tables')} · ${run.rows_count.toLocaleString()} ${text('سجل', 'rows')}` : ''}</p>
                                            {run.error && <p className="text-[11px] text-red-600">{run.error}</p>}
                                        </td>
                                        <td className="py-3 pe-3">{statusChip(run.status)}</td>
                                        <td className="py-3 pe-3 tabular-nums text-[var(--acs-text-muted)]">{run.status === 'completed' ? size(run.size_bytes) : '-'}</td>
                                        <td className="py-3 pe-3 text-[var(--acs-text-muted)]">{run.job_name}<br />{run.run_type === 'scheduler' ? text('مجدول', 'Scheduled') : run.run_type === 'safety' ? text('نسخة أمان قبل الاسترجاع', 'Safety copy before a restore') : run.run_type === 'restore' ? text('استرجاع', 'Restore') : text('يدوي', 'Manual')}</td>
                                        <td className="py-3">
                                            <div className="flex justify-end gap-1">
                                                {canRestore && run.status === 'completed' && run.file_name && <button type="button" disabled={busy} className={iconButton} aria-label={text('استرجاع', 'Restore')} title={text('استرجاع هذه النسخة', 'Restore this backup')} onClick={() => void inspect({ runId: run.id })}><RotateCcw size={15} /></button>}
                                                {run.status === 'completed' && run.file_name && <a className={iconButton} href={`/api/workspace-backups/runs/${run.id}/download`} aria-label={text('تنزيل', 'Download')}><Download size={15} /></a>}
                                                {run.status !== 'running' && <button type="button" className={iconButton} aria-label={text('حذف', 'Delete')} onClick={() => void act(`/api/workspace-backups/runs/${run.id}`, 'DELETE', text('حذف هذه النسخة نهائياً؟', 'Delete this backup permanently?'))}><Trash2 size={15} /></button>}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <p className="mt-4 flex items-start gap-2 text-[11px] leading-5 text-[var(--acs-text-muted)]"><HardDriveDownload size={14} className="mt-0.5 shrink-0" />{text('النسخة تشمل البيانات والإعدادات، ولا تشمل الملفات المرفقة ولا كلمات المرور.', 'A backup covers data and settings. It does not include attached files or passwords.')}</p>
            </Card>

            {canRestore && (
                <Card title={text('استرجاع نسخة', 'Restore a backup')} description={text('أعد بيانات مساحة العمل من ملف نسخة احتياطية أنشأته هنا. للمالك فقط.', 'Bring the workspace data back from a backup file made here. Owner only.')}>
                    {restore ? (
                        <div className="space-y-4">
                            <p role="alert" className="rounded-[12px] bg-amber-500/10 px-4 py-3 text-xs leading-6 text-amber-700">{text('سيُستبدل ما في المجموعات المحددة بما في النسخة، وكل ما أُضيف أو عُدّل بعد تاريخها بتلك المجموعات سيُفقد. يُنشأ تلقائياً قبل ذلك نسخة أمان تقدر تسترجعها. ننصح باسترجاع كل المجموعات معاً حتى لا تبقى مستندات تشير إلى بيانات محذوفة.', 'The chosen groups are replaced by what the backup holds, and anything added or changed in them after its date is lost. A safety copy is made first so you can undo this. We advise restoring all groups together so no document points to missing data.')}</p>
                            <p className="text-xs text-[var(--acs-text-muted)]">{text('تاريخ النسخة', 'Backup date')}: {when(restore.createdAt)} · {restore.rows.toLocaleString()} {text('سجل', 'rows')}</p>
                            <fieldset>
                                <legend className="text-[11px] font-semibold text-[var(--acs-text-soft)]">{text('ما الذي يُسترجع', 'What to restore')}</legend>
                                <div className="mt-2 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                    {restore.available.map(key => (
                                        <label key={key} className="flex items-center gap-2 rounded-[11px] border border-[var(--acs-line)] px-3 py-2.5 text-xs text-[var(--acs-text)]">
                                            <input type="checkbox" checked={restore.groups.includes(key)} onChange={event => setRestore({ ...restore, groups: event.target.checked ? [...restore.groups, key] : restore.groups.filter(item => item !== key) })} />
                                            {groupName(key)}
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                            <label className="block text-[11px] font-semibold text-[var(--acs-text-soft)]">{text('للتأكيد اكتب اسم مساحة العمل:', 'To confirm, type the workspace name:')} <b dir="auto">{restore.workspace}</b>
                                <input className={control} value={restore.confirm} onChange={event => setRestore({ ...restore, confirm: event.target.value })} />
                            </label>
                            <div className="flex flex-wrap gap-2">
                                <button type="button" className="inline-flex h-10 items-center justify-center gap-2 rounded-[11px] bg-red-600 px-4 text-xs font-bold text-white transition hover:opacity-90 disabled:opacity-50" disabled={busy || restore.groups.length === 0 || restore.confirm.trim() !== restore.workspace} onClick={() => void runRestore()}>{busy && <Loader2 size={14} className="animate-spin" />}{text('استرجاع الآن', 'Restore now')}</button>
                                <button type="button" className={outline} onClick={() => setRestore(null)}>{text('إلغاء', 'Cancel')}</button>
                            </div>
                        </div>
                    ) : (
                        <label className={`${outline} cursor-pointer`}>
                            <Upload size={15} />{text('اختر ملف ZIP للاسترجاع', 'Choose a ZIP file to restore')}
                            <input type="file" accept=".zip,application/zip" className="sr-only" disabled={busy} onChange={event => { const file = event.target.files?.[0]; event.target.value = ''; if (file) void inspect({ file }); }} />
                        </label>
                    )}
                </Card>
            )}
        </div>
    );
}
