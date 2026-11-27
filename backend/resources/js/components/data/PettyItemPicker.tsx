import { useEffect, useMemo, useRef, useState, type InputHTMLAttributes } from 'react';

/** Spellings that differ only in spaces, hamza forms, ة/ه, ى/ي, diacritics or case count as the same word. */
export const itemKey = (value: string): string => value
    .toLowerCase()
    .replace(/[ً-ٰٟـ]/g, '')
    .replace(/[أإآ]/g, 'ا')
    .replace(/ة/g, 'ه')
    .replace(/ى/g, 'ي')
    .replace(/ؤ/g, 'و')
    .replace(/ئ/g, 'ي')
    .replace(/[^\p{L}\p{N}]+/gu, '');

const editDistance = (a: string, b: string): number => {
    const row = Array.from({ length: b.length + 1 }, (_, index) => index);

    for (let i = 1; i <= a.length; i += 1) {
        let previous = row[0];

        row[0] = i;

        for (let j = 1; j <= b.length; j += 1) {
            const saved = row[j];

            row[j] = Math.min(row[j] + 1, row[j - 1] + 1, previous + (a[i - 1] === b[j - 1] ? 0 : 1));
            previous = saved;
        }
    }

    return row[b.length];
};

/** The known name the typed text is probably a misspelling of (never the same word, which is not a typo). */
export const similarItem = (typed: string, known: string[]): string | null => {
    const key = itemKey(typed);

    if (key.length < 3 || known.some((name) => itemKey(name) === key)) {
        return null;
    }

    let best: string | null = null;
    let bestDistance = Infinity;

    known.forEach((name) => {
        const other = itemKey(name);
        const distance = editDistance(key, other);
        const allowed = Math.max(key.length, other.length) <= 5 ? 1 : 2;

        if (distance <= allowed && distance < bestDistance) {
            best = name;
            bestDistance = distance;
        }
    });

    return best;
};

export type PettyItem = { name: string; category: string; count?: number };

type Props = {
    ar: boolean;
    /** The fixed accounting categories: value and label. */
    categories: [string, string][];
    /** Item names already used, each with the category it was last booked under. */
    items: PettyItem[];
    cat: string;
    item: string;
    onChange: (next: { cat: string; item: string }) => void;
    className?: string;
    /** Called for keys the picker does not use itself while its list is closed (Enter to move on, etc.). */
    onKeyDown?: (event: React.KeyboardEvent<HTMLInputElement>) => void;
    inputProps?: InputHTMLAttributes<HTMLInputElement> & Record<string, unknown>;
};

/**
 * A select that also takes new options, like Notion: pick a category or a used item, or type a new item and
 * add it. A new name that looks like an existing one (a spelling slip) asks first, so one item is not
 * split into two by a typo.
 */
