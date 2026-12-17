import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { formatAmount } from '@/pages/Reports/periods';
import { Note, StatCard, StatGrid, TableCard } from '@/pages/Reports/reportParts';
import { ReportShell } from '@/pages/Reports/ReportShell';
import { useReport } from '@/pages/Reports/useReport';
import { Link } from '@inertiajs/react';

type Row = { id: number; number: string; title: string; type: string; status: string; deadline: string; currency: string; budget: number | null; awarded_value: number | null; invited: number; submitted: number; purchase_order_id: number | null; created_at: string };
type Supplier = { id: number; name: string; invited: number; submitted: number; response_rate: number | null; wins: number };
type Currency = { currency: string; awarded_count: number; awarded_value: number; budget_count: number; known_budget: number; award_with_budget: number; budget_difference: number | null };
type Procurement = { as_of: string; totals: { tenders: number; by_status: Record<string, number>; overdue_open: number; invited: number; submitted: number; response_rate: number | null }; currencies: Currency[]; suppliers: Supplier[]; rows: Row[]; tenders_truncated: boolean; suppliers_truncated: boolean };

export default function ProcurementReport() {
    const ar = useLocale() === 'ar';
    const text = (a: string, e: string) => ar ? a : e;
    const report = useReport<Procurement>('/api/reports/procurement', text('تعذّر تحميل تقرير المناقصات.', 'The tender report could not be loaded.'));
    const data = report.data;
    const statuses: Record<string, string> = {draft: text('مسودة', 'Draft'), open: text('مفتوحة', 'Open'), closed: text('مغلقة للتقييم', 'Closed for evaluation'), awarded: text('مرسّاة', 'Awarded'), converted: text('محولة لأمر شراء', 'Converted to purchase order'), cancelled: text('ملغاة', 'Cancelled')};
    const money = (amount: number | null, currency: string) => amount === null ? '—' : formatAmount(amount) + ' ' + currency;
    const percent = (value: number | null) => value === null ? '—' : formatAmount(value) + '%';
    const tenderHeaders = [text('رقم الطلب', 'Tender'), text('العنوان', 'Title'), text('النوع', 'Type'), text('الحالة الحالية', 'Current status'), text('تاريخ الإنشاء', 'Created'), text('الموعد النهائي', 'Deadline'), text('الدعوات', 'Invitations'), text('العروض المستلمة', 'Received'), text('العملة', 'Currency'), text('الميزانية التقديرية', 'Estimated budget'), text('قيمة الترسية', 'Awarded value')];
    const supplierHeaders = [text('المورد', 'Supplier'), text('الدعوات', 'Invitations'), text('العروض المستلمة', 'Received'), text('نسبة الاستجابة %', 'Response rate %'), text('الترسيات', 'Wins')];
    const currencyHeaders = [text('العملة', 'Currency'), text('عدد الترسيات', 'Awards'), text('قيمة الترسيات', 'Awarded value'), text('عدد المقارنات بالميزانية', 'Budget comparisons'), text('الميزانية التقديرية المقارنة', 'Comparable estimated budget'), text('الترسية المقارنة', 'Comparable award value'), text('فرق الميزانية', 'Budget variance')];

    const exportData = () => {
        if (!data) return;
        downloadCsv('procurement-'+report.range.from+'-'+report.range.to+'.csv', [
            [text('من', 'From'), report.range.from, text('إلى', 'To'), report.range.to, text('الحالة كما في', 'Status as of'), data.as_of],
            [text('عدد الطلبات', 'Tender count'), data.totals.tenders, text('مفتوحة متأخرة', 'Open overdue'), data.totals.overdue_open, text('الدعوات', 'Invitations'), data.totals.invited, text('العروض', 'Received'), data.totals.submitted],
            [text('تفاصيل الطلبات (حتى 500)', 'Tender details (up to 500)')], tenderHeaders,
            ...data.rows.map(r => [r.number,r.title,r.type,statuses[r.status]??r.status,r.created_at,r.deadline,r.invited,r.submitted,r.currency,r.budget,r.awarded_value]),
            [],
            [text('نتائج الترسية حسب العملة', 'Award results by currency')], currencyHeaders,
            ...data.currencies.map(r=>[r.currency,r.awarded_count,r.awarded_value,r.budget_count,r.known_budget,r.award_with_budget,r.budget_difference]),
            [],
            [text('مشاركة الموردين (حتى 500)', 'Supplier participation (up to 500)')], supplierHeaders,
            ...data.suppliers.map(r=>[r.name,r.invited,r.submitted,r.response_rate,r.wins]),
        ]);
    };

    return <ReportShell ar={ar} title={text('أداء المناقصات والموردين','Tender & supplier participation')}
        question={text('تابع مراحل الطلبات ونسبة استجابة الموردين وفرق الترسية عن الميزانية التقديرية.','Track tender stages, supplier response rates and awards against estimated budgets.')}
        period={report.period} range={report.range} onChange={report.change} onExport={exportData}
        exportDisabled={!data} error={report.error} loading={report.loading} hasData={data!==null}>
        {data && <>
            <StatGrid>
                <StatCard label={text('إجمالي الطلبات','Tender count')} value={String(data.totals.tenders)}/>
                <StatCard label={text('مفتوحة بعد الموعد','Open overdue')} value={String(data.totals.overdue_open)}/>
                <StatCard label={text('مرسّاة أو محوّلة','Awarded or converted')} value={String((data.totals.by_status.awarded??0)+(data.totals.by_status.converted??0))}/>
                <StatCard label={text('استجابة الموردين','Supplier response')} value={percent(data.totals.response_rate)} hint={data.totals.submitted+' / '+data.totals.invited}/>
            </StatGrid>
            <Note>{text('الفترة تحدد تاريخ إنشاء الطلبات؛ الحالة والأرقام كما هي الآن. تُستبعد المسودات والملغاة من نسبة المشاركة. فرق الميزانية تقديري وليس وفراً محاسبياً محققاً. لا تُعرض أسعار العروض السرية غير المرسّاة.','The period selects tender creation dates; statuses and counts are current. Drafts and cancellations are excluded from participation. Budget variance is estimated, not realized accounting savings. Non-awarded sealed offer prices are not displayed.')}</Note>
            <div className="mt-6 grid grid-cols-2 gap-2 md:grid-cols-3 xl:grid-cols-6">
                {Object.entries(statuses).map(([key,label])=><div key={key} className="rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-3"><p className="text-xs text-[var(--ac-text-muted)]">{label}</p><p className="mt-2 text-lg font-semibold tabular-nums">{data.totals.by_status[key]??0}</p></div>)}
            </div>
            <h2 className="mt-6 mb-3 text-base font-semibold">{text('الترسيات والميزانية حسب العملة','Awards & budget by currency')}</h2>
            <TableCard><table className="w-full min-w-[850px] text-xs">
                <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]"><tr>{currencyHeaders.map(h=><th key={h} className="p-3 text-start">{h}</th>)}</tr></thead>
                <tbody>{data.currencies.map(r=><tr key={r.currency} className="border-t border-[var(--ac-line)]">{[r.currency,r.awarded_count,money(r.awarded_value,r.currency),r.budget_count,money(r.budget_count?r.known_budget:null,r.currency),money(r.budget_count?r.award_with_budget:null,r.currency),money(r.budget_difference,r.currency)].map((v,i)=><td key={i} className="p-3 tabular-nums">{v}</td>)}</tr>)}</tbody>
            </table>{data.currencies.length===0&&<p className="p-6 text-center text-sm text-[var(--ac-text-muted)]">{text('لا توجد ترسيات في هذه المجموعة','No awards in this cohort')}</p>}</TableCard>
            <h2 className="mt-6 mb-3 text-base font-semibold">{text('مشاركة الموردين','Supplier participation')}</h2>
            <TableCard><table className="w-full min-w-[560px] text-xs">
                <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]"><tr>{supplierHeaders.map(h=><th key={h} className="p-3 text-start">{h}</th>)}</tr></thead>
                <tbody>{data.suppliers.map(r=><tr key={r.id} className="border-t border-[var(--ac-line)]"><td className="p-3 font-semibold">{r.name}</td><td className="p-3">{r.invited}</td><td className="p-3">{r.submitted}</td><td className="p-3">{percent(r.response_rate)}</td><td className="p-3">{r.wins}</td></tr>)}</tbody>
            </table>{data.suppliers.length===0&&<p className="p-6 text-center text-sm">{text('لا توجد دعوات لطلبات منشورة','No invitations on published tenders')}</p>}</TableCard>
            {data.suppliers_truncated&&<Note>{text('يعرض الجدول أول 500 مورد. ضيّق الفترة لتصدير مجموعة أصغر.','Showing the first 500 suppliers. Narrow the period for a smaller export.')}</Note>}
            <h2 className="mt-6 mb-3 text-base font-semibold">{text('تفاصيل المناقصات','Tender details')}</h2>
            <TableCard><table className="w-full min-w-[1150px] text-xs">
                <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]"><tr>{tenderHeaders.map(h=><th key={h} className="p-3 text-start">{h}</th>)}</tr></thead>
                <tbody>{data.rows.map(r=><tr key={r.id} className="border-t border-[var(--ac-line)]">
                    <td className="p-3"><Link href={'/app/purchases/tenders?tender='+r.id} className="font-semibold text-[var(--ac-accent)]">{r.number}</Link></td>
                    {[r.title,r.type.toUpperCase(),statuses[r.status]??r.status,r.created_at.slice(0,10),r.deadline,r.invited,r.submitted,r.currency,money(r.budget,r.currency),money(r.awarded_value,r.currency)].map((v,i)=><td key={i} className="p-3">{v}</td>)}
                </tr>)}</tbody>
            </table>{data.rows.length===0&&<p className="p-6 text-center text-sm">{text('لا توجد مناقصات في هذه الفترة','No tenders in this period')}</p>}</TableCard>
            {data.tenders_truncated&&<Note>{text('يعرض الجدول أحدث 500 طلب؛ تشمل المؤشرات الإجمالية جميع الطلبات في الفترة.','Showing the latest 500 tenders; aggregate indicators include the full selected period.')}</Note>}
        </>}
    </ReportShell>;
}
