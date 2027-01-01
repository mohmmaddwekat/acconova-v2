import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { formatAmount } from '@/pages/Reports/periods';
import { Chip, Note, Sentence, StatCard, StatGrid, TableCard } from '@/pages/Reports/reportParts';
import { ReportShell } from '@/pages/Reports/ReportShell';
import type { AppPageProps } from '@/types/app';
import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Forecast = {
    daily: Record<string, number>;
    required_opening: number;
    lowest_date: string | null;
    from: string;
    to: string;
    weeks: Array<{ from: string; to: string; in: number; out: number; net: number; cumulative: number }>;
    totals: { in: number; out: number; net: number };
    items: Array<{ date: string; direction: 'in' | 'out'; kind: 'cheque' | 'invoice' | 'repeating' | 'payroll'; label: string; amount: number }>;
    unscheduled: { receivables: number; payables: number };
};

export default function CashForecastReport() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const currency = usePage<AppPageProps>().props.workspace.activeOrganization?.currency ?? '';
    const [opening, setOpening] = useState('');
    const [reserve, setReserve] = useState('0');
    const [weeks, setWeeks] = useState(8);
    const [data, setData] = useState<Forecast | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        const controller = new AbortController();

        setData(null);
        setLoading(true);
        setError('');

        apiRequest<{ data: Forecast }>('/api/reports/cash-forecast?weeks=' + weeks, { signal: controller.signal })
            .then((response) => { if (!controller.signal.aborted) setData(response.data); })
            .catch(() => {
                if (! controller.signal.aborted) {
                    setError(text('تعذّر تحميل التوقع.', 'The forecast could not be loaded.'));
                }
            })
            .finally(() => {
                if (! controller.signal.aborted) {
                    setLoading(false);
                }
            });

        return () => controller.abort();
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [weeks]);

    const known = opening !== '' && reserve !== '' && Number(reserve) >= 0;
    const headroom = Math.round((Number(opening) - Number(reserve)) * 100);
    const breach = !known || !data ? null : headroom < 0 ? data.from : Object.entries(data.daily).find(([, net]) => headroom + Math.round(net * 100) < 0)?.[0];
    const widest = Math.max(1, ...(data?.weeks ?? []).flatMap((week) => [week.in, week.out]));
    const kindName = (kind: string): string => kind === 'cheque' ? text('شيك', 'Cheque') : kind === 'invoice' ? text('فاتورة', 'Invoice') : kind === 'payroll' ? text('رواتب', 'Payroll') : text('دفعة متكررة', 'Repeating');
    const label = (item: Forecast['items'][number]): string => (item.kind === 'payroll' ? text('رواتب متوقعة (متوسط آخر 3 أشهر)', 'Expected wages (average of the last 3 months)') : item.label);
    const day = (value: string): string => new Intl.DateTimeFormat(ar ? 'ar' : 'en', { day: 'numeric', month: 'short' }).format(new Date(value + 'T00:00:00'));

    return (
        <ReportShell
            ar={ar}
            title={text('توقع السيولة', 'Cash forecast')}
            question={text('ما المعروف أنه سيدخل ويخرج في الأسابيع القادمة؟', 'What is known to come in and go out over the coming weeks?')}
            error={error}
            loading={loading}
            hasData={data !== null}
        >
            <div className="mt-4 inline-flex overflow-hidden rounded-[12px] border border-[var(--ac-line)] print:hidden">
                {[4, 8, 13].map((count) => (
                    <button key={count} type="button" onClick={() => setWeeks(count)} className={'px-5 py-2 text-xs font-bold ' + (weeks === count ? 'bg-[var(--ac-accent)] text-white' : 'bg-[var(--ac-surface)]')}>
                        {count} {text('أسابيع', 'weeks')}
                    </button>
                ))}
            </div>

            {data && (
                <>
                    <section className="my-4 rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 text-sm">
                        <h2 className="font-bold">{text('الإنذار المبكر للسيولة', 'Liquidity warning')}</h2>
                        <p className="my-2">{text('أقل رصيد بداية لتغطية صافي الاستحقاقات اليومية المجدولة', 'Opening funds needed to cover scheduled daily net flows')} · <bdi>{formatAmount(data.required_opening)} {currency}</bdi> {data.lowest_date && <bdi>{data.lowest_date}</bdi>}</p>
                        <div className="flex flex-wrap gap-4">
                            <label>{text('المتاح قبل حركات اليوم', 'Available before today’s flows')} <input type="number" step="0.01" className="w-32 rounded-lg border border-[var(--ac-line)] bg-transparent p-2" value={opening} onChange={e => setOpening(e.target.value)} /></label>
                            <label>{text('الاحتياطي المطلوب', 'Minimum reserve')} <input min="0" type="number" step="0.01" className="w-32 rounded-lg border border-[var(--ac-line)] bg-transparent p-2" value={reserve} onChange={e => setReserve(e.target.value)} /></label>
                        </div>
                        <p role="status" className={'mt-3 font-bold ' + (breach ? 'text-red-600' : '')}>
                            {!known ? text('أدخل الرصيد والاحتياطي لمعرفة موعد العجز المحتمل.', 'Enter your balance and reserve to check for shortfalls.')
                                : breach ? <>{text('أول عجز متوقّع عن الاحتياطي', 'First projected reserve breach')} <bdi>{breach}</bdi> · {text('أقصى عجز', 'Largest shortfall')} <bdi>{formatAmount(data.required_opening - headroom / 100)} {currency}</bdi></>
                                : text('الرصيد يغطي الاستحقاقات المجدولة والاحتياطي.', 'Projected balances cover scheduled flows and the reserve.')}
                        </p>
                    </section>
                    <StatGrid>
                        <StatCard label={text('سيدخل', 'Coming in')} value={formatAmount(data.totals.in)} currency={currency} tone="text-emerald-700" />
                        <StatCard label={text('سيخرج', 'Going out')} value={formatAmount(data.totals.out)} currency={currency} tone="text-red-700" />
                        <StatCard label={text('الصافي', 'Net')} value={formatAmount(data.totals.net)} currency={currency} tone={data.totals.net >= 0 ? 'text-emerald-700' : 'text-red-700'} />
                        <StatCard label={text('الفترة', 'Period')} value={weeks + ' ' + text('أسابيع', 'weeks')} hint={data.from + ' → ' + data.to} />
                    </StatGrid>

                    <Sentence>
                        {text(
                            'في الأسابيع ' + weeks + ' القادمة المعروف أنه سيدخل ' + formatAmount(data.totals.in) + ' ' + currency + ' ويخرج ' + formatAmount(data.totals.out) + '، فالصافي ' + formatAmount(data.totals.net) + '. هذا ما له تاريخ معلوم فقط.',
                            'Over the next ' + weeks + ' weeks ' + formatAmount(data.totals.in) + ' ' + currency + ' is known to come in and ' + formatAmount(data.totals.out) + ' to go out, so the net is ' + formatAmount(data.totals.net) + '. This is only what has a known date.',
                        )}
                    </Sentence>

                    <TableCard title={text('أسبوعاً بأسبوع', 'Week by week')}>
                        <table className="w-full min-w-[640px] text-xs">
                            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                <tr>
                                    <th className="px-4 py-3 text-start font-semibold">{text('الأسبوع', 'Week')}</th>
                                    <th className="px-3 py-3 text-start font-semibold">{text('الحركة', 'Movement')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('يدخل', 'In')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-semibold">{text('يخرج', 'Out')}</th>
                                    <th dir="ltr" className="px-3 py-3 text-end font-bold text-[var(--ac-text)]">{text('الصافي', 'Net')}</th>
                                    <th dir="ltr" className="px-4 py-3 text-end font-semibold">{text('التراكمي', 'Running total')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.weeks.map((week) => (
                                    <tr key={week.from} className="border-t border-[var(--ac-line)]">
                                        <td className="whitespace-nowrap px-4 py-2.5 text-start font-semibold">{day(week.from)} – {day(week.to)}</td>
                                        <td className="px-3 py-2.5">
                                            <div className="space-y-1">
                                                <div className="h-1.5 w-32 overflow-hidden rounded-full bg-[var(--ac-surface-soft)]"><div className="h-full rounded-full bg-emerald-500" style={{ width: (week.in / widest) * 100 + '%' }} /></div>
                                                <div className="h-1.5 w-32 overflow-hidden rounded-full bg-[var(--ac-surface-soft)]"><div className="h-full rounded-full bg-red-500" style={{ width: (week.out / widest) * 100 + '%' }} /></div>
                                            </div>
                                        </td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums text-emerald-700">{week.in > 0 ? formatAmount(week.in) : '—'}</td>
                                        <td dir="ltr" className="px-3 py-2.5 text-end tabular-nums text-red-700">{week.out > 0 ? formatAmount(week.out) : '—'}</td>
                                        <td dir="ltr" className={'px-3 py-2.5 text-end font-bold tabular-nums ' + (week.net >= 0 ? 'text-emerald-700' : 'text-red-700')}>{formatAmount(week.net)}</td>
                                        <td dir="ltr" className={'px-4 py-2.5 text-end tabular-nums ' + (week.cumulative >= 0 ? '' : 'text-red-700')}>{formatAmount(week.cumulative)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </TableCard>

                    <TableCard title={text('ما الذي بالتفصيل؟', 'What is in it?')}>
                        <table className="w-full min-w-[560px] text-xs">
                            <tbody>
                                {data.items.map((item, index) => (
                                    <tr key={index} className="border-t border-[var(--ac-line)] first:border-t-0">
                                        <td className="whitespace-nowrap px-4 py-2.5 text-start text-[var(--ac-text-muted)]">{day(item.date)}</td>
                                        <td className="px-3 py-2.5 text-start"><Chip tone={item.direction === 'in' ? 'good' : 'bad'}>{item.direction === 'in' ? text('يدخل', 'In') : text('يخرج', 'Out')}</Chip> <span className="ms-2 text-[var(--ac-text-muted)]">{kindName(item.kind)}</span></td>
                                        <td className="px-3 py-2.5 text-start font-semibold">{label(item)}</td>
                                        <td dir="ltr" className={'px-4 py-2.5 text-end font-bold tabular-nums ' + (item.direction === 'in' ? 'text-emerald-700' : 'text-red-700')}>{item.direction === 'in' ? '+' : '-'}{formatAmount(item.amount)}</td>
                                    </tr>
                                ))}
                                {data.items.length === 0 && (
                                    <tr><td className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا شيء بتاريخ معلوم في هذه الفترة. أضف تاريخ استحقاق للفواتير، أو سجّل الشيكات بتواريخها، فيظهر هنا.', 'Nothing with a known date in this period. Add due dates to invoices or record cheques with their dates and they will appear here.')}</td></tr>
                                )}
                            </tbody>
                        </table>
                    </TableCard>

                    {(data.unscheduled.receivables > 0 || data.unscheduled.payables > 0) && (
                        <Note tone="warn">
                            <b>{text('لا تدخل في التوقع لأنها بلا تاريخ استحقاق:', 'Not in the forecast, because they have no due date:')}</b>
                            <ul className="mt-1 list-disc space-y-1 ps-5">
                                {data.unscheduled.receivables > 0 && <li>{text('لك على العملاء ' + formatAmount(data.unscheduled.receivables) + ' ' + currency + '.', 'Customers owe you ' + formatAmount(data.unscheduled.receivables) + ' ' + currency + '.')}</li>}
                                {data.unscheduled.payables > 0 && <li>{text('عليك للموردين ' + formatAmount(data.unscheduled.payables) + ' ' + currency + '.', 'You owe suppliers ' + formatAmount(data.unscheduled.payables) + ' ' + currency + '.')}</li>}
                            </ul>
                        </Note>
                    )}

                    <Note>
                        {text('الداخل والخارج هنا: الشيكات التي ينتظر موعدها، والفواتير التي لها تاريخ استحقاق، والدفعات والمصاريف المتكررة، والرواتب المتوقعة (متوسط آخر 3 أشهر في آخر كل شهر). لا يتضمن الرصيد الحالي للصندوق أو البنك، فالصافي هو حركة متوقعة وليس رصيداً.', 'In and out here means: cheques waiting for their date, invoices with a due date, repeating payments and expenses, and expected wages (the average of the last 3 months, at each month end). It does not include the current cash or bank balance, so the net is an expected movement, not a balance.')}
                    </Note>
                </>
            )}
        </ReportShell>
    );
}
