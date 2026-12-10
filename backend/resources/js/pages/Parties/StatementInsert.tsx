import { Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

export type InsertChoice = {
    key: string;
    label: string;
    hint?: string;
    onChoose: () => void;
};

/**
 * A thin hover zone on the line between two statement rows. A "+" shows up there;
 * pressing it lists what can be added at that point (a difference entry on that
 * date, a discount on the invoice next to it).
 */
export function StatementInsert({ ar, date, choices }: { ar: boolean; date: string; choices: InsertChoice[] }) {
    const [open, setOpen] = useState(false);
    const box = useRef<HTMLDivElement>(null);
    const trigger = useRef<HTMLButtonElement>(null);
    const menu = useRef<HTMLDivElement>(null);
    const [position, setPosition] = useState<{ top: number; left: number } | null>(null);

    /* The menu is drawn on the page itself, above every row, so neighbouring "+" buttons and rows can never paint over it. */
    useEffect(() => {
        if (! open || ! trigger.current) {
            setPosition(null);

            return;
        }

        const rect = trigger.current.getBoundingClientRect();
        const width = 250;
        const height = 40 + choices.length * 52;
        const left = Math.min(Math.max(8, rect.left + rect.width / 2 - width / 2), window.innerWidth - width - 8);
        const below = rect.bottom + 6;
        const top = below + height > window.innerHeight - 8 ? Math.max(8, rect.top - height - 6) : below;

        setPosition({ top, left });

        const close = (): void => setOpen(false);

        window.addEventListener('scroll', close, true);
        window.addEventListener('resize', close);

        return () => {
            window.removeEventListener('scroll', close, true);
            window.removeEventListener('resize', close);
        };
    }, [open, choices.length]);

    useEffect(() => {
        if (! open) {
            return;
        }

        const away = (event: MouseEvent): void => {
            const target = event.target as Node;

            if (box.current && ! box.current.contains(target) && ! menu.current?.contains(target)) {
                setOpen(false);
            }
        };
        const escape = (event: KeyboardEvent): void => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', away);
        document.addEventListener('keydown', escape);

        return () => {
            document.removeEventListener('mousedown', away);
            document.removeEventListener('keydown', escape);
        };
    }, [open]);

    if (choices.length === 0) {
        return null;
    }

    return (
        <div ref={box} className="group/insert absolute inset-x-0 -top-2.5 z-20 flex h-5 items-center justify-center print:hidden">
            <div className={'pointer-events-none absolute inset-x-0 top-1/2 h-px bg-[var(--ac-accent)] transition-opacity ' + (open ? 'opacity-60' : 'opacity-0 group-hover/insert:opacity-40')} />
            <button
                ref={trigger}
                type="button"
                aria-haspopup="menu"
                aria-expanded={open}
                aria-label={ar ? 'إضافة هنا' : 'Add here'}
                title={ar ? 'إضافة هنا (' + date + ')' : 'Add here (' + date + ')'}
                onClick={() => setOpen((value) => ! value)}
                className={'relative grid size-5 place-items-center rounded-full border border-[var(--ac-accent)] bg-[var(--ac-surface)] text-[var(--ac-accent)] shadow-sm transition-opacity focus:opacity-100 ' + (open ? 'opacity-100' : 'opacity-0 group-hover/insert:opacity-100')}
            >
                <Plus size={12} strokeWidth={3} />
            </button>

            {open && position && createPortal(
                <div
                    ref={menu}
                    role="menu"
                    dir={ar ? 'rtl' : 'ltr'}
                    style={{ position: 'fixed', top: position.top, left: position.left, width: 250 }}
                    className="z-[300] overflow-hidden rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-surface)] py-1 text-start text-[var(--ac-text)] shadow-2xl"
                >
                    <div className="px-3 py-1 text-[10px] font-bold text-[var(--ac-text-muted)]">{ar ? 'إضافة عند ' : 'Add at '}{date}</div>
                    {choices.map((choice) => (
                        <button
                            key={choice.key}
                            type="button"
                            role="menuitem"
                            className="block w-full px-3 py-2 text-start text-xs font-semibold text-[var(--ac-text)] hover:bg-[var(--ac-accent-soft)]"
                            onClick={() => {
                                setOpen(false);
                                choice.onChoose();
                            }}
                        >
                            {choice.label}
                            {choice.hint && <span className="mt-0.5 block text-[10px] font-normal text-[var(--ac-text-muted)]">{choice.hint}</span>}
                        </button>
                    ))}
                </div>,
                document.body,
            )}
        </div>
    );
}
