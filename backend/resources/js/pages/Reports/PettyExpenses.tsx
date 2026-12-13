import { useLocale } from '@/lib/i18n';
import { cashCategoryLabel, downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { Note, Sentence, StatCard, StatGrid, TableCard } from '@/pages/Reports/reportParts';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import type { AppPageProps } from '@/types/app';
import { Link, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { Fragment, useState } from 'react';

type Line = { id: number; number: string; date: string; category: string; amount: string; notes: string | null };

type Group = {
    item: string | null;
    category: string | null;
    count: number;
    total: string;
    average: string;
    share: number;
    first_date: string;
    last_date: string;
    lines: Line[];
};

type PettyReport = { currency: string; count: number; total: string; groups: Group[] };

export default function PettyExpensesReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const currency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? '';
    const report = useReport<PettyReport>('/api/reports/petty-expenses', text('تعذّر تحميل التقرير.', 'The report could not be loaded.'));
    const data = report.data;
    const [open, setOpen] = useState<Set<number>>(new Set());

    const name = (group: Group): string => group.item ?? (text('بدون بند — ', 'No item — ') + cashCategoryLabel(group.category, ar));
    const top = data?.groups[0];

    function toggle(index: number): void {
        setOpen((current) => {
            const next = new Set(current);

            if (next.has(index)) {
                next.delete(index);
            } else {
                next.add(index);
            }

            return next;
        });
    }

    function exportCsv(): void {
        if (! data) {
            return;
        }

        downloadCsv('petty-expenses-' + report.range.from + '-' + report.range.to + '.csv', [
            [text('البند', 'Item'), text('التاريخ', 'Date'), text('رقم الحركة', 'Movement'), text('الفئة', 'Category'), text('ملاحظات', 'Notes'), text('المبلغ', 'Amount')],
            ...data.groups.flatMap((group) => [
                ...group.lines.map((line) => [name(group), line.date, line.number, cashCategoryLabel(line.category, ar), line.notes ?? '', line.amount]),
                [name(group) + ' — ' + text('الإجمالي', 'Total'), '', '', '', '', group.total],
            ]),
            [text('الإجمالي الكلي', 'Grand total'), '', '', '', '', data.total],
        ]);
    }

    return (
        <ReportShell
            ar={ar}
            title={text('المصاريف النثرية', 'Petty expenses')}
            question={text('أين ذهبت المصاريف الصغيرة؟ كل بند لحاله', 'Where did the small expenses go? Each item on its own')}
            period={report.period}
            range={report.range}
            onChange={report.change}
            onExport={exportCsv}
            exportDisabled={! data || data.count === 0}
            error={report.error}
            loading={report.loading}
            hasData={data !== null}
        >
            {data && (
                <>
                    <StatGrid>
                        <StatCard label={text('إجمالي النثريات', 'Total petty expenses')} value={formatAmount(Number(data.total))} currency={currency} tone="text-amber-700" />
                        <StatCard label={text('عدد الدفعات', 'Payments')} value={String(data.count)} />
                        <StatCard label={text('عدد البنود', 'Items')} value={String(data.groups.length)} />
                        <StatCard label={text('أكبر بند', 'Largest item')} value={top ? formatAmount(Number(top.total)) : '0'} currency={top ? currency : undefined} hint={top ? name(top) : undefined} />
                    </StatGrid>

                    <Sentence>
                        {data.count === 0
                            ? text('لا نثريات في هذه الفترة.', 'No petty expenses in this period.')
                            : text(
                                'صرفت ' + formatAmount(Number(data.total)) + ' ' + currency + ' نثريات على ' + data.groups.length + ' بند، أكبرها ' + (top ? name(top) + ' (' + formatAmount(Number(top.total)) + '، ' + top.share + '%)' : '') + '.',
                                'You spent ' + formatAmount(Number(data.total)) + ' ' + currency + ' on ' + data.groups.length + ' items, the largest being ' + (top ? name(top) + ' (' + formatAmount(Number(top.total)) + ', ' + top.share + '%)' : '') + '.',
                            )}
                    </Sentence>

                    <TableCard title={text('كل بند لحاله', 'Every item on its own')}>
                        <table className="w-full min-w-[720px] text-xs">
                            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                <tr>
                                    <th className="w-8 px-3 py-3" />
                                    <th className="px-3 py-3 text-start font-semibold">{text('البند', 'Item')}</th>
                                    <th className="px-3 py-3 text-end font-semibold">{text('الدفعات', 'Payments')}</th>
                                    <th className="px-3 py-3 text-start font-semibold">{text('أول / آخر دفعة', 'First / last')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('المتوسط', 'Average')}</th>
                                    <th className="px-3 py-3 text-start font-semibold">{text('النسبة', 'Share')}</th>
                                    <th dir="ltr" className="px-4 py-3 text-end font-bold text-[var(--ac-text)]">{text('الإجمالي', 'Total')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.groups.map((group, index) => {
                                    const expanded = open.has(index);

                                    return (
                                        <Fragment key={name(group) + index}>
                                            <tr className="cursor-pointer border-t border-[var(--ac-line)] hover:bg-[var(--ac-surface-soft)]" onClick={() => toggle(index)}>
                                                <td className="px-3 py-2.5">
                                                    <ChevronDown size={15} className={'text-[var(--ac-text-muted)] transition ' + (expanded ? '' : '-rotate-90 rtl:rotate-90')} />
                                                </td>
                                                <td className="px-3 py-2.5 text-start font-semibold">{name(group)}</td>
                                                <td className="px-3 py-2.5 text-end tabular-nums">{group.count}</td>
                                                <td className="whitespace-nowrap px-3 py-2.5 text-[var(--ac-text-muted)]">
                                                    {group.first_date === group.last_date ? group.first_date : group.first_date + ' → ' + group.last_date}
                                                </td>
                                                <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums">{formatAmount(Number(group.average))}</td>
                                                <td className="px-3 py-2.5">
                                                    <div className="flex items-center gap-2">
                                                        <div className="h-2 w-24 overflow-hidden rounded-full bg-[var(--ac-surface-soft)]"><div className="h-full rounded-full bg-amber-500" style={{ width: Math.min(100, group.share) + '%' }} /></div>
                                                        <span dir="ltr" className="w-10 text-end tabular-nums text-[var(--ac-text-muted)]">{group.share}%</span>
                                                    </div>
                                                </td>
                                                <td dir="ltr" className="px-4 py-2.5 text-end font-bold tabular-nums">{formatAmount(Number(group.total))}</td>
                                            </tr>

                                            {expanded && (
                                                <tr className="bg-[var(--ac-surface-soft)]">
                                                    <td />
                                                    <td colSpan={6} className="px-3 pb-3 pt-1">
                                                        <table className="w-full text-[11px]">
                                                            <thead className="text-[var(--ac-text-muted)]">
                                                                <tr>
                                                                    <th className="py-1.5 text-start font-semibold">{text('التاريخ', 'Date')}</th>
                                                                    <th className="py-1.5 text-start font-semibold">{text('رقم الحركة', 'Movement')}</th>
                                                                    <th className="py-1.5 text-start font-semibold">{text('الفئة', 'Category')}</th>
                                                                    <th className="py-1.5 text-start font-semibold">{text('ملاحظات', 'Notes')}</th>
                                                                    <th dir="ltr" className="py-1.5 text-end font-semibold">{text('المبلغ', 'Amount')}</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                {group.lines.map((line) => (
                                                                    <tr key={line.id} className="border-t border-[var(--ac-line)]">
                                                                        <td className="whitespace-nowrap py-1.5">{line.date}</td>
                                                                        <td className="whitespace-nowrap py-1.5"><Link href={'/app/payments/' + String(line.id)} className="text-[var(--ac-accent)] hover:underline">{line.number}</Link></td>
                                                                        <td className="py-1.5">{cashCategoryLabel(line.category, ar)}</td>
                                                                        <td className="py-1.5 text-[var(--ac-text-muted)]">{line.notes || '—'}</td>
                                                                        <td dir="ltr" className="py-1.5 text-end tabular-nums">{formatAmount(Number(line.amount))}</td>
                                                                    </tr>
                                                                ))}
                                                            </tbody>
                                                        </table>
                                                    </td>
                                                </tr>
                                            )}
                                        </Fragment>
                                    );
                                })}
                                {data.groups.length === 0 && <tr><td colSpan={7} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا نثريات في هذه الفترة.', 'No petty expenses in this period.')}</td></tr>}
                            </tbody>
                            {data.groups.length > 0 && (
                                <tfoot>
                                    <tr className="border-t-2 border-[var(--ac-line)] bg-[var(--ac-surface-soft)] font-bold">
                                        <td />
                                        <td className="px-3 py-3 text-start">{text('الإجمالي الكلي', 'Grand total')}</td>
                                        <td className="px-3 py-3 text-end tabular-nums">{data.count}</td>
                                        <td colSpan={3} />
                                        <td dir="ltr" className="px-4 py-3 text-end tabular-nums">{formatAmount(Number(data.total))}</td>
                                    </tr>
                                </tfoot>
                            )}
                        </table>
                    </TableCard>

                    <Note>
                        {text('النثريات = المدفوعات المعتمدة التي ليس لها مستفيد محدد. البنود المكتوبة بإملاءات مختلفة (ضيافة / ضيافه) تُجمع في بند واحد. الدفعات بلا اسم بند تظهر منفصلة حسب الفئة. اضغط على أي بند لرؤية دفعاته.', 'Petty expenses = approved payments with no named payee. Items spelled differently are merged into one. Payments with no item name are shown separately by category. Click an item to see its payments.')}
                        {' '}
                        <Link href="/app/finance/petty-expenses" className="font-semibold text-[var(--ac-accent)] hover:underline">{text('تسجيل نثريات جديدة', 'Record new petty expenses')}</Link>
                    </Note>
                </>
            )}
        </ReportShell>
    );
}
