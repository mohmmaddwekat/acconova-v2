import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { ArrowUpRight, ListChecks } from 'lucide-react';
import { useEffect, useState } from 'react';
import { formatAmount } from './periods';

type Audit = { duplicate_count: number; cross_count: number; first_negative_month: string | null; monthly_difference: number; drafts: {count:number}[] };
type Forecast = { required_opening:number; lowest_date:string|null; currency:string };
type Summary = { currency:string; period: {net_profit:{value:number|null;previous:number|null}; expenses:{value:number|null;previous:number|null}} };
type Props = { query:string; overview:Summary|null; cash:boolean; forecast:boolean; advisor:boolean; actual:boolean };

function useCheck<T>(path: string | null) {
    const [result, setResult] = useState<{path:string; data:T|null}>();
    useEffect(() => {
        if (!path) return;
        const controller = new AbortController();
        apiRequest<{data:T}>(path, {signal:controller.signal})
            .then(r => { if (!controller.signal.aborted) setResult({path,data:r.data}); })
            .catch(() => { if (!controller.signal.aborted) setResult({path,data:null}); });
        return () => controller.abort();
    }, [path]);
    return result?.path === path ? result?.data : undefined;
}

export function FinancialActions({query,overview,cash,forecast,advisor,actual}: Props) {
    const ar = useLocale() === 'ar';
    const t = (a:string,e:string) => ar ? a : e;
    const audit = useCheck<Audit>(cash ? '/api/reports/cash-box/audit'+query : null);
    const plan = useCheck<Forecast>(forecast ? '/api/reports/cash-forecast?weeks=8' : null);
    const actions: {message:string;href:string}[] = [];
    const auditUrl = '/app/reports/cash-box'+query+'&tab=audit';
    const forecastUrl = '/app/reports/cash-forecast';
    const income = '/app/reports/income-statement'+query;
    if (audit) {
        const duplicates = audit.duplicate_count + audit.cross_count;
        if (duplicates) actions.push({message:t('طابق السندات المتشابهة قبل أي حذف. عدد حالات الاشتباه ', 'Verify similar payments against originals before deleting. Candidates ') + duplicates, href:auditUrl});
        if (audit.first_negative_month) actions.push({message:t('راجع رصيد البداية وأول شهر سالب ', 'Check opening balance and first negative month ') + audit.first_negative_month, href:auditUrl});
        if (audit.monthly_difference !== 0) actions.push({message:t('راجع فرق تجميع الأشهر ', 'Review discrepancy in monthly rollup ') + formatAmount(audit.monthly_difference),href:auditUrl});
        const drafts = audit.drafts.reduce((s,d) => s + d.count,0);
        if (drafts) actions.push({message:t('راجع السندات المسودة المستبعدة من الصندوق ', 'Review draft vouchers excluded from cash ') + drafts,href:auditUrl});
    } else if (audit === null) actions.push({message:t('تعذر تدقيق الصندوق. افتح التقرير للتحقق.', 'Cash audit unavailable. Open report to check.'),href:auditUrl});
    if (plan?.lowest_date) actions.push({
        message:t('قارن السيولة المتاحة بحد التغطية المطلوب لثمانية أسابيع ', 'Compare available funds with the eight-week funding requirement ') +
            formatAmount(plan.required_opening)+' '+plan.currency+' · '+t('أدنى نقطة ', 'Low point ')+plan.lowest_date,href:forecastUrl,
    });
    if (plan === null) actions.push({message:t('تعذّر حساب السيولة. راجع العملات ومصادر التوقع.', 'Forecast unavailable. Check currency and inputs.'),href:forecastUrl});
    if (overview) {
        const {net_profit:net,expenses} = overview.period;
        if (net.value !== null && net.value < 0) actions.push({message:t('خسارة مسجّلة. افحص هوامش المنتجات والطلبيات ', 'Recorded loss. Review product and order margins ') + formatAmount(-net.value)+' '+overview.currency,href:'/app/reports/profitability'+query});
        if (expenses.value !== null && expenses.previous !== null && expenses.value > expenses.previous) actions.push({
            message:t('زادت المصاريف والأجور عن الفترة السابقة. راجع البنود التي تغيّرت بمجموع ', 'Costs and wages increased. Review the change of ') + formatAmount(expenses.value-expenses.previous)+' '+overview.currency,href:income,
        });
    }
    if (!cash && !advisor && !overview && !actual) return null;
    return <section className="my-4 rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 text-sm">
        <div className="flex flex-wrap items-center gap-3">
            <ListChecks className="text-[var(--ac-accent)]" size={20}/><h2 className="font-bold">{t('ما الذي يحتاج متابعة؟','Follow-up actions')}</h2>
            {advisor && <Link className="ms-auto font-semibold text-[var(--ac-accent)]" href="/app/ai/business-advisor">{t('المستشار الذكي','Business advisor')} ↗</Link>}
        </div>
        <div className="my-3 space-y-2">{actions.map(action => <Link key={action.message} href={action.href}
            className="flex items-center justify-between gap-3 rounded-lg bg-amber-500/10 p-3 hover:underline">
            {action.message}<ArrowUpRight className="shrink-0 rtl:-scale-x-100" size={16}/>
        </Link>)}
        {((cash && audit === undefined) || (forecast && plan === undefined)) ? <p role="status">{t('جارٍ الفحص…','Checking…')}</p>
            : !actions.length && <p className="text-xs">{t('لا تنبيهات من الفحوصات المتاحة هنا. راجع المطابقات أدناه.', 'No alerts from available checks here. Review reconciliations below.')}</p>}</div>
        <nav className="flex flex-wrap gap-4 text-xs font-semibold text-[var(--ac-accent)]">
            {cash && <Link href={auditUrl}>{t('تدقيق التكرار والصندوق','Duplicate and cash audit')}</Link>}
            {actual && <Link href={'/app/reports/actual-cash-flow'+query}>{t('تتبّع أوجه الصرف','Trace spending')}</Link>}
            {forecast && <Link href={forecastUrl}>{t('اختبار الاحتياطي والسيولة','Test liquidity and reserve')}</Link>}
        </nav>
    </section>;
}
