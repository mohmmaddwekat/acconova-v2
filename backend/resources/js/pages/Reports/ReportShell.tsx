import { AppShell } from '@/layouts/AppShell';
import { periodLabels, periodRange, type PeriodKey, type PeriodRange } from '@/pages/Reports/periods';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Download, Printer } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';

type Props = {
    ar: boolean;
    title: string;
    /** The business question the report answers, in one sentence. */
    question: string;
    /** The period picker; a report about "now" (who owes me today) leaves these out and shows no period. */
    period?: PeriodKey;
    range?: PeriodRange;
    onChange?: (period: PeriodKey, range: PeriodRange) => void;
    periods?: Exclude<PeriodKey, 'custom'>[];
    maxDate?: string;
    /** Called by the "Export to Excel" button; the button is hidden without it. */
    onExport?: () => void;
    exportDisabled?: boolean;
    error?: string;
    loading?: boolean;
    hasData?: boolean;
    children: ReactNode;
};

const defaultPeriods: Exclude<PeriodKey, 'custom'>[] = ['this_year', 'last_year', 'last_3_months', 'last_month', 'this_month'];

/**
 * The frame every report shares: a back link, the title with the question it answers, the period, export and
 * print, the loading and error states. Each report only supplies what is inside.
 */
export function ReportShell({ ar, title, question, period, range, onChange, periods = defaultPeriods, maxDate, onExport, exportDisabled, error, loading, hasData, children }: Props) {
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const [draft, setDraft] = useState<PeriodRange>({ from: range?.from ?? '', to: range?.to ?? '' });
    useEffect(() => { setDraft({ from: range?.from ?? '', to: range?.to ?? '' }); }, [range?.from, range?.to]);
    const validDate = (value: string) => {
        if (!/^[1-9]\d{3}-\d{2}-\d{2}$/.test(value) || (maxDate && value > maxDate)) return false;
        const date = new Date(value + 'T00:00:00Z');
        return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
    };
    const validRange = (value: PeriodRange) => validDate(value.from) && validDate(value.to) && value.from <= value.to;
    const validDraft = validRange(draft);
    const changedDraft = draft.from !== range?.from || draft.to !== range?.to;
    const commitDates = (section: HTMLElement) => {
        if (!onChange) return;
        const inputs = Array.from(section.querySelectorAll<HTMLInputElement>('input[type="date"]'));
        if (inputs.length !== 2 || inputs.some(input => !input.validity.valid)) return;
        const next = { from: inputs[0].value, to: inputs[1].value };
        if (!validRange(next) || (next.from === range?.from && next.to === range?.to)) return;
        setDraft(next);
        onChange('custom', next);
    };

    return (
        <AppShell>
            <Head title={title} />

            <main dir={ar ? 'rtl' : 'ltr'} className="mx-auto w-full max-w-[1500px] px-3 py-5 sm:px-5 lg:px-8 print:max-w-none print:p-0">
                <Link href="/app/reports" className="inline-flex items-center gap-1 text-xs font-semibold text-[var(--ac-accent)] print:hidden">
                    <ArrowRight size={13} className={ar ? '' : 'rotate-180'} />
                    {text('كل التقارير', 'All reports')}
                </Link>

                <header className="mt-3 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-[var(--ac-text)]">{title}</h1>
                        <p className="mt-1 max-w-2xl text-sm leading-6 text-[var(--ac-text-muted)]">{question}</p>
                    </div>
                    <div className="flex gap-2 print:hidden">
                        {onExport && (
                            <button type="button" onClick={onExport} disabled={exportDisabled} className="inline-flex h-10 items-center gap-2 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-xs font-semibold disabled:opacity-40">
                                <Download size={14} />{text('تصدير Excel', 'Export to Excel')}
                            </button>
                        )}
                        <button type="button" onClick={() => window.print()} className="inline-flex h-10 items-center gap-2 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-xs font-semibold">
                            <Printer size={14} />{text('طباعة', 'Print')}
                        </button>
                    </div>
                </header>

                {onChange && range && (
                <section
                    className="mt-4 flex flex-wrap items-center gap-2 print:hidden"
                >
                    {periods.map((key) => (
                        <button
                            key={key}
                            type="button"
                            onClick={() => { const next = periodRange(key); setDraft(next); onChange(key, next); }}
                            className={'h-9 rounded-full border px-4 text-xs font-semibold ' + (period === key ? 'border-[var(--ac-accent)] bg-[var(--ac-accent)] text-white' : 'border-[var(--ac-line)] bg-[var(--ac-surface)] text-[var(--ac-text)]')}
                        >
                            {periodLabels[key][ar ? 0 : 1]}
                        </button>
                    ))}
                    <div className="flex flex-wrap items-center gap-2"
                        onBlur={(event) => {
                            if (!event.currentTarget.contains(event.relatedTarget)) commitDates(event.currentTarget);
                        }}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter' && !event.nativeEvent.isComposing && event.target instanceof HTMLInputElement && event.target.type === 'date') {
                                event.preventDefault();
                                commitDates(event.currentTarget);
                            }
                        }}
                    >
                    <label className="ms-2 flex items-center gap-2 text-xs text-[var(--ac-text-muted)]">
                        {text('من', 'From')}
                        <input type="date" required min="1000-01-01" max={maxDate ?? "9999-12-31"} dir="ltr" value={draft.from} onChange={(event) => setDraft(current => ({ ...current, from: event.target.value }))} className="h-9 rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-2 text-xs" />
                    </label>
                    <label className="flex items-center gap-2 text-xs text-[var(--ac-text-muted)]">
                        {text('إلى', 'To')}
                        <input type="date" required min="1000-01-01" max={maxDate ?? "9999-12-31"} dir="ltr" value={draft.to} onChange={(event) => setDraft(current => ({ ...current, to: event.target.value }))} className="h-9 rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-2 text-xs" />
                    </label>
                    <button type="button" disabled={!validDraft || !changedDraft} onClick={(event) => { const fields = event.currentTarget.parentElement; if (fields) commitDates(fields); }} className="h-9 rounded-[10px] border border-[var(--ac-line)] px-3 text-xs font-semibold text-[var(--ac-accent)] disabled:opacity-40">{text('تطبيق التاريخ', 'Apply dates')}</button>
                    </div>
                    {changedDraft && <span role="status" className={'w-full text-xs ' + (validDraft ? 'text-[var(--ac-text-muted)]' : 'text-red-600')}>{validDraft ? text('ستُحدّث النتائج تلقائياً عند الانتهاء من التاريخين والخروج من الحقول أو ضغط Enter، ويمكنك الضغط على تطبيق التاريخ.', 'Results update automatically after you finish both dates and leave the fields or press Enter, or use Apply dates.') : text('أكمل تاريخين صحيحين؛ يجب ألا تسبق النهاية البداية' + (maxDate ? ' وألا تتجاوز اليوم.' : '.'), 'Enter two valid dates; the end must not precede the start' + (maxDate ? ' or be after today.' : '.'))}</span>}
                </section>
                )}
                {range && <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{text('الفترة المعروضة: ', 'Displayed period: ')}<span dir="ltr">{range.from} — {range.to}</span></p>}

                {error && <div role="alert" className="mt-4 rounded-[14px] border border-red-200 bg-red-50 p-4 text-sm text-red-700">{error}</div>}
                {loading && ! hasData && <div className="mt-8 text-center text-sm text-[var(--ac-text-muted)]">{text('جارٍ التحميل…', 'Loading…')}</div>}

                {children}
            </main>
        </AppShell>
    );
}
