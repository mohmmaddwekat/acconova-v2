import { requestConfirmation } from '@/lib/confirmation';
import { AdminShell } from '@/layouts/AdminShell';
import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Head, router } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import { useState } from 'react';

type DeletedOrganization = {
    id: number;
    name: string;
    members: number;
    deleted_at: string | null;
};

const card = 'rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900';
const th = 'px-4 py-3 text-start text-xs font-bold text-slate-500 dark:text-slate-400';

export default function Restore({ adminEmail, organizations }: { adminEmail: string; organizations: DeletedOrganization[] }) {
    const locale = useLocale();
    const ar = locale === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [busyId, setBusyId] = useState<number | null>(null);
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');

    async function restore(organization: DeletedOrganization): Promise<void> {
        if (! (await requestConfirmation(text(`استعادة مساحة العمل «${organization.name}» بكل بياناتها وأعضائها؟`, `Restore workspace "${organization.name}" with all its data and members?`)))) {
            return;
        }

        setBusyId(organization.id);
        setError('');
        setMessage('');

        try {
            await apiRequest(`/admin/restore/organizations/${organization.id}`, { method: 'POST' });
            setMessage(text('تمت استعادة مساحة العمل.', 'Workspace restored.'));
            router.reload();
        } catch (failure) {
            setError(failure instanceof ApiError || failure instanceof Error ? failure.message : text('تعذرت الاستعادة.', 'Could not restore.'));
        } finally {
            setBusyId(null);
        }
    }

    return (
        <>
            <Head title={`${text('مركز الاستعادة', 'Restore center')} | AccoNova Admin`} />
            <AdminShell active="restore" adminEmail={adminEmail}>
                <header className="mb-6">
                    <p className="text-xs font-bold uppercase tracking-[0.18em] text-sky-600 dark:text-sky-400">AccoNova Control Center</p>
                    <h1 className="mt-2 flex items-center gap-3 text-2xl font-black tracking-tight sm:text-3xl"><RotateCcw size={26} /> {text('مركز الاستعادة', 'Restore center')}</h1>
                    <p className="mt-2 max-w-3xl text-sm leading-6 text-slate-500 dark:text-slate-400">
                        {text('مساحات العمل التي حذفها أصحابها. الاستعادة ترجعها بكل بياناتها وأعضائها. استعادة سجلات داخل مساحة معيّنة تتم من داخل تلك المساحة.', 'Workspaces their owners deleted. Restoring brings back all data and members. Restoring records inside a workspace is done from within that workspace.')}
                    </p>
                </header>

                {error && <div role="alert" className="mb-4 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700 dark:border-red-900 dark:bg-red-950/30 dark:text-red-300">{error}</div>}
                {message && <div role="status" className="mb-4 rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300">{message}</div>}

                <section className={`${card} overflow-x-auto`}>
                    <table className="w-full min-w-[560px] text-sm">
                        <thead className="border-b border-slate-100 dark:border-slate-800"><tr>
                            <th className={th}>{text('مساحة العمل', 'Workspace')}</th>
                            <th className={th}>{text('الأعضاء', 'Members')}</th>
                            <th className={th}>{text('تاريخ الحذف', 'Deleted')}</th>
                            <th className={th} />
                        </tr></thead>
                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                            {organizations.length === 0 && <tr><td colSpan={4} className="p-10 text-center text-slate-500">{text('لا توجد مساحات عمل محذوفة.', 'No deleted workspaces.')}</td></tr>}
                            {organizations.map(organization => (
                                <tr key={organization.id}>
                                    <td className="px-4 py-3"><strong>{organization.name}</strong></td>
                                    <td className="px-4 py-3">{organization.members}</td>
                                    <td className="px-4 py-3">{organization.deleted_at ? new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(organization.deleted_at)) : '—'}</td>
                                    <td className="px-4 py-3">
                                        <button type="button" disabled={busyId !== null} onClick={() => void restore(organization)} className="inline-flex min-h-9 items-center gap-2 rounded-xl bg-sky-500 px-3 text-xs font-bold text-white shadow-sm transition hover:bg-sky-600 disabled:opacity-50">
                                            <RotateCcw size={13} /> {busyId === organization.id ? text('جارٍ الاستعادة…', 'Restoring…') : text('استعادة', 'Restore')}
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>
            </AdminShell>
        </>
    );
}
