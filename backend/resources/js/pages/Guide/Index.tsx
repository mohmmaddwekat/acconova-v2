import { GuideEntryCard } from '@/components/guide/GuideEntryCard';
import { searchGuide } from '@/features/guide';
import { AppShell } from '@/layouts/AppShell';
import { useLocale } from '@/lib/i18n';
import { Head } from '@inertiajs/react';
import { BookOpen, Search } from 'lucide-react';
import { useMemo, useState } from 'react';

export default function GuideIndex() {
    const locale = useLocale();
    const ar = locale === 'ar';
    const [query, setQuery] = useState('');
    const sections = useMemo(() => searchGuide(query, locale), [query, locale]);
    const [openId, setOpenId] = useState<string | null>(null);
    /** Searching shows every match; otherwise only the section the reader picked, in place. */
    const visibleSections = query.trim() === '' ? sections.filter(section => section.id === openId) : sections;

    return (
        <AppShell>
            <Head title={ar ? 'دليل الاستخدام — AccoNova' : 'User guide — AccoNova'} />

            <main className="mx-auto w-full max-w-[1100px] px-3 py-5 sm:px-5 sm:py-8 lg:px-8 lg:py-10">
                <div className="flex items-start gap-3">
                    <div className="flex size-11 items-center justify-center rounded-[15px] bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]">
                        <BookOpen size={18} />
                    </div>
                    <div>
                        <h1 className="text-2xl font-semibold tracking-[-0.04em] sm:text-3xl">{ar ? 'دليل الاستخدام' : 'User guide'}</h1>
                        <p className="mt-2 max-w-3xl text-sm leading-6 text-[var(--ac-text-soft)]">
                            {ar ? 'اختر اللي بدك تعمله، وبنوريك الخطوات واحدة واحدة.' : 'Pick what you want to do and we will show you the steps one by one.'}
                        </p>
                    </div>
                </div>

                <label className="relative mt-6 block">
                    <Search size={16} className="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-[var(--ac-text-muted)]" />
                    <input
                        type="search"
                        value={query}
                        onChange={event => setQuery(event.target.value)}
                        placeholder={ar ? 'ابحث: مثلاً "تحويل" أو "تالف"' : 'Search, e.g. "transfer" or "damaged"'}
                        className="h-11 w-full rounded-[13px] border border-[var(--ac-line)] bg-[var(--ac-surface)] ps-10 pe-3 text-sm outline-none focus:border-[var(--ac-accent)]"
                    />
                </label>

                {query.trim() === '' && (
                    <nav aria-label={ar ? 'فهرس الدليل' : 'Guide contents'} className="mt-6">
                        <h2 className="text-sm font-semibold text-[var(--ac-text-muted)]">{ar ? 'الأقسام' : 'Sections'}</h2>
                        <ul className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {sections.map((section, index) => (
                                <li key={section.id}>
                                    <button
                                        type="button"
                                        aria-pressed={openId === section.id}
                                        onClick={() => setOpenId(openId === section.id ? null : section.id)}
                                        className={`flex h-full w-full gap-3 rounded-[14px] border p-3 text-start transition hover:border-[var(--ac-accent)] ${openId === section.id ? 'border-[var(--ac-accent)] bg-[var(--ac-accent-soft)]' : 'border-[var(--ac-line)] bg-[var(--ac-surface)]'}`}
                                    >
                                        <span className="grid size-8 shrink-0 place-items-center rounded-[10px] bg-[var(--ac-accent-soft)] text-sm font-bold text-[var(--ac-accent)]">{index + 1}</span>
                                        <span className="min-w-0">
                                            <span className="block text-sm font-semibold">{section.title[locale]}</span>
                                            {section.description && <span className="mt-0.5 block text-xs leading-5 text-[var(--ac-text-soft)]">{section.description[locale]}</span>}
                                            <span className="mt-1 block text-[11px] text-[var(--ac-text-muted)]">{ar ? `${section.entries.length} شرح` : `${section.entries.length} guides`}</span>
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </nav>
                )}

                {sections.length === 0 && (
                    <p className="mt-8 rounded-[14px] border border-dashed border-[var(--ac-line)] p-6 text-center text-sm text-[var(--ac-text-soft)]">
                        {ar ? 'ما لقينا شرح مطابق. جرّب كلمة ثانية.' : 'No matching guide found. Try another word.'}
                    </p>
                )}

                {query.trim() === '' && openId === null && (
                    <p className="mt-8 rounded-[14px] border border-dashed border-[var(--ac-line)] p-6 text-center text-sm text-[var(--ac-text-soft)]">
                        {ar ? 'اضغط على قسم من الأعلى لتشوف شروحاته هون.' : 'Click a section above to see its guides here.'}
                    </p>
                )}

                {visibleSections.map(section => (
                    <section key={section.id} id={section.id} className="mt-8">
                        <h2 className="flex items-center gap-2 text-lg font-semibold">
                            {section.title[locale]}
                        </h2>
                        {section.description && <p className="mt-1 text-sm text-[var(--ac-text-soft)]">{section.description[locale]}</p>}
                        <div className="mt-3 grid gap-4 md:grid-cols-2">
                            {section.entries.map(entry => <GuideEntryCard key={entry.id} entry={entry} locale={locale} />)}
                        </div>
                    </section>
                ))}
            </main>
        </AppShell>
    );
}
