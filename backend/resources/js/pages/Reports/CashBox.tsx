import { PhysicalCash, type PhysicalCashData } from '@/pages/Reports/PhysicalCash';
import { CashBoxAudit } from '@/pages/Reports/CashBoxAudit';
import { useLocale } from '@/lib/i18n';
import { cashCategoryLabel, downloadCsv } from '@/pages/Finance/shared';
import { formatAmount, periodRange } from '@/pages/Reports/periods';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { Banknote, ClipboardCheck, LayoutDashboard, List, Scale } from 'lucide-react';
import { CashBoxReview } from '@/pages/Reports/CashBoxReview';

type Row = { key: string; incoming: number; outgoing: number; net: number };
type CashBox = {
    other_bridge?: {opening_effect:number;incoming:number;outgoing:number;net:number;opening_without_other:number;closing_without_other:number};
    physical?: PhysicalCashData; can_confirm_physical?: boolean;
    petty_drafts?: { count: number; total: number };
    from: string; to: string; currency: string; as_of: string; today: number;
    opening_date: string | null; opening_in_period: number; opening: number;
    incoming: number; outgoing: number; net: number; closing: number;
    staff_paid: number; pending_in: number; pending_out: number; categories: Row[]; methods: Row[]; sources?: (Row & { count: number })[];
};

type CashTab = 'overview' | 'statement' | 'physical' | 'adjustments' | 'audit';

const tabs: CashTab[] = ['overview', 'statement', 'physical', 'adjustments', 'audit'];
const panel = 'min-w-0 rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 sm:p-5';
const signColor = (value: number) => value < 0 ? 'text-red-600 dark:text-red-400' : value > 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-[var(--ac-text)]';

