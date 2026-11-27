import '@awesome.me/webawesome/dist/styles/themes/default.css';
import '@awesome.me/webawesome/dist/components/option/option.js';
import '@awesome.me/webawesome/dist/components/select/select.js';
import {
    Children,
    Fragment,
    createElement,
    isValidElement,
    useEffect,
    useMemo,
    useRef,
    useState,
    type ChangeEvent,
    type ReactNode,
    type SelectHTMLAttributes,
} from 'react';

type OptionData = {
    value: string;
    label: string;
    disabled: boolean;
    /** Optional colour for the option's text and side bar (from data-color). */
    color?: string;
};

type SelectProps = Omit<
    SelectHTMLAttributes<HTMLSelectElement>,
    'multiple' | 'size'
> & {
    /** Force the search box on or off. By default it appears for lists of 7 options or more. */
    searchable?: boolean;
    /** When the typed text matches nothing, offers to add it as a new option; called with the typed name. */
    onCreate?: (name: string) => void;
    createLabel?: (name: string) => string;
};

type WebAwesomeSelect = HTMLElement & {
    value: string | string[];
    show: () => Promise<void> | void;
};

/** Web Awesome treats an empty value as "nothing selected", so "All"-style options get a token. */
const EMPTY = '__empty__';
const SEARCH_THRESHOLD = 7;
/** Lists longer than this keep only the chosen option in the page until they are opened (a screen can hold hundreds of selects). */
const LAZY_THRESHOLD = 25;

const toInternal = (value: string): string => (value === '' ? EMPTY : value);
const fromInternal = (value: string): string => (value === EMPTY ? '' : value);

function nodeText(node: ReactNode): string {
    if (node === null || node === undefined || typeof node === 'boolean') {
        return '';
    }

    if (typeof node === 'string' || typeof node === 'number') {
        return String(node);
    }

    if (Array.isArray(node)) {
        return node.map(nodeText).join('');
    }

    if (isValidElement<{ children?: ReactNode }>(node)) {
        return nodeText(node.props.children);
    }

    return '';
}

function collectOptions(children: ReactNode, out: OptionData[]): void {
    Children.forEach(children, (child) => {
        if (! isValidElement<{
            value?: string | number;
            disabled?: boolean;
            children?: ReactNode;
            'data-color'?: string;
        }>(child)) {
            return;
        }

        if (child.type === 'option') {
            const label = nodeText(child.props.children);

            out.push({
                value: child.props.value === undefined
                    ? label
                    : String(child.props.value),
                label,
                disabled: Boolean(child.props.disabled),
                color: child.props['data-color'],
            });

            return;
        }

        if (child.props.children) {
            collectOptions(child.props.children, out);
        }
    });
}

function heightFromClass(className?: string): string | undefined {
    const match = className?.match(/(?:^|\s)(?:min-)?h-(\d+(?:\.\d+)?)(?:\s|$)/);

    return match ? `${Number(match[1]) * 0.25}rem` : undefined;
}

/*
 * The old native selects carried their own border, background and padding
 * classes. The Web Awesome control draws all of that itself, so only the
 * classes that place the control (width, margin, flex, visibility) are kept.
 */
const LAYOUT_CLASS = /^(?:-?m[trblxyse]?-|w-|min-w-|max-w-|flex$|flex-|grow|shrink|basis-|col-|row-|self-|justify-self-|order-|hidden$|block$|inline-block$|sr-only$)/;

function layoutClasses(className?: string): string | undefined {
    if (! className) {
        return undefined;
    }

    return className
        .split(/\s+/)
        .filter((token) => LAYOUT_CLASS.test(token.replace(/^(?:[a-z0-9-]+:)+/, '').replace(/^!/, '')))
        .join(' ') || undefined;
}

/*
 * Tailwind's utilities live in a cascade layer, so the unlayered `wa-select { min-width: 0 }` rule beats a
 * `min-w-[112px]` class. The minimum width is therefore also applied inline, where it always wins.
 */
function minWidthFromClass(className?: string): string | undefined {
    const arbitrary = className?.match(/(?:^|\s)min-w-\[([^\]]+)\](?:\s|$)/);

    if (arbitrary) {
        return arbitrary[1];
    }

    const scale = className?.match(/(?:^|\s)min-w-(\d+(?:\.\d+)?)(?:\s|$)/);

    return scale ? `${Number(scale[1]) * 0.25}rem` : undefined;
}

function fontSizeFromClass(className?: string): string | undefined {
    if (/(?:^|\s)text-xs(?:\s|$)/.test(className ?? '')) {
        return '0.75rem';
    }

    if (/(?:^|\s)text-sm(?:\s|$)/.test(className ?? '')) {
        return '0.875rem';
    }

    return undefined;
}

