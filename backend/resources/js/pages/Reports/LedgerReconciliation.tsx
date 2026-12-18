import { useLocale } from '@/lib/i18n';
import { formatAmount } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import { Link } from '@inertiajs/react';

type Cause = { source_type: string; source_id: number; number: string; action: 'post' | 'reverse' | 'repost'; amount: number };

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
        post: text('لم يُرحَّل بعد', 'not posted yet'),
        reverse: text('ملغى وما زال مرحَّلاً', 'cancelled but still posted'),
        repost: text('تغيّر بعد الترحيل', 'changed after posting'),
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
            periods={['this_month', 'last_month', 'last_3_months', 'this_year']}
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
                    {sections.map(({ title, hint, side }) => (
                        <section key={side.account} className="mt-5 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5 shadow-[var(--ac-shadow-soft)]">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h2 className="text-base font-bold text-[var(--ac-text)]">{title}</h2>
                                    <p className="text-[11px] text-[var(--ac-text-muted)]">{hint}</p>
                                </div>
                                <span className={'rounded-full px-3 py-1 text-xs font-bold ' + (side.matches ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700')}>
                                    {side.matches ? text('متطابق', 'Matches') : text('فيه فرق', 'Difference found')}
                                </span>
                            </div>

                            <dl className="mt-4 grid gap-3 text-xs sm:grid-cols-3">
                                {[
                                    [text('في دفتر الأستاذ', 'In the ledger'), side.ledger],
                                    [text('مجموع أرصدة الأطراف', 'Sum of party balances'), side.parties],
                                    [text('الفرق', 'Difference'), side.difference],
                                ].map(([label, value]) => (
                                    <div key={String(label)} className="rounded-[14px] bg-[var(--ac-surface-soft)] p-3">
                                        <dt className="text-[var(--ac-text-muted)]">{label}</dt>
                                        <dd dir="ltr" className="mt-1 text-lg font-bold tabular-nums">{formatAmount(Number(value))}</dd>
                                    </div>
                                ))}
                            </dl>

                            {side.differences.length > 0 && (
                                <div className="mt-4 overflow-x-auto">
                                    <table className="w-full min-w-[640px] text-xs">
                                        <thead className="text-[var(--ac-text-muted)]">
                                            <tr>
                                                <th className="py-2 text-start font-semibold">{text('الطرف', 'Party')}</th>
                                                <th className="py-2 text-end font-semibold">{text('الأستاذ', 'Ledger')}</th>
                                                <th className="py-2 text-end font-semibold">{text('رصيد الطرف', 'Party balance')}</th>
                                                <th className="py-2 text-end font-semibold">{text('الفرق', 'Difference')}</th>
                                                <th className="py-2 ps-4 text-start font-semibold">{text('المستندات المسبّبة', 'Documents causing it')}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {side.differences.map((row) => (
                                                <tr key={row.party_id ?? 'none'} className="border-t border-[var(--ac-line)] align-top">
                                                    <td className="py-2 text-start">
                                                        {row.party_id ? <Link href={'/app/parties/' + row.party_id} className="font-semibold text-[var(--ac-accent)]">{row.party_name}</Link> : text('قيود بلا طرف', 'Entries without a party')}
                                                    </td>
                                                    <td dir="ltr" className="py-2 text-end tabular-nums">{formatAmount(row.ledger)}</td>
                                                    <td dir="ltr" className="py-2 text-end tabular-nums">{formatAmount(row.party_balance)}</td>
                                                    <td dir="ltr" className="py-2 text-end font-bold tabular-nums text-red-700">{formatAmount(row.difference)}</td>
                                                    <td className="py-2 ps-4 text-start">
                                                        {row.causes.length === 0
                                                            ? <span className="text-[var(--ac-text-muted)]">{text('لا مستند معلّق: راجع الأرصدة الافتتاحية وتواريخها', 'No pending document: check the opening balances and their dates')}</span>
                                                            : <ul className="space-y-0.5">{row.causes.map((cause) => <li key={cause.source_type + cause.source_id}>{cause.number} <span className="text-[var(--ac-text-muted)]">· {action[cause.action]}</span></li>)}</ul>}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </section>
                    ))}
                </>
            )}
        </ReportShell>
    );
}
