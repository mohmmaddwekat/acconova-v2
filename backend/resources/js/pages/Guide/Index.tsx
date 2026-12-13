import { searchGuide } from '@/features/guide';
import type { GuideEntry } from '@/features/guide';
import { AppShell } from '@/layouts/AppShell';
import { useLocale } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Lightbulb, Search } from 'lucide-react';
import { useMemo, useState } from 'react';

type View = { kind: 'home' } | { kind: 'topic'; id: string } | { kind: 'entry'; id: string };

const linkClass = 'text-start text-[14px] leading-6 text-[var(--ac-text-soft)] transition hover:text-[var(--ac-accent)] hover:underline';

export default function GuideIndex() {
    const locale = useLocale();
    const ar = locale === 'ar';
    const [query, setQuery] = useState('');
    const [view, setView] = useState<View>({ kind: 'home' });
    const sections = useMemo(() => searchGuide(query, locale), [query, locale]);
    const searching = query.trim() !== '';
    const Next = ar ? ChevronLeft : ChevronRight;

    const go = (next: View): void => {
        setQuery('');
        setView(next);
    };

    const allEntries = useMemo(() => sections.flatMap(section => section.entries.map(entry => ({ entry, section }))), [sections]);
    const openEntryItem = view.kind === 'entry' ? allEntries.find(item => item.entry.id === view.id) : undefined;
    const openTopic = view.kind === 'topic' ? sections.find(section => section.id === view.id) : openEntryItem?.section;
    const openEntry = (entryId: string): void => go({ kind: 'entry', id: entryId });

    const jump = (id: string): void => document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });

    const entryLink = (entry: GuideEntry) => (
        <li key={entry.id}>
            <button type="button" className={linkClass} onClick={() => openEntry(entry.id)}>{entry.title[locale]}</button>
        </li>
    );

    return (
        <AppShell>
            <Head title={ar ? 'مركز المساعدة — AccoNova' : 'Help center — AccoNova'} />

            <main className="mx-auto w-full max-w-[1040px] px-4 pb-16 pt-10 sm:px-6 sm:pt-14">
                {view.kind === 'home' || searching ? (
                    <h1 className="text-center text-[34px] font-bold tracking-[-0.03em] sm:text-[44px]">{ar ? 'كيف نقدر نساعدك؟' : 'How can we help?'}</h1>
                ) : (
                    <nav aria-label="breadcrumb" className="flex items-center gap-1.5 text-sm text-[var(--ac-text-muted)]">
                        <button type="button" onClick={() => go({ kind: 'home' })} className="font-semibold text-[var(--ac-accent)] hover:underline">{ar ? 'مركز المساعدة' : 'Help center'}</button>
                        <Next size={13} />
                        <button type="button" onClick={() => openTopic && go({ kind: 'topic', id: openTopic.id })} className={view.kind === 'entry' ? 'font-semibold text-[var(--ac-accent)] hover:underline' : 'truncate'}>{openTopic?.title[locale]}</button>
                        {openEntryItem && <><Next size={13} /><span className="truncate">{openEntryItem.entry.title[locale]}</span></>}
                    </nav>
                )}

                <label className="relative mx-auto mt-7 block max-w-[1040px]">
                    <Search size={16} className="pointer-events-none absolute start-4 top-1/2 -translate-y-1/2 text-[var(--ac-text-muted)]" />
                    <input
                        type="search"
                        value={query}
                        onChange={event => setQuery(event.target.value)}
                        placeholder={ar ? 'اسأل أي شي: مثلاً "تحويل" أو "تالف"' : 'Ask anything, e.g. "transfer" or "damaged"'}
                        className="h-12 w-full rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-surface)] ps-11 pe-4 text-sm shadow-sm outline-none focus:border-[var(--ac-accent)]"
                    />
                </label>

                {searching ? (
                    <section className="mt-10">
                        <h2 className="text-lg font-bold">{ar ? `نتائج البحث (${allEntries.length})` : `Search results (${allEntries.length})`}</h2>
                        {allEntries.length === 0 ? (
                            <p className="mt-4 rounded-[14px] border border-dashed border-[var(--ac-line)] p-6 text-center text-sm text-[var(--ac-text-soft)]">{ar ? 'ما لقينا شرح مطابق. جرّب كلمة ثانية.' : 'No matching guide found. Try another word.'}</p>
                        ) : (
                            <ul className="mt-4 divide-y divide-[var(--ac-line)] border-y border-[var(--ac-line)]">
                                {allEntries.map(({ entry, section }) => (
                                    <li key={entry.id}>
                                        <button type="button" onClick={() => openEntry(entry.id)} className="flex w-full items-center gap-3 py-3.5 text-start transition hover:bg-[var(--ac-bg-soft)]">
                                            <span className="min-w-0 flex-1">
                                                <strong className="block text-sm">{entry.title[locale]}</strong>
                                                <span className="mt-0.5 block text-xs text-[var(--ac-text-muted)]">{section.title[locale]} · {entry.benefit[locale]}</span>
                                            </span>
                                            <Next size={15} className="shrink-0 text-[var(--ac-text-muted)]" />
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                ) : view.kind === 'entry' ? (
                    <article className="mx-auto mt-10 max-w-[800px]">
                        {openEntryItem ? (
                            <>
                                <h1 className="text-[34px] font-bold leading-tight tracking-[-0.03em] sm:text-[40px]">{openEntryItem.entry.title[locale]}</h1>
                                <p className="mt-3 text-base leading-7 text-[var(--ac-text-soft)]">{openEntryItem.entry.benefit[locale]}</p>

                                <div className="mt-8 rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5">
                                    <h2 className="text-sm font-bold">{ar ? 'في هذه الصفحة' : 'On this page'}</h2>
                                    <ul className="mt-3 space-y-1.5">
                                        <li><button type="button" onClick={() => jump('g-steps')} className="text-sm text-[var(--ac-accent)] hover:underline">{ar ? 'الخطوات' : 'Steps'}</button></li>
                                        {openEntryItem.entry.tips && openEntryItem.entry.tips.length > 0 && <li><button type="button" onClick={() => jump('g-tips')} className="text-sm text-[var(--ac-accent)] hover:underline">{ar ? 'نصائح' : 'Tips'}</button></li>}
                                        <li><button type="button" onClick={() => jump('g-more')} className="text-sm text-[var(--ac-accent)] hover:underline">{ar ? 'في هذا القسم' : 'In this section'}</button></li>
                                    </ul>
                                </div>

                                <section id="g-steps" className="mt-12 scroll-mt-20">
                                    <h2 className="text-[26px] font-bold leading-snug tracking-[-0.02em]">{ar ? 'الخطوات' : 'Steps'}</h2>
                                    <ol className="mt-4 space-y-3">
                                        {openEntryItem.entry.steps.map((step, stepIndex) => (
                                            <li key={stepIndex} className="flex gap-3 text-[15px] leading-7">
                                                <span className="mt-1 grid size-6 shrink-0 place-items-center rounded-full bg-[var(--ac-accent-soft)] text-xs font-bold text-[var(--ac-accent)]">{stepIndex + 1}</span>
                                                <span>{step[locale]}</span>
                                            </li>
                                        ))}
                                    </ol>
                                    <Link href={openEntryItem.entry.href} className="mt-6 inline-flex h-10 items-center rounded-full bg-[var(--ac-text)] px-5 text-sm font-semibold text-[var(--ac-bg)] transition hover:opacity-90">{ar ? 'افتح الصفحة' : 'Open page'}</Link>
                                </section>

                                {openEntryItem.entry.tips && openEntryItem.entry.tips.length > 0 && (
                                    <section id="g-tips" className="mt-12 scroll-mt-20 rounded-[12px] border border-[var(--ac-accent)]/25 bg-[var(--ac-accent-soft)] p-5">
                                        <p className="flex items-center gap-2 text-sm font-bold text-[var(--ac-accent)]"><Lightbulb size={15} />{ar ? 'نصائح' : 'Tips'}</p>
                                        <ul className="mt-2 space-y-1.5">
                                            {openEntryItem.entry.tips.map((tip, tipIndex) => <li key={tipIndex} className="text-sm leading-6 text-[var(--ac-text-soft)]">{tip[locale]}</li>)}
                                        </ul>
                                    </section>
                                )}

                                <section id="g-more" className="mt-12 scroll-mt-20 border-t border-[var(--ac-line)] pt-8">
                                    <h2 className="text-lg font-bold">{ar ? 'في هذا القسم' : 'In this section'}</h2>
                                    <ul className="mt-3 space-y-1.5">
                                        {openEntryItem.section.entries.filter(entry => entry.id !== openEntryItem.entry.id).map(entryLink)}
                                    </ul>
                                </section>
                            </>
                        ) : <p className="text-sm text-[var(--ac-text-soft)]">{ar ? 'الشرح غير موجود.' : 'Guide not found.'}</p>}
                    </article>
                ) : view.kind === 'topic' ? (
                    <section className="mx-auto mt-10 max-w-[800px]">
                        {openTopic ? (
                            <>
                                <h1 className="text-[34px] font-bold leading-tight tracking-[-0.03em] sm:text-[40px]">{openTopic.title[locale]}</h1>
                                {openTopic.description && <p className="mt-3 text-base leading-7 text-[var(--ac-text-soft)]">{openTopic.description[locale]}</p>}
                                <ul className="mt-6 divide-y divide-[var(--ac-line)] border-y border-[var(--ac-line)]">
                                    {openTopic.entries.map(entry => (
                                        <li key={entry.id}>
                                            <button type="button" onClick={() => openEntry(entry.id)} className="flex w-full items-center gap-3 py-3.5 text-start transition hover:bg-[var(--ac-bg-soft)]">
                                                <span className="min-w-0 flex-1">
                                                    <strong className="block text-sm">{entry.title[locale]}</strong>
                                                    <span className="mt-0.5 block text-xs text-[var(--ac-text-muted)]">{entry.benefit[locale]}</span>
                                                </span>
                                                <Next size={15} className="shrink-0 text-[var(--ac-text-muted)]" />
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        ) : <p className="text-sm text-[var(--ac-text-soft)]">{ar ? 'الموضوع غير موجود.' : 'Topic not found.'}</p>}
                    </section>
                ) : (
                    <>
                        <Link href="/app/quick-entry" className="group mt-8 flex min-h-[170px] flex-col justify-between overflow-hidden rounded-[20px] bg-gradient-to-br from-[#0b1b3a] via-[#10265a] to-[#1b3d86] p-7 text-white sm:p-9">
                            <span>
                                <span className="text-xs font-semibold uppercase tracking-[0.14em] text-white/70">AccoNova</span>
                                <strong className="mt-2 block max-w-lg text-2xl font-bold leading-tight sm:text-3xl">{ar ? 'سجّل أول عملية لك بدقيقة' : 'Record your first transaction in a minute'}</strong>
                            </span>
                            <span className="mt-6 inline-flex w-fit items-center gap-1.5 rounded-full bg-white px-4 py-2 text-xs font-bold text-[#0b1b3a] transition group-hover:gap-2.5">{ar ? 'افتح الإدخال السريع' : 'Open quick entry'}<Next size={13} /></span>
                        </Link>

                        <h2 className="mb-6 mt-14 text-2xl font-bold tracking-[-0.02em]">{ar ? 'تصفّح حسب الموضوع' : 'Browse by topic'}</h2>

                        <div className="grid gap-x-12 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
                            {sections.map(section => (
                                <section key={section.id}>
                                    <button type="button" onClick={() => go({ kind: 'topic', id: section.id })} className="text-start text-[15px] font-bold hover:text-[var(--ac-accent)]">{section.title[locale]}</button>
                                    <ul className="mt-3 space-y-1.5">
                                        {section.entries.slice(0, 3).map(entryLink)}
                                    </ul>
                                    {section.entries.length > 3 && (
                                        <button type="button" onClick={() => go({ kind: 'topic', id: section.id })} className="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-[var(--ac-accent)] hover:underline">
                                            {ar ? `عرض الكل (${section.entries.length})` : `View all (${section.entries.length})`}<Next size={12} />
                                        </button>
                                    )}
                                </section>
                            ))}
                        </div>
                    </>
                )}
            </main>
        </AppShell>
    );
}