export default function CashBox() {
    const ar = useLocale() === 'ar';
    const text = (a: string, e: string) => ar ? a : e;
    const [version, setVersion] = useState(0);
    const [tab, setTab] = useState<CashTab>(() => {
        if (typeof window === 'undefined') return 'overview';
        const requested = new URLSearchParams(window.location.search).get('tab');
        return tabs.includes(requested as CashTab) ? requested as CashTab : 'overview';
    });
    const [filter, setFilter] = useState<{ category?: string; method?: string; side?: string }>({});
    const report = useReport<CashBox>('/api/reports/cash-box?refresh=' + version, text('تعذر تحميل صندوق النقدية. اختر فترة صحيحة حتى اليوم وتحقق من صلاحية النقد.', 'Could not load cash box. Choose dates through today and verify cash permission.'), 'this_month');
    const d = report.data;
    const [breakdown, setBreakdown] = useState<'category' | 'method'>('category');
    const showStatement = (next: {category?: string; method?: string; side?: string} = {}) => { setFilter(next); setTab('statement'); };
    const chooseTab = (next: CashTab) => { setFilter({}); setTab(next); };
    const methodNames: Record<string, string> = {
        cash: text('نقداً', 'Cash'), bank_transfer: text('حوالة بنكية', 'Bank transfer'),
        check: text('شيكات', 'Cheques'), card: text('بطاقة', 'Card'),
        electronic_wallet: text('محفظة إلكترونية', 'Electronic wallet'), direct_debit: text('خصم مباشر', 'Direct debit'),
        other: text('أخرى', 'Other'), staff_unspecified: text('دفعات موظفين (الطريقة غير محددة)', 'Staff payments (method not set)'),
    };
    const category = (key: string) => key === 'savings_contribution' ? text('أقساط الجمعيات المالية','Savings group contributions') : key === 'savings_payout' ? text('استلام الجمعيات المالية','Savings group payouts') : key === 'staff_disbursement' ? text('دفعات وسلف الموظفين', 'Staff payments and advances') : cashCategoryLabel(key, ar);
    const method = (key: string) => methodNames[key] ?? key;
    const source = (key: string) => ({cash: text('سندات القبض والصرف','Receipt & payment vouchers'),staff:text('دفعات وسلف الموظفين','Staff payments & advances'),partner:text('حركات الشركاء','Partner movements'),savings:text('الجمعيات المالية','Savings groups')} as Record<string,string>)[key] ?? key;
    const amount = (v: number) => formatAmount(v) + ' ' + (d?.currency ?? '');
    const summaries = d ? [
        [text('رصيد بداية الفترة', 'Opening balance'), d.opening],
        [text('رصيد تأسيسي داخل الفترة', 'Initial balance entered in period'), d.opening_in_period],
        [text('المقبوضات', 'Receipts'), d.incoming],
        [text('المدفوعات', 'Payments'), -d.outgoing],
        [text('صافي الحركة', 'Net movement'), d.net],
        [text('رصيد نهاية الفترة', 'Closing balance'), d.closing],
        [text('شيكات واردة معلقة (مشمولة بالإجمالي)', 'Pending incoming cheques (included in total)'), d.pending_in],
        [text('شيكات صادرة معلقة (مخصومة من الإجمالي)', 'Pending outgoing cheques (deducted from total)'), d.pending_out],
    ] as const : [];
    const exportCsv = () => {
        if (!d) return;
        downloadCsv('cash-box-' + d.from + '-' + d.to + '.csv', [
            [text('من', 'From'), d.from, text('إلى', 'To'), d.to, d.currency],
            [text('الرصيد المسجل اليوم', 'Recorded balance today'), d.today, d.as_of],
            ...(d.other_bridge ? [[text('صافي أثر أخرى قبل الفترة','Other effect before period'),d.other_bridge.opening_effect],[text('صافي أثر أخرى خلال الفترة','Other effect during period'),d.other_bridge.net],[text('رصيد التسويات بدون أخرى','Settlement balance excluding Other'),d.other_bridge.closing_without_other]] : []),
            ...summaries.map(([label, value]) => [label, value]),
            ...(d.physical ? [[text('صافي النقد المؤكد دون الموظفين','Confirmed cash net excluding staff'),d.physical.net],[text('صافي النقد إذا كانت دفعات الموظفين نقدية','Cash net if staff payments are cash'),d.physical.net_if_staff_cash]] : []),
            [text('التصنيف', 'Category'), text('المقبوض', 'In'), text('المدفوع', 'Out'), text('الصافي', 'Net')],
            ...d.categories.map(r => [category(r.key), r.incoming, r.outgoing, r.net]),
            [text('الطريقة', 'Method'), text('المقبوض', 'In'), text('المدفوع', 'Out'), text('الصافي', 'Net')],
            ...d.methods.map(r => [method(r.key), r.incoming, r.outgoing, r.net]),
            [text('المصدر','Source'),text('عدد الحركات','Entry count'),text('المقبوض','In'),text('المدفوع','Out'),text('الصافي','Net')],
            ...(d.sources ?? []).map(r => [source(r.key),r.count,r.incoming,r.outgoing,r.net]),
        ]);
    };
    const navigation = [
        { key: 'overview', label: text('نظرة عامة', 'Overview'), icon: LayoutDashboard },
        { key: 'statement', label: text('كشف الحركات', 'Statement'), icon: List },
        { key: 'physical', label: text('النقد والشيكات', 'Cash & cheques'), icon: Banknote },
        { key: 'adjustments', label: text('قيود الفروقات', 'Adjustments'), icon: Scale },
        { key: 'audit', label: text('التدقيق', 'Audit'), icon: ClipboardCheck },
    ] as const;
    const table = (rows: Row[], label: (key: string) => string, dimension: 'category' | 'method') => <div className="overflow-x-auto">
        <table className="w-full min-w-[400px] text-xs sm:text-sm">
            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]"><tr>{[text('البند', 'Item'), text('مقبوض', 'In'), text('مدفوع', 'Out'), text('الفرق (مقبوض − مدفوع)', 'Difference (in − out)')].map((h,i) => <th key={h} className={'px-3 py-3 font-medium ' + (i ? 'text-end' : 'text-start')}>{h}</th>)}</tr></thead>
            <tbody>{rows.map(r => <tr key={r.key} className="border-t border-[var(--ac-line)] hover:bg-[var(--ac-surface-soft)]">
                <td className="px-3 py-3"><button type="button" className="text-start font-medium text-[var(--ac-accent)]" onClick={() => showStatement({[dimension]:r.key})}>{label(r.key)}</button></td>
                {[r.incoming,r.outgoing,r.net].map((v,i)=><td key={i} dir="ltr" className={'whitespace-nowrap px-3 py-3 text-end tabular-nums '+(i===2?signColor(v):'')}><button type="button" disabled={v===0} className="hover:underline disabled:no-underline" onClick={()=>showStatement({[dimension]:r.key,...(i===0?{side:'incoming'}:i===1?{side:'outgoing'}:{})})}>{v===0?'—':formatAmount(v)}</button></td>)}
            </tr>)}
            {!rows.length && <tr><td colSpan={4} className="p-6 text-center text-[var(--ac-text-muted)]">{text('لا توجد حركات', 'No movements')}</td></tr>}</tbody>
            {d && <tfoot className="border-t border-[var(--ac-line)] bg-[var(--ac-surface-soft)] font-semibold"><tr><td className="px-3 py-3">{text('الإجمالي','Total')}</td>{[d.incoming,d.outgoing,d.net].map((v,i)=><td key={i} dir="ltr" className="whitespace-nowrap px-3 py-3 text-end tabular-nums">{formatAmount(v)}</td>)}</tr></tfoot>}
        </table>
    </div>;
    return <ReportShell ar={ar} title={text('صندوق النقدية','Cash box')} question={text('كشف موحد للمقبوضات والمدفوعات المعتمدة مع رصيد تراكمي وتدقيق المصادر.','Unified posted receipts and payments, running balance and source reconciliation.')} period={report.period} range={report.range} maxDate={periodRange('this_month').to} onChange={(period, range) => {setFilter({}); report.change(period,range);}} onExport={exportCsv} exportDisabled={!d} loading={report.loading} error={report.error} hasData={!!d}>
        {d && <>
            <nav aria-label={text('أقسام صندوق النقدية','Cash box sections')} className="mt-5 flex flex-wrap gap-1 rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-1.5 print:hidden">
                {navigation.map(({key,label,icon:Icon})=><button key={key} type="button" aria-pressed={tab===key} onClick={()=>chooseTab(key)} className={'inline-flex min-h-10 flex-1 basis-auto items-center justify-center gap-2 rounded-xl px-3 py-2 text-xs font-semibold transition sm:flex-none sm:text-sm '+(tab===key?'bg-[var(--ac-accent-solid)] text-white':'text-[var(--ac-text-muted)] hover:bg-[var(--ac-surface-soft)] hover:text-[var(--ac-text)]')}><Icon size={16} className="shrink-0"/>{label}</button>)}
            </nav>

            {(tab === 'overview' || tab === 'statement') && !!d.petty_drafts?.count && (
                <div className="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm" role="status">
                    <span>{text('مسودات نثريات لم تُخصم من الصندوق', 'Petty drafts excluded from the cash box')} ({d.petty_drafts.count}) · <bdi className="font-semibold">{amount(d.petty_drafts.total)}</bdi></span>
                    <Link className="font-semibold text-[var(--ac-accent)] underline print:hidden" href={'/app/finance/petty-expenses?status=draft&date_from=' + d.from + '&date_to=' + d.to + '&currency=' + d.currency}>
                        {text('مراجعة المسودات', 'Review drafts')}
                    </Link>
                </div>
            )}

            <div className={tab==='overview'?'mt-4 space-y-4':'hidden print:block print:space-y-4'}>
                {d.physical && <section className={panel}>
                    <h2 className="font-semibold">{text('النقد المسجل خلال الفترة (دون الشيكات وأخرى غير المؤكدة)','Recorded period cash (excluding unconfirmed cheques and Other)')}</h2>
                    <bdi className={'mt-2 block text-3xl font-bold '+signColor(d.physical.net_if_staff_cash)}>{amount(d.physical.net_if_staff_cash)}</bdi>
                    <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{text('صافي المقبوض ناقص المدفوع، بافتراض دفع الموظفين نقداً. لا يمثل النقد الموجود قبل إضافة رصيد بداية مؤكد.','Receipts less payments assuming staff were paid in cash. This is not cash on hand without a verified opening balance.')}</p>
                    <button className="mt-2 text-sm font-semibold text-[var(--ac-accent)]" type="button" onClick={()=>chooseTab('physical')}>{text('مطابقة الرصيد الفعلي وتصنيف الشيكات','Reconcile actual balance and classify cheques')}</button>
                </section>}
                {d.other_bridge && <section className={panel}>
                    <h2 className="font-semibold">{text('كيف أثرت طريقة «أخرى» على الرصيد؟','How Other affects the recorded balance')}</h2>
                    <div className="mt-3 grid gap-2 sm:grid-cols-3">{([[text('أثر الفترات السابقة','Prior-period effect'),d.other_bridge.opening_effect],[text('أثر الفترة المختارة','Selected period effect'),d.other_bridge.net],[text('رصيد التسويات لو استبعدنا كل أخرى','Settlement balance excluding all Other'),d.other_bridge.closing_without_other]] as const).map(([label,value])=><div key={label} className="rounded-xl bg-[var(--ac-surface-soft)] p-3"><p className="text-xs">{label}</p><bdi className={'mt-1 block font-semibold '+signColor(value)}>{amount(value)}</bdi></div>)}</div>
                    <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{text('هذه مقارنة تشخيصية وليست رصيداً نقدياً؛ قد تشمل باقي وسائل التسوية. لا تتغير الذمم أو المصاريف.','Diagnostic comparison, not cash on hand: other settlement channels may remain. Party balances and expenses are unchanged.')}</p>
                </section>}
                <section className={panel+' overflow-hidden'}>
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div><p className="text-sm font-medium text-[var(--ac-text-muted)]">{text('رصيد التسويات شامل وسائل الدفع في نهاية الفترة','All-method recorded settlement closing balance')}</p><bdi className={'mt-2 block text-3xl font-bold tabular-nums sm:text-4xl '+signColor(d.closing)}>{amount(d.closing)}</bdi><p className="mt-2 text-xs text-[var(--ac-text-muted)]">{d.from} — {d.to} · {text('يشمل وسائل التسوية المسجلة، وليس النقد في اليد فقط','Includes recorded settlements, not just physical cash')}</p></div>
                        <div className="flex flex-wrap gap-2 print:hidden"><button type="button" className="rounded-lg border border-[var(--ac-line)] px-3 py-2 text-sm font-semibold" onClick={()=>showStatement()}>{text('كشف الحركات','View ledger')}</button><button type="button" className="rounded-lg bg-[var(--ac-accent-solid)] px-3 py-2 text-sm font-semibold text-white" onClick={()=>chooseTab('audit')}>{text('تدقيق الحساب','Audit')}</button></div>
                    </div>
                    <div className="mt-5 grid gap-2 sm:grid-cols-4">
                        {([[text('الرصيد المرحّل','Carried balance'),d.opening+d.opening_in_period],[text('المقبوضات +','Receipts +'),d.incoming],[text('المدفوعات −','Payments −'),d.outgoing],[text('صافي الحركة','Net movement'),d.net]] as const).map(([label,value])=><div key={label} className="rounded-xl bg-[var(--ac-surface-soft)] p-3"><p className="text-xs text-[var(--ac-text-muted)]">{label}</p><bdi className="mt-1 block text-lg font-semibold tabular-nums">{amount(value)}</bdi></div>)}
                    </div>
                    <div className="mt-3 flex h-2 overflow-hidden rounded-full bg-[var(--ac-surface-soft)]" role="img" aria-label={text('نسبة المقبوضات والمدفوعات','Receipts and payments proportions')}><div className="bg-emerald-500" style={{width: (d.incoming+d.outgoing>0?100*d.incoming/(d.incoming+d.outgoing):0)+'%'}}/><div className="bg-rose-500" style={{width: (d.incoming+d.outgoing>0?100*d.outgoing/(d.incoming+d.outgoing):0)+'%'}}/></div>
                </section>
                {d.physical && <section className={panel}>
                    <div className="flex flex-wrap items-center justify-between gap-2"><div><h2 className="font-semibold">{text('حركة النقد الفعلي','Physical cash activity')}</h2><p className="mt-1 text-xs text-[var(--ac-text-muted)]">{text('النقد المؤكد فقط؛ لا يشمل دفعات الموظفين غير محددة الطريقة.','Confirmed cash only; excludes staff payments with unspecified method.')}</p></div><button type="button" onClick={()=>chooseTab('physical')} className="text-sm font-semibold text-[var(--ac-accent)] print:hidden">{text('مراجعة وتصنيف','Review & classify')}</button></div>
                    <div className="mt-3 grid gap-2 sm:grid-cols-3">{([[text('مقبوض نقداً','Cash in'),d.physical.incoming],[text('مدفوع نقداً','Cash out'),d.physical.outgoing],[text('صافي النقد المؤكد','Confirmed net'),d.physical.net]] as const).map(([label,value])=><div key={label} className="rounded-xl bg-[var(--ac-surface-soft)] p-3"><p className="text-xs text-[var(--ac-text-muted)]">{label}</p><bdi className="mt-1 block text-lg font-semibold tabular-nums">{amount(value)}</bdi></div>)}</div>
                </section>}
                {d.sources && <section className={panel}>
                    <div className="mb-3"><h2 className="font-semibold">{text('من أين جاءت الأرقام؟','Where the totals come from')}</h2><p className="mt-1 text-xs text-[var(--ac-text-muted)]">{text('إجماليات المصادر من نفس كشف الحركات، دون جمع الفواتير مرة أخرى.','Source totals from the same ledger, without counting invoices again.')}</p></div>
                    <div className="overflow-x-auto"><table className="w-full min-w-[460px] text-sm"><thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]"><tr>{[text('المصدر','Source'),text('الحركات','Entries'),text('مقبوض','In'),text('مدفوع','Out'),text('الصافي','Net')].map(label=><th key={label} className="px-2 py-3 text-start font-medium">{label}</th>)}</tr></thead><tbody>{d.sources.map(r=><tr key={r.key} className="border-b border-[var(--ac-line)]"><td className="px-2 py-3 font-medium">{source(r.key)}</td><td className="px-2 py-3 tabular-nums">{r.count}</td>{[r.incoming,r.outgoing,r.net].map((value,i)=><td key={i} className="px-2 py-3 tabular-nums"><bdi>{formatAmount(value)}</bdi></td>)}</tr>)}</tbody><tfoot className="font-semibold"><tr><td className="px-2 py-3">{text('الإجمالي','Total')}</td><td className="px-2 py-3">{d.sources.reduce((sum,r)=>sum+r.count,0)}</td>{[d.incoming,d.outgoing,d.net].map((value,i)=><td key={i} className="px-2 py-3"><bdi>{formatAmount(value)}</bdi></td>)}</tr></tfoot></table></div>
                </section>}
                <div className="grid gap-3 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                    <section className={panel}>
                        <h2 className="font-semibold">{text('كيف وصلنا إلى الرصيد','How the balance is built')}</h2>
                        <p className="mt-1 text-xs text-[var(--ac-text-muted)]">{text('حسب السجلات المسجلة، وليس جرداً فعلياً للنقد','Based on recorded entries, not a physical cash count')}</p>
                        <div className="mt-4 divide-y divide-[var(--ac-line)]">
                            {([
                                [text('رصيد قبل بداية هذه الفترة','Balance before this period'),d.opening,true],
                                [text('رصيد تأسيسي داخل الفترة','Initial balance in period'),d.opening_in_period,d.opening_in_period!==0],
                                [text('صافي حركة الفترة','Period net movement'),d.net,true],
                            ] as const).filter(r=>r[2]).map(([label,value])=><div key={label} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm"><span className="text-[var(--ac-text-muted)]">{label}</span><bdi className={'font-semibold tabular-nums '+signColor(value)}>{amount(value)}</bdi></div>)}
                            <div className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm font-bold"><span>{text('الرصيد في نهاية الفترة','Closing balance')}</span><bdi className={'tabular-nums '+signColor(d.closing)}>{amount(d.closing)}</bdi></div>
                            {(d.opening<0||d.net<0||d.closing<0)&&<p className="py-3 text-xs leading-5 text-[var(--ac-text-muted)]">{text('الرقم السالب (بالأحمر) يعني أن المدفوع أكثر من المقبوض في ذلك البند أو تلك الفترة.','A negative number (in red) means more was paid out than received for that item or period.')}</p>}
                            {d.to!==d.as_of&&<div className="flex flex-wrap justify-between gap-2 pt-3 text-xs text-[var(--ac-text-muted)]"><span>{text('الرصيد حتى اليوم','Balance as of today')} · {d.as_of}</span><bdi>{amount(d.today)}</bdi></div>}
                        </div>
                        {d.opening<0&&<p role="alert" className="mt-3 rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs leading-5 text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-200">{text('الرصيد المرحّل سالب حسب السجلات. تحقق من رصيد البداية والمقبوضات والمدفوعات قبل أي تصحيح.','The recorded carried balance is negative. Verify the opening balance, receipts and payments before any correction.')} <Link href="/app/reports/balance-sheet" className="font-semibold underline">{text('إدخال الرصيد الافتتاحي','Enter opening balance')}</Link></p>}
                        {!d.opening_date&&<p className="mt-3 rounded-xl bg-[var(--ac-surface-soft)] p-3 text-xs leading-5 text-[var(--ac-text-muted)]">{text('لم يُسجَّل رصيد افتتاحي، لذلك يبدأ الحساب من الصفر.','No opening balance recorded, so counting starts from zero.')} <Link href="/app/reports/balance-sheet" className="font-semibold text-[var(--ac-accent)]">{text('مراجعة الأرصدة','Review balances')}</Link></p>}
                        {d.opening_date&&d.from<d.opening_date&&<p className="mt-2 text-xs text-[var(--ac-text-muted)]">{text('الحركات السابقة للرصيد التأسيسي غير محتسبة:','Movements before the initial balance are excluded:')} {d.opening_date}</p>}
                    </section>
                    <section className={panel}>
                        <h2 className="font-semibold">{text('الشيكات المعلقة حتى نهاية الفترة','Outstanding cheques through period end')}</h2>
                        <div className="mt-3 space-y-2">
                            <div className="flex flex-wrap justify-between gap-2 rounded-xl bg-[var(--ac-surface-soft)] p-3 text-sm"><span>{text('شيكات واردة','Incoming')}</span><bdi className="font-semibold tabular-nums">{amount(d.pending_in)}</bdi></div>
                            <div className="flex flex-wrap justify-between gap-2 rounded-xl bg-[var(--ac-surface-soft)] p-3 text-sm"><span>{text('شيكات صادرة','Outgoing')}</span><bdi className="font-semibold tabular-nums">{amount(d.pending_out)}</bdi></div>
                        </div>
                        <p className="mt-2 text-xs leading-5 text-[var(--ac-text-muted)]">{text('يشمل ما سُجل قبل بداية الفترة ولم يُصرف حسب الحالة الحالية. لا يمثل كشفاً تاريخياً لحالات الصرف ولا نقداً فعلياً.','Includes earlier entries still pending by current status. Not historical clearing status or physical cash.')}</p>
                        {d.physical&&d.physical.review_count>0&&<button type="button" onClick={()=>chooseTab('physical')} className="mt-3 flex w-full items-center justify-between gap-2 rounded-xl border border-[var(--ac-line)] px-3 py-3 text-sm font-medium text-[var(--ac-accent)] print:hidden"><span>{text('حركات تحتاج مراجعة','Entries needing review')}</span><b>{d.physical.review_count}</b></button>}
                        <button type="button" onClick={()=>chooseTab('audit')} className="mt-2 flex w-full items-center gap-2 rounded-xl border border-[var(--ac-line)] px-3 py-3 text-sm font-medium text-[var(--ac-accent)] print:hidden"><ClipboardCheck size={16}/>{text('تدقيق الرصيد شهرياً','Audit balance by month')}</button>
                    </section>
                </div>

                <section className={panel}>
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div><h2 className="font-semibold">{text('تفصيل حركة الفترة','Period breakdown')}</h2><p className="mt-1 text-xs text-[var(--ac-text-muted)]">{text('اضغط على أي مبلغ لعرض سنداته.','Select an amount to view its records.')}</p></div>
                        <div className="flex gap-1 rounded-xl bg-[var(--ac-surface-soft)] p-1 print:hidden">{(['category','method'] as const).map(key=><button type="button" key={key} aria-pressed={breakdown===key} onClick={()=>setBreakdown(key)} className={'rounded-lg px-3 py-2 text-xs font-semibold '+(breakdown===key?'bg-[var(--ac-surface)] text-[var(--ac-accent)] shadow-sm':'text-[var(--ac-text-muted)]')}>{key==='category'?text('حسب البند','By category'):text('حسب الطريقة','By method')}</button>)}</div>
                    </div>
                    {breakdown==='category'?table(d.categories,category,'category'):table(d.methods,method,'method')}
                </section>
            </div>

            <div className="min-w-0 print:hidden">
                {tab==='physical'&&d.physical&&<PhysicalCash key={d.from+'|'+d.to} data={d.physical} ar={ar} amount={amount} canManage={!!d.can_confirm_physical} from={d.from} to={d.to} today={d.as_of} onSaved={()=>setVersion(v=>v+1)}/>}
                {tab==='physical'&&!d.physical&&<p className={panel+' mt-4 text-sm'}>{text('تفاصيل النقد غير متاحة لهذه الفترة.','Cash details are unavailable for this period.')}</p>}
                {(tab==='statement'||tab==='adjustments')&&<div id="cash-box-review"><CashBoxReview key={tab} mode={tab} ar={ar} from={d.from} to={d.to} currency={d.currency} filter={filter} onClearFilter={()=>setFilter({})} onConverted={()=>setVersion(v=>v+1)}/></div>}
                {tab==='audit'&&<CashBoxAudit ar={ar} from={d.from} to={d.to} version={version} onReview={()=>chooseTab('adjustments')}/>}
            </div>
            <p className="mt-4 text-xs leading-5 text-[var(--ac-text-muted)]">{text('المبالغ حسب السجلات المعتمدة؛ ليست ربحاً محاسبياً. تُستبعد الشيكات المرتجعة والملغاة.','Amounts reflect posted records, not accounting profit. Returned and cancelled cheques are excluded.')}</p>
        </>}
    </ReportShell>;
}
