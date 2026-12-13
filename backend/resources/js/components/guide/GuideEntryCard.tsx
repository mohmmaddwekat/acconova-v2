import type { GuideEntry } from '@/features/guide';
import { Link } from '@inertiajs/react';
import { Lightbulb } from 'lucide-react';

type Props = {
    entry: GuideEntry;
    locale: 'ar' | 'en';
    /** Hide the "Open page" button, e.g. when the reader is already on that page. */
    hideOpen?: boolean;
};

/** One feature explained as a goal, a benefit and numbered steps. */
export function GuideEntryCard({ entry, locale, hideOpen = false }: Props) {
    const ar = locale === 'ar';

    return (
        <article className="rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5">
            <h3 className="text-base font-semibold">{entry.title[locale]}</h3>
            <p className="mt-1 text-sm leading-6 text-[var(--ac-text-soft)]">{entry.benefit[locale]}</p>

            <ol className="mt-4 space-y-2.5">
                {entry.steps.map((step, index) => (
                    <li key={index} className="flex gap-3 text-sm leading-6">
                        <span className="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full bg-[var(--ac-accent-soft)] text-xs font-bold text-[var(--ac-accent)]">{index + 1}</span>
                        <span>{step[locale]}</span>
                    </li>
                ))}
            </ol>

            {entry.tips && entry.tips.length > 0 && (
                <ul className="mt-4 space-y-2 rounded-[12px] bg-[var(--ac-surface-soft)] p-3">
                    {entry.tips.map((tip, index) => (
                        <li key={index} className="flex gap-2 text-xs leading-5 text-[var(--ac-text-soft)]">
                            <Lightbulb size={14} className="mt-0.5 shrink-0 text-amber-500" />
                            <span>{tip[locale]}</span>
                        </li>
                    ))}
                </ul>
            )}

            {! hideOpen && (
                <Link href={entry.href} className="mt-4 inline-flex h-9 items-center rounded-[11px] border border-[var(--ac-line)] px-3 text-xs font-semibold text-[var(--ac-accent)] transition hover:border-[var(--ac-accent)]">
                    {ar ? 'افتح الصفحة' : 'Open page'}
                </Link>
            )}
        </article>
    );
}
