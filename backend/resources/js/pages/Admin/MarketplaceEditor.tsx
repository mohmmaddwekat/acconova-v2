import { requestConfirmation } from '@/lib/confirmation';
import { AdminShell } from '@/layouts/AdminShell';
import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { primary, secondary } from '@/features/marketplace/adminShared';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, FilePlus2, FileText, Folder, Save, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';

type FileEntry = { path: string; size: number; editable: boolean };
type Props = { adminEmail: string; release: { id: number; version: string; tool_id: number; tool_name: string }; files: FileEntry[] };

/** Full-screen file editor for one release, in the spirit of a hosting file manager: tree on one side, code on the other. */
export default function MarketplaceEditor({ adminEmail, release, files: initialFiles }: Props) {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [files, setFiles] = useState(initialFiles);
    const [path, setPath] = useState('');
    const [content, setContent] = useState('');
    const [changes, setChanges] = useState<Record<string, string | null>>({});
    const [version, setVersion] = useState('');
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');

    const changed = Object.keys(changes).length;

    const tree = useMemo(() => {
        const rows: { key: string; depth: number; label: string; file?: FileEntry }[] = [];
        const seen = new Set<string>();

        [...files].sort((a, b) => a.path.localeCompare(b.path)).forEach(file => {
            const parts = file.path.split('/');

            parts.slice(0, -1).forEach((part, index) => {
                const folder = parts.slice(0, index + 1).join('/');

                if (! seen.has(folder)) { seen.add(folder); rows.push({ key: `dir:${folder}`, depth: index, label: part }); }
            });
            rows.push({ key: file.path, depth: parts.length - 1, label: parts[parts.length - 1], file });
        });

        return rows;
    }, [files]);

    async function open(target: string): Promise<void> {
        const pending = changes[target];
        const body = pending !== undefined ? pending ?? '' : (await apiRequest<{ content: string }>(`/admin/marketplace/releases/${release.id}/file?path=${encodeURIComponent(target)}`).catch(() => ({ content: '' }))).content;

        setPath(target);
        setContent(body);
    }

    function edit(value: string): void {
        if (! path) return;

        setContent(value);
        setChanges({ ...changes, [path]: value });
    }

    function addFile(): void {
        const name = window.prompt(text('مسار الملف الجديد (مثل dist/utils.js):', 'New file path (e.g. dist/utils.js):'))?.trim();

        if (! name) return;

        setFiles([...files, { path: name, size: 0, editable: true }]);
        setChanges({ ...changes, [name]: '' });
        setPath(name);
        setContent('');
    }

    async function removeFile(target: string): Promise<void> {
        if (! (await requestConfirmation(text('حذف الملف في الإصدار الجديد؟', 'Delete this file in the new version?')))) return;

        setFiles(files.filter(file => file.path !== target));
        setChanges({ ...changes, [target]: null });

        if (path === target) { setPath(''); setContent(''); }
    }

    async function save(): Promise<void> {
        setBusy(true);
        setMessage('');

        try {
            await apiRequest(`/admin/marketplace/releases/${release.id}/edit`, { method: 'POST', body: JSON.stringify({ changes, version: version || undefined }) });
            router.visit(`/admin/marketplace/tools/${release.tool_id}?tab=releases`);
        } catch (failure) {
            setMessage(failure instanceof ApiError ? Object.values(failure.errors).flat().join(' ') || failure.message : text('تعذر الحفظ', 'Could not save'));
            setBusy(false);
        }
    }

    return (
        <>
            <Head title={`${text('محرر الملفات', 'File editor')} | AccoNova Admin`} />
            <AdminShell active="tools" adminEmail={adminEmail}>
                <header className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <Link href={`/admin/marketplace/tools/${release.tool_id}?tab=releases`} className="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-blue-600"><ArrowLeft size={15} className="rtl:rotate-180" />{release.tool_name}</Link>
                        <h1 className="mt-1 text-2xl font-bold tracking-tight">{text('محرر الملفات', 'File editor')} <span dir="ltr" className="text-slate-400">v{release.version}</span></h1>
                        <p className="mt-0.5 text-xs text-slate-500">{text('الحفظ ينشئ إصداراً جديداً ويفحصه، والإصدار الحالي لا يتغير.', 'Saving creates a new version and checks it. The current version is untouched.')}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <input dir="ltr" value={version} onChange={event => setVersion(event.target.value)} placeholder={text('الإصدار (تلقائي)', 'Version (auto)')} className="min-h-10 w-36 rounded-[10px] border border-slate-200 bg-white px-3 text-sm outline-none focus:border-blue-600 dark:border-slate-700 dark:bg-slate-950" />
                        <button type="button" disabled={busy || changed === 0} className={primary} onClick={() => void save()}><Save size={16} />{text('حفظ كإصدار جديد', 'Save as new version')}{changed > 0 && <span className="rounded-full bg-white/25 px-1.5 text-xs">{changed}</span>}</button>
                        <Link href={`/admin/marketplace/tools/${release.tool_id}?tab=releases`} className={secondary}>{text('إلغاء', 'Cancel')}</Link>
                    </div>
                </header>

                {message && <p role="alert" className="mb-3 rounded-[10px] bg-red-50 px-4 py-2.5 text-sm font-semibold text-red-700">{message}</p>}

                <div className="grid h-[calc(100vh-290px)] min-h-[420px] overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm lg:grid-cols-[280px_minmax(0,1fr)] dark:border-slate-700 dark:bg-slate-900">
                    <aside className="flex min-h-0 flex-col border-slate-200 lg:border-e dark:border-slate-700">
                        <div className="flex items-center justify-between border-b border-slate-200 px-3 py-2 dark:border-slate-700">
                            <span className="text-xs font-semibold text-slate-500">{text('الملفات', 'Files')} ({files.length})</span>
                            <button type="button" className="inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-semibold text-blue-600 hover:bg-blue-50 dark:hover:bg-blue-950" onClick={addFile}><FilePlus2 size={14} />{text('ملف جديد', 'New file')}</button>
                        </div>
                        <div className="min-h-0 flex-1 overflow-auto p-1.5" dir="ltr">
                            {tree.map(row => row.file ? (
                                <div key={row.key} style={{ paddingInlineStart: 8 + row.depth * 14 }} className={`group flex items-center gap-1.5 rounded-lg py-1 pe-1 text-sm ${path === row.file.path ? 'bg-blue-50 font-semibold text-blue-700 dark:bg-blue-950 dark:text-blue-200' : 'hover:bg-slate-50 dark:hover:bg-slate-800'}`}>
                                    <button type="button" disabled={! row.file.editable} title={row.file.path} onClick={() => void open(row.file!.path)} className="flex min-w-0 flex-1 items-center gap-1.5 text-start disabled:opacity-40"><FileText size={14} className="flex-none text-slate-400" /><span className="truncate">{row.label}</span>{changes[row.file.path] !== undefined && <span className="text-amber-500">●</span>}</button>
                                    <button type="button" aria-label={text('حذف', 'Delete')} className="invisible text-slate-400 hover:text-red-500 group-hover:visible" onClick={() => removeFile(row.file!.path)}><Trash2 size={13} /></button>
                                </div>
                            ) : (
                                <div key={row.key} style={{ paddingInlineStart: 8 + row.depth * 14 }} className="flex items-center gap-1.5 py-1 text-sm font-semibold text-slate-600 dark:text-slate-300"><Folder size={14} className="text-slate-400" />{row.label}</div>
                            ))}
                        </div>
                    </aside>

                    <section className="flex min-h-0 min-w-0 flex-col">
                        <div dir="ltr" className="flex items-center justify-between border-b border-slate-200 px-4 py-2 text-xs dark:border-slate-700">
                            <span className="truncate font-semibold text-slate-600 dark:text-slate-300">{path || text('اختر ملفاً من القائمة', 'Pick a file from the list')}</span>
                            {path && <span className="text-slate-400">{content.length.toLocaleString()} chars · {content.split('\n').length} lines</span>}
                        </div>
                        {path ? (
                            <textarea dir="ltr" spellCheck={false} value={content} onChange={event => edit(event.target.value)} className="min-h-0 flex-1 resize-none bg-slate-950 p-4 font-mono text-[13px] leading-6 text-slate-100 outline-none" />
                        ) : (
                            <div className="grid flex-1 place-items-center p-8 text-center text-sm text-slate-500"><div><FileText size={34} className="mx-auto mb-2 text-slate-300" />{text('اختر ملفاً من القائمة لتعديله، أو أنشئ ملفاً جديداً.', 'Pick a file to edit it, or create a new one.')}</div></div>
                        )}
                    </section>
                </div>
            </AdminShell>
        </>
    );
}
