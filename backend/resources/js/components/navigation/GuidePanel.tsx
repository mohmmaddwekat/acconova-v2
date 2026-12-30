import { GuideEntryCard } from '@/components/guide/GuideEntryCard';
import { findGuideEntries, type GuideEntry } from '@/features/guide';
import { useLocale } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { CircleHelp, X } from 'lucide-react';
import { useEffect, useRef, useState, useCallback } from 'react';
import { createPortal } from 'react-dom';

type Props = {
    open: boolean;
    onClose: () => void;
    pathname: string;
    entry?: GuideEntry;
    standalone?: boolean;
};

/** Side panel with the guide for the page the user is on. */
function GuidePanel({ open, onClose, pathname, entry, standalone }: Props) {
    const locale = useLocale();
    const ar = locale === 'ar';
    const closeRef = useRef<HTMLButtonElement>(null);
    const entries = open ? (entry ? [entry] : findGuideEntries(pathname)) : [];

    useEffect(() => {
        if (!open) {
            return;
        }

        const previous = document.activeElement;
        closeRef.current?.focus();

        const onKey = (event: KeyboardEvent): void => {
            if (event.key === 'Escape') {
                onClose();
            }
        };

        window.addEventListener('keydown', onKey);

        return () => {
            window.removeEventListener('keydown', onKey);
            if (previous instanceof HTMLElement && previous.isConnected) previous.focus();
        };
    }, [open, onClose]);

    if (!open) {
        return null;
    }

    return createPortal(
        <div
            className="fixed inset-0 z-[200] text-[var(--ac-text)]"
            dir={ar ? 'rtl' : 'ltr'}
            role="dialog"
            aria-modal="true"
            aria-label={ar ? 'مساعدة' : 'Help'}
        >
            <button
                type="button"
                aria-label={ar ? 'إغلاق' : 'Close'}
                className="absolute inset-0 bg-black/40"
                onClick={onClose}
                tabIndex={-1}
            />

            <aside className="absolute inset-y-0 end-0 flex w-full max-w-[460px] flex-col bg-[var(--ac-bg)] shadow-2xl">
                <header className="flex items-center justify-between gap-3 border-b border-[var(--ac-line)] px-5 py-4">
                    <h2 className="text-base font-semibold">{ar ? 'كيف أستخدم هذه الصفحة؟' : 'How do I use this page?'}</h2>
                    <button
                        ref={closeRef}
                        type="button"
                        onClick={onClose}
                        aria-label={ar ? 'إغلاق' : 'Close'}
                        className="grid size-9 place-items-center rounded-[11px] border border-[var(--ac-line)] hover:bg-[var(--ac-surface-soft)]"
                    >
                        <X size={16} />
                    </button>
                </header>

                <div className="min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain p-5">
                    {entries.length === 0 && (
                        <p className="rounded-[14px] border border-dashed border-[var(--ac-line)] p-5 text-sm leading-6 text-[var(--ac-text-soft)]">
                            {ar
                                ? 'ما في شرح لهذه الصفحة بعد. تصفح الدليل الكامل لتلاقي اللي بدك إياه.'
                                : 'There is no guide for this page yet. Browse the full guide to find what you need.'}
                        </p>
                    )}

                    {entries.map((entry) => (
                        <GuideEntryCard key={entry.id} entry={entry} locale={locale} hideOpen />
                    ))}
                </div>

                {!standalone && (
                    <footer className="border-t border-[var(--ac-line)] p-4">
                        <Link
                            href="/app/guide"
                            onClick={onClose}
                            className="inline-flex h-10 w-full items-center justify-center rounded-[12px] bg-[var(--ac-accent)] px-4 text-sm font-semibold text-white"
                        >
                            {ar ? 'افتح دليل الاستخدام الكامل' : 'Open the full guide'}
                        </Link>
                    </footer>
                )}
            </aside>
        </div>,
        document.body,
    );
}

export function GuideButton({
    pathname = '',
    entry,
    standalone = false,
}: {
    pathname?: string;
    entry?: GuideEntry;
    standalone?: boolean;
}) {
    const ar = useLocale() === 'ar';
    const [open, setOpen] = useState(false);
    const close = useCallback(() => setOpen(false), []);
    useEffect(close, [pathname, entry?.id, close]);

    return (
        <>
            <button
                type="button"
                aria-haspopup="dialog"
                aria-expanded={open}
                aria-label={ar ? 'مساعدة حول هذه الصفحة' : 'Help for this page'}
                title={ar ? 'كيف أستخدم هذه الصفحة؟' : 'How do I use this page?'}
                onClick={() => setOpen(true)}
                className="flex size-9 shrink-0 items-center justify-center rounded-[13px] border border-[var(--ac-line)] bg-[var(--ac-surface)] text-[var(--ac-text-muted)] transition hover:bg-[var(--ac-surface-soft)] print:hidden sm:size-10"
            >
                <CircleHelp size={17} />
            </button>
            <GuidePanel open={open} onClose={close} pathname={pathname} entry={entry} standalone={standalone} />
        </>
    );
}