/**
 * Drop-in replacement for the native `<select>` built on the Web Awesome select
 * component. It takes the same `<option>` children and calls `onChange` with an
 * event whose `target.value` is the chosen value, so existing handlers keep
 * working. Long lists get a search box inside the dropdown.
 */
export function Select({
    value,
    defaultValue,
    onChange,
    className,
    disabled,
    children,
    searchable,
    onCreate,
    createLabel,
    name,
    required,
    id,
    title,
    style,
    onKeyDown,
    ...rest
}: SelectProps) {
    const options = useMemo(() => {
        const out: OptionData[] = [];

        collectOptions(children, out);

        return out;
    }, [children]);

    const elementRef = useRef<WebAwesomeSelect | null>(null);
    const searchRef = useRef<HTMLInputElement | null>(null);
    const changeRef = useRef(onChange);
    const keyRef = useRef(onKeyDown);
    const [inner, setInner] = useState(String(defaultValue ?? ''));
    const [query, setQuery] = useState('');
    /** The option the arrow keys are on while the search box has focus. */
    const [active, setActive] = useState<string | null>(null);
    /** Long lists are only filled with every option while they are being used. */
    const [opened, setOpened] = useState(false);
    const current = value !== undefined && value !== null
        ? String(value)
        : inner;
    const showSearch = searchable ?? options.length >= SEARCH_THRESHOLD;

    changeRef.current = onChange;
    keyRef.current = onKeyDown;

    const needle = query.trim().toLowerCase();
    const visible = needle
        ? options.filter((option) =>
            option.label.toLowerCase().includes(needle),
        )
        : options;
    const lazy = options.length > LAZY_THRESHOLD && ! opened;
    const chosenOption = options.find((option) => option.value === current);
    const rendered = lazy
        ? (chosenOption ? [chosenOption] : [])
        : visible.some((option) => option.value === current)
            || ! chosenOption
            ? visible
            : [...visible, chosenOption];

    /*
     * A parent's onKeyDown (for example "Enter jumps to the next field") listens on the host in the
     * capture phase. When it handles the key it prevents the default, and then the dropdown must not
     * also react to the same key, so the event is stopped before it reaches the control.
     */
    useEffect(() => {
        const element = elementRef.current;

        if (! element) {
            return;
        }

        const forward = (event: Event): void => {
            const handler = keyRef.current;

            // While the list is open the keys belong to the list (arrows, Enter to pick), not to the page around it.
            if (! handler || (element as unknown as { open?: boolean }).open) {
                return;
            }

            handler(event as unknown as React.KeyboardEvent<HTMLSelectElement>);

            if (event.defaultPrevented) {
                event.stopPropagation();
            }
        };

        element.addEventListener('keydown', forward, true);

        return () => element.removeEventListener('keydown', forward, true);
    }, []);

    useEffect(() => {
        if (active === null) {
            return;
        }

        elementRef.current?.querySelector('wa-option[data-active]')?.scrollIntoView({ block: 'nearest' });
    }, [active]);

    useEffect(() => {
        const element = elementRef.current;

        if (! element) {
            return;
        }

        let cancelled = false;

        /*
         * Many selects can mount in one go (a screen of new rows). The value has to be applied again once the
         * element and its options have finished rendering, or the box stays blank until something else redraws it.
         */
        const apply = (): void => {
            if (! cancelled) {
                element.value = toInternal(current);
            }
        };

        void customElements.whenDefined('wa-select').then(() => {
            apply();

            const pending = (element as unknown as { updateComplete?: Promise<unknown> }).updateComplete;

            void pending?.then(apply);
            window.requestAnimationFrame(apply);
            window.setTimeout(apply, 120);
        });

        return () => {
            cancelled = true;
        };
    }, [current, rendered.length]);

    useEffect(() => {
        const element = elementRef.current;

        if (! element) {
            return;
        }

        const handleChange = (): void => {
            const next = fromInternal(String(element.value ?? ''));

            setInner(next);
            changeRef.current?.({
                target: { value: next, name: name ?? '', id: id ?? '' },
                currentTarget: { value: next, name: name ?? '', id: id ?? '' },
            } as unknown as ChangeEvent<HTMLSelectElement>);
        };
        const handleShow = (): void => {
            window.setTimeout(() => searchRef.current?.focus(), 30);
        };
        const handleHide = (): void => {
            setQuery('');
            setActive(null);
        };
        // Fill the list just before it is used and empty it again afterwards.
        const fill = (event: Event): void => {
            if (event.type === 'keydown' && ['Tab', 'Shift', 'Control', 'Alt', 'Meta'].includes((event as KeyboardEvent).key)) {
                return;
            }

            setOpened(true);
        };
        const empty = (): void => {
            window.setTimeout(() => {
                if (! (element as unknown as { open?: boolean }).open) {
                    setOpened(false);
                }
            }, 150);
        };

        element.addEventListener('change', handleChange);
        element.addEventListener('wa-after-show', handleShow);
        element.addEventListener('wa-hide', handleHide);
        element.addEventListener('pointerdown', fill, true);
        element.addEventListener('keydown', fill, true);
        element.addEventListener('wa-after-hide', empty);
        element.addEventListener('focusout', empty);

        return () => {
            element.removeEventListener('change', handleChange);
            element.removeEventListener('wa-after-show', handleShow);
            element.removeEventListener('wa-hide', handleHide);
            element.removeEventListener('pointerdown', fill, true);
            element.removeEventListener('keydown', fill, true);
            element.removeEventListener('wa-after-hide', empty);
            element.removeEventListener('focusout', empty);
        };
    }, [name, id]);

    const height = heightFromClass(className);
    const direction = typeof document !== 'undefined'
        ? document.documentElement.dir || undefined
        : undefined;

    const select = createElement(
        'wa-select',
        {
            ref: elementRef,
            class: layoutClasses(className),
            id,
            title,
            ...Object.fromEntries(Object.entries(rest).filter(([key]) => key.startsWith('data-'))),
            dir: direction,
            disabled: disabled || undefined,
            required: required || undefined,
            'aria-label': rest['aria-label'],
            style: {
                ...(height ? { '--wa-form-control-height': height } : {}),
                ...(minWidthFromClass(className) ? { minWidth: minWidthFromClass(className) } : {}),
                ...(fontSizeFromClass(className) ? { fontSize: fontSizeFromClass(className) } : {}),
                ...(style?.color ? { '--wa-form-control-value-color': style.color } : {}),
                ...style,
            },
        },
        showSearch
            ? createElement(
                'div',
                {
                    key: '__search',
                    className: 'ac-select-search',
                    onKeyDown: (event: React.KeyboardEvent) => {
                        event.stopPropagation();

                        const enabled = visible.filter((option) => ! option.disabled);

                        if (event.key === 'Escape') {
                            void (elementRef.current as unknown as { hide?: () => void } | null)?.hide?.();
                        }

                        // Up and down move through the (filtered) names while typing keeps filtering.
                        if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && enabled.length) {
                            event.preventDefault();

                            const index = enabled.findIndex((option) => option.value === active);
                            const step = event.key === 'ArrowDown' ? 1 : -1;
                            const next = index < 0
                                ? (step === 1 ? 0 : enabled.length - 1)
                                : (index + step + enabled.length) % enabled.length;

                            setActive(enabled[next].value);
                        }

                        if (event.key === 'Enter') {
                            event.preventDefault();

                            const chosen = enabled.find((option) => option.value === active) ?? enabled[0];

                            if (chosen && elementRef.current) {
                                elementRef.current.value = toInternal(chosen.value);
                                elementRef.current.dispatchEvent(new Event('change', { bubbles: true }));
                                void (elementRef.current as unknown as { hide?: () => void }).hide?.();
                            }
                        }
                    },
                    onClick: (event: React.MouseEvent) => event.stopPropagation(),
                },
                createElement('input', {
                    ref: searchRef,
                    type: 'search',
                    value: query,
                    placeholder: document.documentElement.lang === 'ar' ? 'بحث…' : 'Search…',
                    autoComplete: 'off',
                    onChange: (event: ChangeEvent<HTMLInputElement>) => {
                        setQuery(event.target.value);
                        setActive(null);
                    },
                }),
            )
            : null,
        ...rendered.map((option) =>
            createElement(
                'wa-option',
                {
                    key: option.value,
                    value: toInternal(option.value),
                    disabled: option.disabled || undefined,
                    'data-active': active === option.value ? '' : undefined,
                    'data-color': option.color,
                    style: {
                        ...(option.color ? { '--option-color': option.color, '--wa-color-text-normal': option.color } : {}),
                        ...(visible.includes(option) ? {} : { display: 'none' }),
                    },
                },
                option.label,
            ),
        ),
        showSearch && visible.length === 0
            ? createElement('div', { key: '__none', className: 'ac-select-empty' },
                document.documentElement.lang === 'ar' ? 'لا توجد نتائج' : 'No results')
            : null,
        onCreate && needle !== '' && ! options.some((option) => option.label.trim().toLowerCase() === needle)
            ? createElement('button', {
                key: '__create',
                type: 'button',
                className: 'ac-select-create',
                onClick: (event: React.MouseEvent) => {
                    event.stopPropagation();
                    void (elementRef.current as unknown as { hide?: () => void } | null)?.hide?.();
                    onCreate(query.trim());
                },
            }, createLabel ? createLabel(query.trim()) : '+ ' + query.trim())
            : null,
    );

    if (! name) {
        return select;
    }

    return createElement(
        Fragment,
        null,
        createElement('input', { type: 'hidden', name, value: current, disabled }),
        select,
    );
}
