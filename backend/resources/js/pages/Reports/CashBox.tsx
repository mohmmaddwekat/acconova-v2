import { PhysicalCash, type PhysicalCashData } from '@/pages/Reports/PhysicalCash';
import { CashBoxAudit } from '@/pages/Reports/CashBoxAudit';
import { ElectricityExpenses, type ElectricityData } from '@/pages/Reports/ElectricityExpenses';
import { useLocale } from '@/lib/i18n';
import { cashCategoryLabel, downloadCsv } from '@/pages/Finance/shared';
import { formatAmount, periodRange } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { CashBoxReview } from '@/pages/Reports/CashBoxReview';

type Row = { key: string; incoming: number; outgoing: number; net: number };
type CashBox = {
    physical?: PhysicalCashData; can_confirm_physical?: boolean;
    electricity?: ElectricityData;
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
    const category = (key: string) => key === 'savings_contribution' ? text('أقساط الجمعيات المالية','Savings group contributions') : key === 'savings_payout' ? text('استلام الجمعيات المالية','Savings group payouts') : key === 'staff_disbursement' ? text('دفعات وسلف الموظفين', 'Staff payments and advances') : cashCategoryLabel(key, ar);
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
            ...(d.physical ? [[text('صافي النقد المؤكد دون الموظفين','Confirmed cash net excluding staff'),d.physical.net],[text('صافي النقد إذا كانت دفعات الموظفين نقدية','Cash net if staff payments are cash'),d.physical.net_if_staff_cash]] : []),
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
            <tbody>{rows.map(r => <tr key={r.key} className="border-t border-[var(--ac-line)]"><td className="p-2">{dimension === 'category' && r.key.startsWith('savings_') ? <Link className="text-[var(--ac-accent)] underline" href="/app/finance/savings-groups">{label(r.key)}</Link> : <button type="button" className="text-[var(--ac-accent)] underline" onClick={() => setFilter({[dimension]: r.key})}>{label(r.key)}</button>}</td>{[r.incoming, r.outgoing, r.net].map((v, i) => <td key={i} dir="ltr" className="p-2 text-end tabular-nums"><button type="button" disabled={v === 0 || (dimension === 'category' && r.key.startsWith('savings_'))} className="underline decoration-dotted disabled:no-underline" onClick={() => setFilter({[dimension]: r.key, ...(i === 0 ? {side: 'incoming'} : i === 1 ? {side: 'outgoing'} : {})})}>{formatAmount(v)}</button></td>)}</tr>)}
                {!rows.length && <tr><td colSpan={4} className="p-4 text-center text-[var(--ac-text-muted)]">{text('لا توجد حركات', 'No movements')}</td></tr>}
            </tbody>
        </table></div>
    </section>;
    return <ReportShell ar={ar} title={text('صندوق النقدية', 'Cash box')} question={text('كم قبضت ودفعت خلال الفترة؟ وما الرصيد المتراكم حسب الحركات المسجلة؟', 'How much came in and went out during the period, and what is the recorded cumulative balance?')} period={report.period} range={report.range} maxDate={periodRange('this_month').to} onChange={(period, range) => { setFilter({}); report.change(period, range); }} onExport={exportCsv} exportDisabled={!d} loading={report.loading} error={report.error} hasData={!!d}>
        {d && <>
            {d.physical && <PhysicalCash key={d.from+'|'+d.to} data={d.physical} ar={ar} amount={amount} canManage={!!d.can_confirm_physical} from={d.from} to={d.to} today={d.as_of} onSaved={()=>setVersion(v=>v+1)}/>}
            <section className="mt-5 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5">
                <p className="text-sm font-semibold text-[var(--ac-text)]">{text('صافي التسويات المسجلة (كل طرق الدفع المعتمدة) — ليس النقد الفعلي', 'Recorded settlement net (all settled methods) — not physical cash')}</p>
                <p dir="ltr" className="mt-1 text-xs text-[var(--ac-text-muted)]">{d.from} — {d.to}</p>
                <b dir="ltr" className="mt-2 block text-3xl tabular-nums text-[var(--ac-accent)]">{amount(d.net)}</b>
                <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{text('المقبوضات ناقص المدفوعات خلال هذه الفترة؛ بدون ترحيل رصيد الأشهر السابقة. ليس الربح المحاسبي أو النقد الموجود فعلياً.', 'Receipts minus payments within these dates, without prior balances. Not accounting profit or physical cash on hand.')}</p>
                <div className="mt-4 grid grid-cols-2 gap-3 border-t border-[var(--ac-line)] pt-3">
                    <div><p className="text-xs text-[var(--ac-text-muted)]">{text('إجمالي المقبوضات خلال الفترة', 'Receipts in period')}</p><b dir="ltr" className="mt-1 block text-lg tabular-nums">{amount(d.incoming)}</b></div>
                    <div><p className="text-xs text-[var(--ac-text-muted)]">{text('إجمالي المدفوعات خلال الفترة', 'Payments in period')}</p><b dir="ltr" className="mt-1 block text-lg tabular-nums">{amount(d.outgoing)}</b></div>
                </div>
            </section>
            <section className="mt-3 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4">
                <h2 className="font-bold">{text('الرصيد التراكمي المسجل — منفصل عن حركة الفترة', 'Recorded cumulative balance — separate from period movement')}</h2>
                <div className="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {([
                        [text('رصيد مرحّل من قبل الفترة', 'Balance brought forward'), d.opening],
                        [text('رصيد تأسيسي داخل الفترة', 'Initial balance in period'), d.opening_in_period],
                        [text('صافي حركة الفترة', 'Net movement in period'), d.net],
                        [text('الرصيد المتراكم حتى نهاية الفترة', 'Cumulative balance at period end'), d.closing],
                    ] as const).map(([label, value], index) => <div key={label} className="rounded-[12px] bg-[var(--ac-surface-soft)] p-3"><p className="text-xs text-[var(--ac-text-muted)]">{label}</p><b dir="ltr" className={'mt-1 block text-lg tabular-nums' + (index === 3 ? ' text-[var(--ac-accent)]' : '')}>{amount(value)}</b></div>)}
                </div>
                <p className="mt-3 text-xs text-[var(--ac-text-muted)]">{text('الرصيد المرحّل + الرصيد التأسيسي + صافي حركة الفترة = الرصيد المتراكم. الفترات التي تنتهي بنفس اليوم لها نفس الرصيد المتراكم حتى لو اختلفت المقبوضات والمدفوعات. يشمل جميع طرق الدفع وليس جرد الصندوق الفعلي.', 'Brought-forward balance + initial balance + period net = cumulative balance. Periods ending on the same day have the same cumulative balance even if receipts and payments differ. Includes all payment methods, not a physical cash count.')}</p>
                <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-[var(--ac-line)] pt-3"><span className="text-xs text-[var(--ac-text-muted)]">{text('الرصيد التراكمي المسجل اليوم (لا يتغير بتغيير الفترة)', 'Recorded cumulative balance today (independent of selected period)')} · {d.as_of}</span><b dir="ltr" className="tabular-nums">{amount(d.today)}</b></div>
            </section>
            <section className="mt-3 grid grid-cols-2 gap-3">{summaries.slice(-2).map(([label, value]) => <div key={label} className="rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-3"><p className="text-xs text-[var(--ac-text-muted)]">{label}</p><b dir="ltr" className="mt-1 block text-lg tabular-nums">{amount(value)}</b></div>)}</section>
            <section className="mt-4 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4">
                <h2 className="font-bold">{text('فصل النقد عن الشيكات وطرق الدفع الأخرى','Separate cash from cheques and other methods')}</h2>
                <p className="mt-1 text-xs text-[var(--ac-text-muted)]">{text('الصادر من «أخرى» والشيكات المصروفة مخصوم أصلاً من إجمالي الصندوق؛ الشيكات المعلقة لا تدخل الإجمالي. الجدول التالي تفصيل للصافي وليس خصماً جديداً.','Outgoing Other and cleared cheques are already deducted from the cash-box total. Pending cheques are excluded. This is a breakdown, not a second deduction.')}</p>
                <div className="mt-3 overflow-x-auto"><table className="w-full min-w-[360px] text-xs"><thead className="bg-[var(--ac-surface-soft)]"><tr>{[text('الطريقة','Method'),text('وارد','In'),text('صادر مخصوم','Out deducted'),text('الصافي','Net')].map(h=><th key={h} className="p-2 text-start">{h}</th>)}</tr></thead><tbody>{['cash','check','other','staff_unspecified'].map(key=>{const r=d.methods.find(m=>m.key===key);return <tr key={key} className="border-t border-[var(--ac-line)]"><td className="p-2">{method(key)}</td>{[r?.incoming??0,r?.outgoing??0,r?.net??0].map((v,i)=><td key={i} dir="ltr" className="p-2 text-end tabular-nums">{formatAmount(v)}</td>)}</tr>;})}</tbody></table></div>
                <div className="mt-3 rounded-xl bg-[var(--ac-surface-soft)] p-3"><p className="text-xs font-semibold">{text('صافي النقد فقط — إذا كانت كل دفعات الموظفين نقدية','Cash-only net — assuming all staff payments were cash')}</p><b dir="ltr" className="mt-1 block text-xl tabular-nums">{amount(d.methods.filter(r=>r.key==='cash'||r.key==='staff_unspecified').reduce((sum,r)=>sum+r.net,0))}</b><p className="mt-1 text-xs">{text('يستبعد كامل الوارد والصادر من الشيكات وأخرى والبنوك وباقي الطرق. هذا صافي حركة الفترة لا الرصيد الفعلي؛ طريقة دفع الموظفين غير مسجلة.','Excludes both incoming and outgoing cheques, Other, bank and remaining methods. Period net only, not actual cash on hand; staff methods are unspecified.')}</p></div>
            </section>
            <CashBoxAudit ar={ar} from={d.from} to={d.to} version={version} />
            <div className="mt-4 grid gap-4 xl:grid-cols-2">{table(text('تفصيل المقبوضات والمدفوعات حسب التصنيف', 'Receipts and payments by category'), d.categories, category, 'category')}{table(text('الحركة حسب طريقة الدفع', 'Movement by payment method'), d.methods, method, 'method')}</div>
            <section className="mt-4 rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4">
                <div className="flex flex-wrap items-center justify-between gap-2"><h2 className="font-bold">{text('حركات الشركاء ورأس المال', 'Partner and capital movements')}</h2><Link className="text-sm font-semibold text-[var(--ac-accent)]" href="/app/finance/partners">{text('إدارة الشركاء والأرباح', 'Manage partners & profits')}</Link></div>
                <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{text('تظهر الدفعات والإيداعات الفعلية في الإجمالي تلقائياً. اعتماد حصة أرباح لا يحرّك النقد. لا تسجل حركة الشريك مرة ثانية في المقبوضات أو النثريات.', 'Actual partner cash movements are already included in totals. Profit allocation does not move cash. Do not record partner movements again as receipts or expenses.')}</p>
                <div className="mt-3 grid grid-cols-2 gap-3">
                    <div><span className="text-xs">{text('إجمالي وارد الشركاء', 'Partner inflows')}</span><b dir="ltr" className="block">{amount(d.categories.filter(r => r.key.startsWith('partner_')).reduce((sum,r) => sum + r.incoming, 0))}</b></div>
                    <div><span className="text-xs">{text('إجمالي مدفوع للشركاء', 'Partner outflows')}</span><b dir="ltr" className="block">{amount(d.categories.filter(r => r.key.startsWith('partner_')).reduce((sum,r) => sum + r.outgoing, 0))}</b></div>
                </div>
            </section>
            <section className="mt-4 rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4">
                <div className="flex flex-wrap justify-between gap-2"><h2 className="font-bold">{text('الجمعيات المالية','Savings groups')}</h2><Link className="text-sm font-semibold text-[var(--ac-accent)]" href="/app/finance/savings-groups">{text('إدارة الجمعيات والأقساط','Manage savings groups')}</Link></div>
                <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{text('الأقساط المدفوعة والاستلام الفعلي داخل إجمالي الصندوق بالفعل، وليست مصروفاً أو ربحاً تشغيلياً.','Actual contributions and payouts are already included in the cash totals, not operating expense or profit.')}</p>
                <div className="mt-3 grid grid-cols-2 gap-3"><div><span className="text-xs">{text('الأقساط المدفوعة','Paid contributions')}</span><b dir="ltr" className="block">{amount(d.categories.find(r=>r.key==='savings_contribution')?.outgoing??0)}</b></div><div><span className="text-xs">{text('المبالغ المستلمة','Payouts received')}</span><b dir="ltr" className="block">{amount(d.categories.find(r=>r.key==='savings_payout')?.incoming??0)}</b></div></div>
            </section>
            {d.electricity && <ElectricityExpenses data={d.electricity} ar={ar} />}
            <div id="cash-box-review">
            <CashBoxReview ar={ar} from={d.from} to={d.to} currency={d.currency} today={d.today} filter={filter} onClearFilter={() => setFilter({})} onConverted={() => setVersion(v => v + 1)} />
            </div>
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
