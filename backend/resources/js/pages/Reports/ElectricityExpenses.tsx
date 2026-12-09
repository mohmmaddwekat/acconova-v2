import { Link } from '@inertiajs/react';
import { cashCategoryLabel } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';

type Payment = { id: number; number: string; date: string; category: string; item: string | null; notes: string | null; payment_amount: number; amount: number };
export type ElectricityData = { currency: string; total: number; count: number; months: Record<string, number>; rows: Payment[]; review_total: number; review_count: number; review: Payment[] };

export function ElectricityExpenses({ data, ar }: { data: ElectricityData; ar: boolean }) {
    const t = (a: string, e: string) => ar ? a : e;
    const money = (value: number) => formatAmount(value) + ' ' + data.currency;
    const table = (rows: Payment[], count: number) => <div className="overflow-x-auto">
        <table className="mt-3 w-full min-w-[650px] text-xs">
            <thead className="bg-[var(--ac-surface-soft)]"><tr>{[t('التاريخ / السند','Date / payment'), t('التصنيف الأصلي','Original category'), t('البند والملاحظات','Item and notes'), t('مبلغ الدفعة','Payment amount'), t('المبلغ المفصول','Selected amount')].map(h => <th key={h} className="p-2 text-start">{h}</th>)}</tr></thead>
            <tbody>{rows.map(r => <tr key={r.id} className="border-t border-[var(--ac-line)]"><td className="p-2">{r.date}<br/><Link className="text-[var(--ac-accent)] underline" href={'/app/payments/' + r.id}>{r.number}</Link></td><td className="p-2">{cashCategoryLabel(r.category, ar)}</td><td className="max-w-[350px] whitespace-pre-wrap break-words p-2">{r.item && <b>{r.item}<br/></b>}{r.notes}</td><td dir="ltr" className="p-2 text-end tabular-nums">{money(r.payment_amount)}</td><td dir="ltr" className="p-2 text-end font-semibold tabular-nums">{money(r.amount)}</td></tr>)}</tbody>
        </table>
        {count > rows.length && <p className="mt-2 text-xs">{t('يعرض أحدث 200 حركة فقط. الإجمالي يشمل كامل الفترة؛ ضيّق التاريخ لرؤية الباقي.','Showing the latest 200 movements. Totals cover the entire period; narrow the date range to see more.')}</p>}
        {rows.length === 0 && <p className="p-3 text-xs">{t('لا توجد حركات','No movements')}</p>}
    </div>;
    return <section className="mt-4 rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4">
        <h2 className="font-bold">{t('الكهرباء — كشف المصروف المدفوع','Electricity — paid expense breakdown')}</h2>
        <p className="mt-1 text-xs text-[var(--ac-text-muted)]">{t('من نفس الدفعات المسجلة، سواء من بند الكهرباء أو الملاحظات القديمة أو النثريات المجمعة. هذا تفصيل مستقل وليس مصروفاً إضافياً على الإجمالي.','From existing payments, including named items, legacy notes and grouped petty expenses. This is a breakdown, not an additional expense.')}</p>
        <div className="mt-3 grid grid-cols-2 gap-3"><div className="rounded-xl bg-[var(--ac-surface-soft)] p-3"><p className="text-xs">{t('الكهرباء المحددة','Identified electricity')}</p><b dir="ltr" className="mt-1 block text-xl tabular-nums">{money(data.total)}</b><p className="text-xs">{data.count} {t('حركة','payments')}</p></div><div className="rounded-xl bg-[var(--ac-surface-soft)] p-3"><p className="text-xs">{t('مبالغ تحتاج مراجعة — ليست ضمن الكهرباء','Needs review — excluded from electricity')}</p><b dir="ltr" className="mt-1 block text-xl tabular-nums">{money(data.review_total)}</b><p className="text-xs">{data.review_count} {t('حركة','payments')}</p></div></div>
        <div className="mt-3 flex flex-wrap gap-2">{Object.entries(data.months).map(([month, amount]) => <div key={month} className="rounded-lg border border-[var(--ac-line)] p-2 text-xs"><span>{month}</span><b dir="ltr" className="ms-2">{money(amount)}</b></div>)}</div>
        <details className="mt-3"><summary className="cursor-pointer text-sm font-semibold text-[var(--ac-accent)]">{t('عرض دفعات الكهرباء','Show electricity payments')} ({data.count})</summary>{table(data.rows, data.count)}</details>
        {data.review_count > 0 && <details className="mt-3"><summary className="cursor-pointer text-sm font-semibold">{t('مراجعة الكهرباء والمياه أو القيود غير الواضحة','Review mixed or unclear entries')} ({data.review_count})</summary><p className="mt-2 text-xs">{t('لا نحسب هذه المبالغ كهرباء قبل فصلها أو توضيحها في السند الأصلي.','These amounts are not counted as electricity until clarified or separated in their source payment.')}</p>{table(data.review, data.review_count)}</details>}
    </section>;
}
