import { useLocale } from '@/lib/i18n';
import { cashCategoryLabel, downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { CashBoxReview } from '@/pages/Reports/CashBoxReview';

type Row = { key: string; incoming: number; outgoing: number; net: number };
type CashBox = {
    from: string; to: string; currency: string; as_of: string; today: number;
    opening_date: string | null; opening_in_period: number; opening: number;
    incoming: number; outgoing: number; net: number; closing: number;
    staff_paid: number; pending_in: number; pending_out: number; categories: Row[]; methods: Row[];
};

export default function CashBox() {
    const ar = useLocale() === 'ar';
    const text = (a: string, e: string) => ar ? a : e;
    const [version, setVersion] = useState(0);
    const [filter, setFilter] = useState<{ category?: string; method?: string; side?: string }>({});
    const report = useReport<CashBox>('/api/reports/cash-box?refresh=' + version, text('تعذر تحميل صندوق النقدية. اختر فترة صحيحة حتى اليوم وتحقق من صلاحية النقد.', 'Could not load cash box. Choose dates through today and verify cash permission.'), 'this_month');
    const d = report.data;
    const methodNames: Record<string, string> = {
        cash: text('نقداً', 'Cash'), bank_transfer: text('حوالة بنكية', 'Bank transfer'),
        check: text('شيكات مصروفة', 'Cleared cheques'), card: text('بطاقة', 'Card'),
        electronic_wallet: text('محفظة إلكترونية', 'Electronic wallet'), direct_debit: text('خصم مباشر', 'Direct debit'),
        other: text('أخرى', 'Other'), staff_unspecified: text('دفعات موظفين — طريقة غير محددة', 'Staff payments — method unspecified'),
    };
    const category = (key: string) => key === 'staff_disbursement' ? text('دفعات وسلف الموظفين', 'Staff payments and advances') : cashCategoryLabel(key, ar);
    const method = (key: string) => methodNames[key] ?? key;
    const amount = (v: number) => formatAmount(v) + ' ' + (d?.currency ?? '');
    const summaries = d ? [
        [text('رصيد بداية الفترة', 'Opening balance'), d.opening],
        [text('رصيد تأسيسي داخل الفترة', 'Initial balance entered in period'), d.opening_in_period],
        [text('المقبوضات', 'Receipts'), d.incoming],
        [text('المدفوعات', 'Payments'), -d.outgoing],
        [text('صافي الحركة', 'Net movement'), d.net],
        [text('رصيد نهاية الفترة', 'Closing balance'), d.closing],
        [text('شيكات واردة معلقة مسجلة حتى نهاية الفترة', 'Pending incoming cheques recorded through period end'), d.pending_in],
        [text('شيكات صادرة معلقة مسجلة حتى نهاية الفترة', 'Pending outgoing cheques recorded through period end'), d.pending_out],
    ] as const : [];
    const exportCsv = () => {
        if (!d) return;
        downloadCsv('cash-box-' + d.from + '-' + d.to + '.csv', [
            [text('من', 'From'), d.from, text('إلى', 'To'), d.to, d.currency],
            [text('الرصيد المسجل اليوم', 'Recorded balance today'), d.today, d.as_of],
            ...summaries.map(([label, value]) => [label, value]),
            [text('التصنيف', 'Category'), text('المقبوض', 'In'), text('المدفوع', 'Out'), text('الصافي', 'Net')],
            ...d.categories.map(r => [category(r.key), r.incoming, r.outgoing, r.net]),
            [text('الطريقة', 'Method'), text('المقبوض', 'In'), text('المدفوع', 'Out'), text('الصافي', 'Net')],
            ...d.methods.map(r => [method(r.key), r.incoming, r.outgoing, r.net]),
        ]);
    };
    const table = (title: string, rows: Row[], label: (key: string) => string, dimension: 'category' | 'method') => <section className="min-w-0 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4">
        <h2 className="mb-3 font-bold">{title}</h2>
        <div className="overflow-x-auto"><table className="w-full min-w-[360px] text-xs">
            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]"><tr>{[text('البند', 'Item'), text('مقبوض', 'In'), text('مدفوع', 'Out'), text('الصافي', 'Net')].map(h => <th key={h} className="p-2 text-start">{h}</th>)}</tr></thead>
            <tbody>{rows.map(r => <tr key={r.key} className="border-t border-[var(--ac-line)]"><td className="p-2"><button type="button" className="text-[var(--ac-accent)] underline" onClick={() => setFilter({[dimension]: r.key})}>{label(r.key)}</button></td>{[r.incoming, r.outgoing, r.net].map((v, i) => <td key={i} dir="ltr" className="p-2 text-end tabular-nums"><button type="button" disabled={v === 0} className="underline decoration-dotted disabled:no-underline" onClick={() => setFilter({[dimension]: r.key, ...(i === 0 ? {side: 'incoming'} : i === 1 ? {side: 'outgoing'} : {})})}>{formatAmount(v)}</button></td>)}</tr>)}
                {!rows.length && <tr><td colSpan={4} className="p-4 text-center text-[var(--ac-text-muted)]">{text('لا توجد حركات', 'No movements')}</td></tr>}
            </tbody>
        </table></div>
    </section>;
    return <ReportShell ar={ar} title={text('صندوق النقدية', 'Cash box')} question={text('كم بقي معي حسب الحركات المسجلة؟ افصل السيولة عن الشيكات غير المصروفة.', 'How much is left from recorded movements? Separate liquidity from uncleared cheques.')} period={report.period} range={report.range} onChange={(period, range) => { setFilter({}); report.change(period, range); }} onExport={exportCsv} exportDisabled={!d} loading={report.loading} error={report.error} hasData={!!d}>
        {d && <>
            <section className="mt-5 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5">
                <p className="text-sm text-[var(--ac-text-muted)]">{text('الرصيد المسجل في نهاية الفترة المختارة', 'Recorded closing balance for selected period')} · {d.to}</p>
                <b dir="ltr" className="mt-2 block text-3xl tabular-nums text-[var(--ac-accent)]">{amount(d.closing)}</b>
                <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{text('من ', 'From ') + d.from + text(' إلى ', ' to ') + d.to + text(' — جميع طرق الدفع المسجلة، وليس جرد النقد الفعلي.', ' — all recorded payment methods, not a physical cash count.')}</p>
                <div className="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-[var(--ac-line)] pt-3"><span className="text-sm text-[var(--ac-text-muted)]">{text('رصيد اليوم للمقارنة فقط', 'Today’s balance for comparison only')} · {d.as_of}</span><b dir="ltr" className="tabular-nums">{amount(d.today)}</b></div>
            </section>
            <section className="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">{summaries.map(([label, value]) => <div key={label} className="rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-3"><p className="text-xs text-[var(--ac-text-muted)]">{label}</p><b dir="ltr" className="mt-1 block text-lg tabular-nums">{amount(value)}</b></div>)}</section>
            <div className="mt-4 grid gap-4 xl:grid-cols-2">{table(text('تفصيل المقبوضات والمدفوعات حسب التصنيف', 'Receipts and payments by category'), d.categories, category, 'category')}{table(text('الحركة حسب طريقة الدفع', 'Movement by payment method'), d.methods, method, 'method')}</div>
            <CashBoxReview ar={ar} from={d.from} to={d.to} currency={d.currency} today={d.today} filter={filter} onClearFilter={() => setFilter({})} onConverted={() => setVersion(v => v + 1)} />
            <section className="mt-4 rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 text-xs leading-6 text-[var(--ac-text-muted)]">
                <h2 className="font-bold text-[var(--ac-text)]">{text('ملاحظات للتأكد من الرصيد', 'How to verify the balance')}</h2>
                <p>{d.opening_date ? text('تاريخ الرصيد التأسيسي للنقد والبنوك: ', 'Cash/bank initial balance date: ') + d.opening_date : text('لم يسجل رصيد تأسيسي؛ الحساب يفترض صفر قبل أول حركة. أدخل الرصيد الفعلي إن كان موجوداً.', 'No initial balance is registered; zero is assumed before the first movement. Enter the actual balance if applicable.')}</p>
                {d.opening_date && d.from < d.opening_date && <p>{text('الفترة تبدأ قبل الرصيد التأسيسي؛ الحركات السابقة له غير محتسبة.', 'The period begins before the initial balance; earlier movements are not included.')}</p>}
                <p>{text('الحركات الملغاة والمصححة القديمة والشيكات غير المصروفة مستبعدة. حالة الشيك الحالية تطبق على تاريخ تسجيله؛ الرصيد التاريخي تقديري لعدم توفر تاريخ صرف مستقل هنا.', 'Voided or superseded movements and uncleared cheques are excluded. Current cheque status is applied to its recorded date; historical balances are estimates without a separate clearing date here.')}</p>
                <p>{text('دفعات وسلف الموظفين تخصم من سجلات الموظفين؛ لا تسجل نفس الدفعة كمصروف نقدي مرة ثانية. طريقة دفع الموظف غير محددة، لذلك لا يمكن استنتاج النقد الفعلي وحده من هذا الإجمالي.', 'Staff payments and advances are deducted from staff records; do not record the same payment again as a cash expense. Staff payment method is unspecified, so physical cash alone cannot be inferred from this total.')}</p>
                <Link href="/app/reports/balance-sheet" className="font-semibold text-[var(--ac-accent)]">{text('مراجعة الأرصدة الافتتاحية والميزانية', 'Review opening balances and balance sheet')}</Link>
            </section>
        </>}
    </ReportShell>;
}
