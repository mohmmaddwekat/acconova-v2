import type { ReactNode } from 'react';

/** One figure at the top of a report. */
export function StatCard({ label, value, currency, tone = '', hint }: { label: string; value: string; currency?: string; tone?: string; hint?: string }) {
    return (
        <div className="rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 shadow-[var(--ac-shadow-soft)]">
            <div className="text-[11px] font-semibold text-[var(--ac-text-muted)]">{label}</div>
            <div className={'mt-1 text-2xl font-bold tabular-nums ' + tone} dir="ltr">
                {value}
                {currency ? <span className="ms-1 text-xs font-semibold text-[var(--ac-text-muted)]">{currency}</span> : null}
            </div>
            {hint ? <div className="mt-1 text-[11px] text-[var(--ac-text-muted)]">{hint}</div> : null}
        </div>
    );
}

export function StatGrid({ children }: { children: ReactNode }) {
    return <section className="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{children}</section>;
}

/** The report in one sentence, written for a person. */
export function Sentence({ children }: { children: ReactNode }) {
    return <p className="mt-4 rounded-[16px] bg-[var(--ac-accent-soft)] p-4 text-sm leading-7 text-[var(--ac-text)]">{children}</p>;
}

/** How the numbers are worked out and what they leave out. */
export function Note({ children, tone = 'plain' }: { children: ReactNode; tone?: 'plain' | 'warn' }) {
    return (
        <div className={'mt-4 rounded-[16px] border p-4 text-xs leading-6 ' + (tone === 'warn' ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-[var(--ac-line)] bg-[var(--ac-surface)] text-[var(--ac-text-muted)]')}>
            {children}
        </div>
    );
}

/** A table frame: scrolls sideways on a narrow screen. */
export function TableCard({ children, title }: { children: ReactNode; title?: string }) {
    return (
        <section className="mt-4 overflow-hidden rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-[var(--ac-shadow-soft)]">
            {title ? <h2 className="border-b border-[var(--ac-line)] px-4 py-3 text-sm font-bold text-[var(--ac-text)]">{title}</h2> : null}
            <div className="overflow-x-auto">{children}</div>
        </section>
    );
}

/** A small coloured label for a status or a size of delay. */
export function Chip({ tone, children }: { tone: 'good' | 'warn' | 'bad' | 'neutral'; children: ReactNode }) {
    const tones = {
        good: 'bg-emerald-100 text-emerald-700',
        warn: 'bg-amber-100 text-amber-700',
        bad: 'bg-red-100 text-red-700',
        neutral: 'bg-slate-100 text-slate-600',
    };

    return <span className={'inline-block whitespace-nowrap rounded-full px-2.5 py-1 text-[11px] font-semibold ' + tones[tone]}>{children}</span>;
}
