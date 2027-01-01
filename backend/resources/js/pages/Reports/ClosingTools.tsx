import { requestConfirmation } from '@/lib/confirmation';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { downloadCsv } from '@/pages/Finance/shared';
import { useState, type FormEvent } from 'react';
import { formatAmount, periodRange } from './periods';

type Asset = {
    id: number; name: string; code: string; cost: number; residual: number; months: number; currency: string;
    starts_on: string; booked: number; book_value: number; due: number; pending: Record<string, number>;
};
type Year = {
    year: number; closed: boolean; ready: boolean; balanced: boolean; currency: string; pending_assets: number;
    opening: { name: string; code: string; amount: number }[];
    months: { month: string; closed: boolean; ready: boolean; unposted_count: number; bank_unmatched: number;
        receivables: { matches: boolean }; payables: { matches: boolean } }[];
};

const panel = 'rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4';
const field = 'h-10 min-w-0 rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3';
const button = 'rounded-xl bg-[var(--ac-accent)] px-4 py-2 font-semibold text-white disabled:opacity-40';
const row = 'flex flex-wrap items-center gap-3 mt-4';

export function ClosingTools({ changed, select }: { changed: () => void; select: (month: string) => void }) {
    const ar = useLocale() === 'ar';
    const t = (a: string, e: string) => ar ? a : e;
    const last = periodRange('last_month').to.slice(0, 7);
    const [month, setMonth] = useState(last);
    const [year, setYear] = useState(periodRange('last_year').to.slice(0, 4));
    const [assets, setAssets] = useState<Asset[] | null>(null);
    const [review, setReview] = useState<Year | null>(null);
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState('');
    const [error, setError] = useState('');
    const headers = [t('الرمز', 'Code'), t('الأصل', 'Asset'), t('العملة', 'Currency'), t('البداية', 'Start'), t('الأشهر', 'Months'),
        t('الكلفة', 'Cost'), t('المتبقي النهائي', 'Residual'), t('الإهلاك المرحّل', 'Posted'), t('القيمة الدفترية', 'Book value'), t('بانتظار الترحيل', 'Pending')];
    const rows = assets?.map(a => [a.code, a.name, a.currency, a.starts_on, a.months, a.cost, a.residual, a.booked, a.book_value, a.due]) ?? [];

    async function run(action: () => Promise<void>) {
        setBusy(true);
        setNotice('');
        setError('');
        try {
            await action();
        } catch (failure) {
            setError(failure instanceof Error ? failure.message : t('تعذّر تنفيذ العملية.', 'Action failed.'));
        } finally {
            setBusy(false);
        }
    }

    function invalidate() {
        setAssets(null);
        setReview(null);
        changed();
    }

    async function register(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const form = event.currentTarget;
        const values = Object.fromEntries(new FormData(form));
        if (!await requestConfirmation(t('تسجيل الأصل بالبيانات المدخلة لجدولة إهلاكه؟', 'Register this asset for depreciation?'))) return;
        await run(async () => {
            await apiRequest('/api/fixed-assets', { method: 'POST', body: JSON.stringify(values) });
            form.reset();
            invalidate();
            setMonth(String(values.starts_on) > month ? String(values.starts_on) : month);
            setNotice(t('سُجّل الأصل. اعرض الجدول لمراجعة الأقساط قبل الترحيل.', 'Asset registered. Preview the schedule before posting.'));
        });
    }

    async function schedule(post: boolean) {
        if (post && !await requestConfirmation(t('ترحيل كل أقساط الإهلاك المعروضة حتى ', 'Post all pending charges through ') + month + '?')) return;
        await run(async () => {
            const response = post
                ? await apiRequest<{ data: Asset[] }>('/api/fixed-assets/depreciation', { method: 'POST', body: JSON.stringify({ through: month, confirm: true }) })
                : await apiRequest<{ data: Asset[] }>('/api/fixed-assets?through=' + month);
            if (post) {
                invalidate();
                setNotice(t('تم ترحيل الإهلاك.', 'Depreciation posted.'));
            }
            setAssets(response.data);
        });
    }

    async function annual(close: boolean) {
        if (close && !await requestConfirmation(t('إقفال جميع الأشهر المفتوحة في سنة ', 'Close all open months of ') + year + '?')) return;
        await run(async () => {
            setReview(null);
            const result = await apiRequest<{ data: Year }>('/api/accounting-years/' + year + (close ? '/close' : ''),
                close ? { method: 'POST', body: JSON.stringify({ confirm_year: year }) } : {});
            setReview(result.data);
            if (close) changed();
        });
    }

    return <div className="mt-5 space-y-3 text-sm">
        <details className={panel}>
            <summary className="cursor-pointer font-bold">{t('سجل الآلات والأصول وإهلاكها', 'Fixed assets and depreciation')}</summary>
            <p className="mt-3 leading-6">{t('للأصول المسجّلة تكلفتها مسبقًا في حساب 1500. الإضافة هنا لا تسجّل شراءً. يُوزّع الفرق بين الكلفة والقيمة المتبقية بالتساوي من شهر بدء الاستخدام. الترحيل للأشهر المنتهية فقط إلى مصروف الإهلاك ومجمع الإهلاك.', 'Use for assets already recorded in account 1500. Registration does not post a purchase. Straight-line charges start in the first service month. Posting covers completed months only.')}</p>
            <form onSubmit={register} className="mt-4 grid gap-3 sm:grid-cols-3 print:hidden">
                {[
                    ['code', t('رمز الأصل', 'Asset code'), 'text'], ['name', t('اسم الأصل', 'Asset name'), 'text'],
                    ['starts_on', t('أول شهر استعمال', 'First month in use'), 'month'], ['cost', t('الكلفة بعملة المنشأة', 'Cost in base currency'), 'number'],
                    ['residual', t('قيمة الخردة المتوقعة', 'Residual value'), 'number'], ['months', t('العمر بالأشهر', 'Useful life in months'), 'number'],
                ].map(([name, label, type]) => <label key={name} className="grid gap-1">{label}
                    <input name={name} type={type} required className={field} min={type === 'number' ? name === 'months' ? 1 : 0 : undefined}
                        step={type === 'number' && name !== 'months' ? '0.01' : undefined} defaultValue={name === 'residual' ? '0' : undefined} />
                </label>)}
                <button className={button} disabled={busy}>{t('تسجيل الأصل', 'Register asset')}</button>
            </form>
            <div className={row}>
                <label>{t('حتى شهر ', 'Through ')}<input className={field} type="month" disabled={busy} value={month} onChange={e => { setMonth(e.target.value); setAssets(null); }} /></label>
                <button className={field} disabled={busy || !month} onClick={() => schedule(false)}>{t('عرض السجل والجدول', 'Preview schedule')}</button>
                {!!assets?.length && <button className={field} onClick={() => downloadCsv('assets-' + month + '.csv', [headers, ...rows])}>CSV</button>}
            </div>
            {assets && <div className="mt-3 overflow-x-auto">
                {!assets.length ? t('لا أصول حتى هذا التاريخ.', 'No assets through this date.') :
                    <table className="w-full whitespace-nowrap text-start text-xs tabular-nums">
                        <thead><tr>{headers.map(h => <th key={h} className="p-2 text-start">{h}</th>)}</tr></thead>
                        <tbody>{rows.map((values, i) => <tr key={assets[i].id} className="border-t border-[var(--ac-line)]">
                            {values.map((v, j) => <td key={j} className="p-2">{typeof v === 'number' ? formatAmount(v) : v}</td>)}
                        </tr>)}</tbody>
                    </table>}
                {assets.filter(a => a.due > 0).map(a => <details key={a.id} className="my-3">
                    <summary className="cursor-pointer">{a.name} · {t('الأقساط المعلّقة', 'Pending charges')}</summary>
                    {Object.entries(a.pending).map(([date, amount]) => <p key={date} dir="ltr">{date} · {formatAmount(amount)} {a.currency}</p>)}
                </details>)}
                {assets.some(a => a.due > 0) && <button className={button} disabled={busy || month > last} onClick={() => schedule(true)}>{t('ترحيل الإهلاك حتى الشهر المحدد', 'Post through selected month')}</button>}
            </div>}
        </details>
        <details className={panel} open>
            <summary className="cursor-pointer font-bold">{t('الإقفال السنوي والأرصدة المرحّلة', 'Year-end close and carry-forward')}</summary>
            <div className={row}>
                <label>{t('السنة ', 'Year ')}<input type="number" min="1900" max={periodRange('last_year').to.slice(0, 4)} disabled={busy} value={year} className={field} onChange={e => { setYear(e.target.value); setReview(null); }} /></label>
                <button className={button} disabled={busy || year.length !== 4} onClick={() => annual(false)}>{t('فحص أشهر السنة', 'Review all months')}</button>
            </div>
            {review && <>
                <div className="mt-4 grid grid-cols-2 gap-2 md:grid-cols-4 xl:grid-cols-6">
                    {review.months.map(m => <button className={panel + (m.ready ? '' : ' border-amber-500')} key={m.month} onClick={() => select(m.month)}>
                        <bdi>{m.month}</bdi><div className="text-xs">{m.closed ? t('مقفل', 'Closed') : m.ready ? t('مطابق', 'Checked') : t('راجع التفاصيل', 'Review')}</div>
                        {!m.ready && <div className="text-xs">{t('غير مرحّل', 'Unposted')} {m.unposted_count} · {t('البنك', 'Bank')} {m.bank_unmatched} · {t('فروقات الذمم', 'Party checks failed')} {Number(!m.receivables.matches) + Number(!m.payables.matches)}</div>}
                    </button>)}
                </div>
                {!review.balanced && <p>{t('الميزانية غير متوازنة.', 'The balance sheet is out of balance.')}</p>}
                {!!review.pending_assets && <p className="mt-3">{t('أصول تحتاج ترحيل الإهلاك', 'Assets with pending depreciation')} · {review.pending_assets}</p>}
                <details className="my-4">
                    <summary className="cursor-pointer font-semibold">{t('أرصدة بداية ', 'Balances entering ')}{review.year + 1} · {review.currency}</summary>
                    <p className="my-2">{t('تستمر أرصدة الميزانية تلقائيًا من القيود السابقة، وتظهر النتيجة المتراكمة ضمن حقوق الملكية دون إنشاء قيد افتتاحي مكرر.', 'The ledger carries balances forward with accumulated earnings in equity. No duplicate opening entry is created.')}</p>
                    {review.opening.map((a, i) => <div key={i} className="flex justify-between border-t border-[var(--ac-line)] py-2"><span>{a.code} · {a.name}</span><bdi>{formatAmount(a.amount)}</bdi></div>)}
                </details>
                {review.closed ? t('السنة مقفلة', 'Year closed') : <button className={button} disabled={busy || !review.ready} onClick={() => annual(true)}>{t('إقفال السنة', 'Close year')}</button>}
            </>}
        </details>
        {busy && <p role="status">{t('جارٍ التنفيذ…', 'Working…')}</p>}
        {error && <p role="alert" className="text-red-600">{error}</p>}
        {notice && <p role="status">{notice}</p>}
    </div>;
}
