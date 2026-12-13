import { useLocale } from '@/lib/i18n';
import { BookOpen, CircleHelp, ListOrdered } from 'lucide-react';

export type ToolHelpContent = { steps: string[]; terms: { term: string; text: string }[]; faq: { q: string; a: string }[] };
export type ToolHelpData = { en: ToolHelpContent; ar: ToolHelpContent } | null | undefined;

/** Picks the help in the viewer's language, falling back to the other one when only one was written. */
export function helpFor(help: ToolHelpData, ar: boolean): ToolHelpContent | null {
    if (! help) return null;

    const empty = (content: ToolHelpContent): boolean => content.steps.length + content.terms.length + content.faq.length === 0;
    const wanted = ar ? help.ar : help.en;
    const other = ar ? help.en : help.ar;
    const chosen = ! empty(wanted) ? wanted : other;

    return empty(chosen) ? null : chosen;
}

/** Steps, glossary and questions for one tool, written by the tool's author in its manifest. */
export function ToolHelp({ help }: { help: ToolHelpData }) {
    const ar = useLocale() === 'ar';
    const content = helpFor(help, ar);

    if (! content) {
        return <p className="text-sm text-[var(--ac-muted)]">{ar ? 'لم يضف صاحب الأداة شرحاً بعد.' : 'The author has not added a guide yet.'}</p>;
    }

    const heading = 'mb-3 flex items-center gap-2 font-bold';

    return (
        <div className="space-y-6">
            {content.steps.length > 0 && (
                <section>
                    <h3 className={heading}><ListOrdered size={17} className="text-[var(--ac-accent)]" />{ar ? 'خطوات الاستخدام' : 'How to use it'}</h3>
                    <ol className="space-y-2">
                        {content.steps.map((step, index) => (
                            <li key={index} className="flex gap-3 text-sm leading-6"><span className="grid size-6 shrink-0 place-items-center rounded-full bg-[var(--ac-accent-soft)] text-xs font-bold text-[var(--ac-accent)]">{index + 1}</span><span>{step}</span></li>
                        ))}
                    </ol>
                </section>
            )}
            {content.terms.length > 0 && (
                <section>
                    <h3 className={heading}><BookOpen size={17} className="text-[var(--ac-accent)]" />{ar ? 'شرح المصطلحات' : 'Terms explained'}</h3>
                    <dl className="divide-y divide-[var(--ac-line)] rounded-[10px] border border-[var(--ac-line)]">
                        {content.terms.map(item => (
                            <div key={item.term} className="grid gap-1 px-3 py-2.5 text-sm sm:grid-cols-[180px_1fr]"><dt className="font-semibold">{item.term}</dt><dd className="text-[var(--ac-muted)]">{item.text}</dd></div>
                        ))}
                    </dl>
                </section>
            )}
            {content.faq.length > 0 && (
                <section>
                    <h3 className={heading}><CircleHelp size={17} className="text-[var(--ac-accent)]" />{ar ? 'أسئلة شائعة' : 'Common questions'}</h3>
                    <div className="space-y-2">
                        {content.faq.map(item => (
                            <details key={item.q} className="rounded-[10px] border border-[var(--ac-line)] px-3 py-2.5 text-sm"><summary className="cursor-pointer font-semibold">{item.q}</summary><p className="mt-2 leading-6 text-[var(--ac-muted)]">{item.a}</p></details>
                        ))}
                    </div>
                </section>
            )}
        </div>
    );
}