export function PettyItemPicker({ ar, categories, items, cat, item, onChange, className, onKeyDown, inputProps }: Props) {
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);
    const [confirm, setConfirm] = useState<{ typed: string; near: string } | null>(null);
    const box = useRef<HTMLDivElement>(null);
    const categoryLabel = (value: string): string => categories.find(([key]) => key === value)?.[1] ?? value;
    const label = item !== '' ? item : categoryLabel(cat);

    useEffect(() => {
        if (! open) {
            return;
        }

        const away = (event: MouseEvent): void => {
            if (box.current && ! box.current.contains(event.target as Node)) {
                setOpen(false);
                setConfirm(null);
            }
        };

        document.addEventListener('mousedown', away);

        return () => document.removeEventListener('mousedown', away);
    }, [open]);

    const needle = itemKey(query);
    const options = useMemo(() => {
        const used = [...items]
            .sort((a, b) => (b.count ?? 0) - (a.count ?? 0) || a.name.localeCompare(b.name))
            .map((entry) => ({ kind: 'item' as const, key: 'i:' + entry.name, label: entry.name, hint: categoryLabel(entry.category), cat: entry.category, item: entry.name }));
        const fixed = categories.map(([value, name]) => ({ kind: 'category' as const, key: 'c:' + value, label: name, hint: '', cat: value, item: '' }));
        const all = needle === '' ? [...fixed, ...used] : [...used, ...fixed];

        return needle === '' ? all : all.filter((option) => itemKey(option.label).includes(needle));
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [items, categories, needle]);

    const typed = query.trim();
    const exact = typed !== '' && [...items.map((entry) => entry.name), ...categories.map(([, name]) => name)].some((name) => itemKey(name) === needle);
    const canCreate = typed !== '' && ! exact;

    const close = () => {
        setOpen(false);
        setConfirm(null);
        setQuery('');
    };

    const choose = (index: number) => {
        const option = options[index];

        if (option) {
            onChange({ cat: option.cat, item: option.item });
            close();

            return;
        }

        if (canCreate) {
            create();
        }
    };

    const create = () => {
        const near = similarItem(typed, [...items.map((entry) => entry.name), ...categories.map(([, name]) => name)]);

        if (near) {
            setConfirm({ typed, near });

            return;
        }

        onChange({ cat: cat || 'operating_expense', item: typed });
        close();
    };

    const useNear = (near: string) => {
        const found = items.find((entry) => entry.name === near);
        const fixed = categories.find(([, name]) => name === near);

        if (found) {
            onChange({ cat: found.category, item: found.name });
        } else if (fixed) {
            onChange({ cat: fixed[0], item: '' });
        }

        close();
    };

    return (
        <div ref={box} className="relative">
            <input
                {...inputProps}
                className={className}
                value={open ? query : label}
                placeholder={open ? text('ابحث أو اكتب بنداً جديداً', 'Search or type a new item') : undefined}
                role="combobox"
                aria-expanded={open}
                onFocus={(event) => {
                    setOpen(true);
                    setQuery('');
                    setActive(0);
                    event.currentTarget.select();
                }}
                onChange={(event) => {
                    setQuery(event.target.value);
                    setActive(0);
                    setConfirm(null);
                    setOpen(true);
                }}
                onKeyDown={(event) => {
                    if (! open) {
                        onKeyDown?.(event);

                        return;
                    }

                    if (event.key === 'ArrowDown') {
                        event.preventDefault();
                        event.stopPropagation();
                        setActive((current) => Math.min(current + 1, Math.max(options.length - 1 + (canCreate ? 1 : 0), 0)));
                    } else if (event.key === 'ArrowUp') {
                        event.preventDefault();
                        event.stopPropagation();
                        setActive((current) => Math.max(current - 1, 0));
                    } else if (event.key === 'Enter') {
                        event.preventDefault();
                        event.stopPropagation();
                        choose(active);
                    } else if (event.key === 'Escape') {
                        event.stopPropagation();
                        close();
                    } else if (event.key === 'Tab') {
                        close();
                    }
                }}
            />
            {open && (
                <div role="listbox" className="absolute start-0 top-full z-40 mt-1 max-h-72 min-w-[220px] overflow-auto rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-surface)] py-1 text-start text-xs shadow-xl">
                    {confirm ? (
                        <div className="space-y-2 p-3">
                            <div className="font-bold text-amber-700">
                                {text('«' + confirm.typed + '» قريبة من «' + confirm.near + '». هل تقصدها؟', '“' + confirm.typed + '” looks like “' + confirm.near + '”. Did you mean it?')}
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <button type="button" className="rounded-lg bg-[var(--ac-accent)] px-3 py-1.5 font-bold text-white" onMouseDown={(event) => event.preventDefault()} onClick={() => useNear(confirm.near)}>
                                    {text('نعم، استخدمها', 'Yes, use it')}
                                </button>
                                <button
                                    type="button"
                                    className="rounded-lg border border-[var(--ac-line)] px-3 py-1.5 font-bold"
                                    onMouseDown={(event) => event.preventDefault()}
                                    onClick={() => {
                                        onChange({ cat: cat || 'operating_expense', item: confirm.typed });
                                        close();
                                    }}
                                >
                                    {text('لا، بند جديد', 'No, new item')}
                                </button>
                            </div>
                        </div>
                    ) : (
                        <>
                            {options.map((option, index) => (
                                <button
                                    key={option.key}
                                    type="button"
                                    role="option"
                                    aria-selected={index === active}
                                    className={'flex w-full items-center justify-between gap-3 px-3 py-2 text-start hover:bg-[var(--ac-accent-soft)] ' + (index === active ? 'bg-[var(--ac-accent-soft)]' : '')}
                                    onMouseDown={(event) => event.preventDefault()}
                                    onClick={() => choose(index)}
                                >
                                    <span className="font-semibold">{option.label}</span>
                                    {option.hint && <span className="text-[10px] text-[var(--ac-text-muted)]">{option.hint}</span>}
                                </button>
                            ))}
                            {canCreate && (
                                <button
                                    type="button"
                                    className={'block w-full border-t border-[var(--ac-line)] px-3 py-2 text-start font-bold text-[var(--ac-accent)] hover:bg-[var(--ac-accent-soft)] ' + (active === options.length ? 'bg-[var(--ac-accent-soft)]' : '')}
                                    onMouseDown={(event) => event.preventDefault()}
                                    onClick={create}
                                >
                                    + {text('إضافة «' + typed + '» كبند جديد', 'Add “' + typed + '” as a new item')}
                                </button>
                            )}
                            {options.length === 0 && ! canCreate && <div className="px-3 py-2 text-[var(--ac-text-muted)]">{text('لا نتائج', 'No results')}</div>}
                        </>
                    )}
                </div>
            )}
        </div>
    );
}
