import { useLocale } from '@/lib/i18n';
import { formatAmount } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import { Link } from '@inertiajs/react';

type Cause = { source_type: string; source_id: number; number: string; action: 'post' | 'reverse' | 'repost'; amount: number; date: string };

type Difference = {
    party_id: number | null;
    party_name: string | null;
    ledger: number;
    party_balance: number;
    difference: number;
    causes: Cause[];
};

type Side = { account: string; ledger: number; parties: number; difference: number; matches: boolean; differences: Difference[] };

type Reconciliation = { as_of: string; currencies: string[]; currency: string; unavailable_reason: string|null; receivables: Side|null; payables: Side|null };

export default function LedgerReconciliation() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);

    const report = useReport<Reconciliation>('/api/reports/ledger/reconciliation', text('تعذّر تحميل فحص التطابق.', 'The reconciliation could not be loaded.'), 'this_month');
    const data = report.data;

    const action: Record<Cause['action'], string> = {
        post: text('رصيد غير مرحّل', 'Missing ledger balance'),
        reverse: text('رصيد يحتاج عكسًا', 'Balance needs reversal'),
        repost: text('رصيد يحتاج تصحيحًا', 'Balance needs correction'),
    };

    const sections: Array<{ title: string; hint: string; side: Side }> = data?.receivables&&data?.payables
        ? [
            { title: text('ذمم العملاء', 'Customer receivables'), hint: text('حساب 1100 مقابل مجموع أرصدة العملاء', 'Account 1100 against the sum of customer balances'), side: data.receivables },
            { title: text('ذمم الموردين', 'Supplier payables'), hint: text('حساب 2000 مقابل مجموع أرصدة الموردين', 'Account 2000 against the sum of supplier balances'), side: data.payables },
        ]
        : [];

    return (
        <ReportShell
            ar={ar}
            title={text('فحص تطابق الذمم مع الأستاذ', 'Receivables and payables against the ledger')}
            question={text('هل مجموع أرصدة العملاء والموردين يساوي حساباتهم في دفتر الأستاذ في نفس التاريخ؟ توازن المدين والدائن وحده لا يكشف هذا النوع من الأخطاء.', 'Do the customer and supplier balances add up to their ledger accounts on the same date? A balanced debit and credit alone cannot catch this kind of error.')}
            period={report.period}
            range={report.range}
            onChange={report.change}
            periods={['this_month', 'last_month', 'last_3_months', 'this_year', 'last_year']}
            error={report.error}
            loading={report.loading}
            hasData={data !== null}
        >
            {data && (
                <>
                    <p className="mt-5 text-xs text-[var(--ac-text-muted)]">
                        {text('التاريخ المقارَن: ', 'Compared on: ')}<bdi dir="ltr">{data.as_of}</bdi>
                        {' · '+data.currency}
                    </p>

                    {data.unavailable_reason&&<p className="mt-4 rounded-lg border border-[var(--ac-line)] p-4 text-sm">{data.unavailable_reason==='multiple_currencies'?text('المطابقة غير متاحة لوجود معاملات بعملات أخرى؛ أرصدة الأطراف القديمة لا تفصل العملات. لا يُعرض مجموع خاطئ أو نتيجة تطابق.','Reconciliation unavailable: other currencies are present and legacy party balances do not separate currencies. No mixed total or match is shown.'):text('المطابقة غير متاحة لأن رصيداً افتتاحياً سُجل بتاريخ لاحق للتاريخ المحدد.','Reconciliation unavailable: an opening balance is dated after the selected date.')}</p>}
                    {sections.length > 0 && <div className="mt-4 rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 text-sm">
                        <strong>{text('كيف تقرأ الفحص؟', 'How to read the check')}</strong>
                        <p className="mt-1 text-[var(--ac-text-muted)]">{text('الفرق = رصيد الأستاذ ناقص رصيد الطرف. قد تتعادل فروقات أطراف مختلفة؛ لذلك لا يكفي أن يكون المجموع صفرًا. افتح تفاصيل الطرف لمعرفة أثر المستندات على الحساب المحدد حتى تاريخ الفحص. الفحص للقراءة فقط ولا يغير أرصدة أو أرباحًا.', 'Difference = ledger balance minus party balance. Opposing differences may cancel out, so a zero total alone does not prove a match. Open a party to see document effects on this account through the check date. This check is read-only.')}</p>
                    </div>}
                    {sections.map(({ title, hint, side }) => (
                        <section key={side.account + data.as_of} className="mt-5 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 shadow-[var(--ac-shadow-soft)] sm:p-5">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h2 className="text-base font-bold text-[var(--ac-text)]">{title}</h2>
                                    <p className="text-xs text-[var(--ac-text-muted)]">{hint}</p>
                                </div>
                                <span className={'rounded-full px-3 py-1 text-xs font-bold ' + (side.matches ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-300')}>
                                    {side.matches ? text('متطابق', 'Matches') : text('بحاجة لمراجعة', 'Needs review') + ' · ' + side.differences.length}
                                </span>
                            </div>

                            <dl className="mt-4 grid grid-cols-2 gap-2 text-xs lg:grid-cols-4">
                                {[
                                    [text('في دفتر الأستاذ', 'In the ledger'), side.ledger],
                                    [text('مجموع أرصدة الأطراف', 'Sum of party balances'), side.parties],
                                    [text('صافي الفرق', 'Net difference'), side.difference],
                                    [text('إجمالي الفروقات دون مقاصة', 'Absolute differences'), side.differences.reduce((sum, row) => sum + Math.abs(row.difference), 0)],
                                ].map(([label, value]) => (
                                    <div key={String(label)} className="min-w-0 rounded-xl bg-[var(--ac-surface-soft)] p-3">
                                        <dt className="text-[var(--ac-text-muted)]">{label}</dt>
                                        <dd className="mt-1 text-base font-bold tabular-nums sm:text-lg"><bdi dir="ltr">{formatAmount(Number(value))}</bdi> <span className="text-xs font-normal">{data.currency}</span></dd>
                                    </div>
                                ))}
                            </dl>

                            {side.matches ? <p className="mt-4 text-sm text-emerald-700 dark:text-emerald-300">{text('لا فروقات بين أرصدة الأطراف وحساب الأستاذ حتى التاريخ المحدد.', 'No party differences on the selected date.')}</p> : (
                                <div className="mt-4 space-y-2">
                                    {side.differences.map((row) => {
                                        const impact = row.causes.reduce((sum, cause) => sum + cause.amount, 0);
                                        const remaining = row.difference + impact;
                                        return <details key={row.party_id ?? 'none'} className="rounded-xl border border-[var(--ac-line)]">
                                            <summary className="cursor-pointer list-none rounded-xl p-3 hover:bg-[var(--ac-surface-soft)] [&::-webkit-details-marker]:hidden">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <strong className="text-sm">{row.party_name ?? text('قيود بلا طرف', 'Entries without a party')}</strong>
                                                    <span className="text-xs font-semibold text-[var(--ac-accent)]">{text('عرض التفاصيل', 'View details')} · {row.causes.length}</span>
                                                </div>
                                                <dl className="mt-2 grid grid-cols-3 gap-2 text-xs">
                                                    {[
                                                        [text('الأستاذ', 'Ledger'), row.ledger],
                                                        [text('رصيد الطرف', 'Party balance'), row.party_balance],
                                                        [text('الفرق', 'Difference'), row.difference],
                                                    ].map(([label, value], i) => <div key={String(label)}>
                                                        <dt className="text-[var(--ac-text-muted)]">{label}</dt>
                                                        <dd className={'mt-0.5 font-bold tabular-nums ' + (i === 2 ? 'text-red-700 dark:text-red-300' : '')}><bdi dir="ltr">{formatAmount(Number(value))}</bdi></dd>
                                                    </div>)}
                                                </dl>
                                            </summary>
                                            <div className="border-t border-[var(--ac-line)] p-3 text-xs">
                                                {row.party_id !== null && <Link href={'/app/parties/' + row.party_id} className="mb-3 inline-block font-semibold text-[var(--ac-accent)] underline">{text('فتح كشف الطرف', 'Open party account')}</Link>}
                                                <div className="mb-3 grid grid-cols-2 gap-2 rounded-lg bg-[var(--ac-surface-soft)] p-3">
                                                    <div>{text('أثر التصحيحات المحتملة على الأستاذ', 'Potential ledger correction')} <strong className="block"><bdi dir="ltr">{formatAmount(impact)}</bdi></strong></div>
                                                    <div>{text('فرق غير مفسّر بالمستندات', 'Unexplained difference')} <strong className="block"><bdi dir="ltr">{formatAmount(Math.abs(remaining) < 0.005 ? 0 : remaining)}</bdi></strong></div>
                                                </div>
                                                {row.causes.length === 0 ? <p className="text-[var(--ac-text-muted)]">{text('لا مستند يفسّر الفرق في هذا الحساب والتاريخ. راجع الأرصدة الافتتاحية والقيود المرتبطة بالطرف.', 'No document explains this difference. Review opening balances and party journal entries.')}</p> : <div className="max-h-80 overflow-auto">
                                                    <table className="w-full text-xs">
                                                        <thead className="sticky top-0 bg-[var(--ac-surface)] text-[var(--ac-text-muted)]"><tr>
                                                            <th className="py-2 text-start">{text('المستند والتاريخ', 'Document and date')}</th>
                                                            <th className="py-2 text-start">{text('الحالة', 'Status')}</th>
                                                            <th className="py-2 text-end">{text('الأثر', 'Effect')}</th>
                                                        </tr></thead>
                                                        <tbody>{row.causes.map(cause => <tr key={cause.source_type + ':' + cause.source_id} className="border-t border-[var(--ac-line)]">
                                                            <td className="py-2"><bdi>{cause.number}</bdi><div className="text-[var(--ac-text-muted)]"><bdi>{cause.date}</bdi></div></td>
                                                            <td className="py-2">{action[cause.action]}</td>
                                                            <td className="py-2 text-end font-semibold tabular-nums"><bdi dir="ltr">{formatAmount(cause.amount)}</bdi></td>
                                                        </tr>)}</tbody>
                                                    </table>
                                                </div>}
                                            </div>
                                        </details>;
                                    })}
                                </div>
                            )}
                        </section>
                    ))}
                </>
            )}
        </ReportShell>
    );
}
