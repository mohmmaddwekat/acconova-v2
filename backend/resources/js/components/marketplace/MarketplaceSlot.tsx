import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { usePage } from '@inertiajs/react';
import { Puzzle, X } from 'lucide-react';
import { useSandboxGuard } from './useSandboxGuard';
import { createContext, useContext, useEffect, useRef, useState, type MutableRefObject, type PropsWithChildren, type ReactElement } from 'react';

type Position = 'top' | 'bottom' | 'button' | 'inline';
type Placement = { slot: string; position: Position; installation_id: number; name_en: string; name_ar: string | null; height: number };
type Frame = Placement & { key: string; url: string };
type Message = { type?: string; id?: string; capability?: string; params?: Record<string, unknown>; height?: number; text?: string; mode?: string };
type Inserter = (text: string, mode: 'append' | 'replace') => void;

type Value = { items: Frame[]; heights: Record<string, number>; register: (key: string, frame: HTMLIFrameElement | null) => void; open: string | null; setOpen: (key: string | null) => void; watch: (slot: string) => () => void; inserters: MutableRefObject<Map<string, Inserter>>; formData: MutableRefObject<Map<string, unknown>>; frameOf: (slot: string) => Window[] };

const MarketplaceContext = createContext<Value | null>(null);

/**
 * Loads the marketplace tools that belong to the page the user is on and runs the bridge between their sandboxed
 * frames and the permission-checked gateway. The shell wraps every app page with it, so a tool can be put on any page
 * (or on all of them) without the page knowing. The server decides which tools: installed here, usable on this plan,
 * and placed on this page by an admin. Removing a placement, disabling or uninstalling the tool removes it from the page.
 */
export function MarketplaceProvider({ children }: PropsWithChildren) {
    const path = usePage().url.split('?')[0];
    const ar = useLocale() === 'ar';
    const [items, setItems] = useState<Frame[]>([]);
    const [heights, setHeights] = useState<Record<string, number>>({});
    const [open, setOpen] = useState<string | null>(null);
    const frames = useRef(new Map<string, HTMLIFrameElement>());
    const inserters = useRef(new Map<string, Inserter>());
    const formData = useRef(new Map<string, unknown>());
    const [formSlots, setFormSlots] = useState<string[]>([]);

    /** A form asks for the tools placed inside it; they load only while that form is on screen. */
    const watch = (slot: string): (() => void) => {
        setFormSlots(current => current.includes(slot) ? current : [...current, slot]);

        return () => setFormSlots(current => current.filter(item => item !== slot));
    };

    useEffect(() => {
        let alive = true;

        async function load(): Promise<void> {
            const list = await apiRequest<{ data: Placement[] }>(`/api/marketplace/placements?path=${encodeURIComponent(path)}${formSlots.map(slot => `&slots[]=${encodeURIComponent(slot)}`).join('')}`).catch(() => ({ data: [] as Placement[] }));
            const launched = await Promise.all(list.data.map(async item => {
                const launch = await apiRequest<{ url: string }>(`/api/marketplace/installations/${item.installation_id}/launch`, { method: 'POST' }).catch(() => null);

                return launch ? { ...item, key: `${item.slot}:${item.installation_id}`, url: `${launch.url}?slot=${encodeURIComponent(item.slot)}&lang=${ar ? 'ar' : 'en'}` } : null;
            }));

            if (alive) setItems(launched.filter((item): item is Frame => item !== null));
        }

        setItems([]);
        setOpen(null);
        void load();

        return () => { alive = false; };
    }, [path, ar, formSlots]);

    useEffect(() => {
        if (items.length === 0) return undefined;

        const listener = (event: MessageEvent<Message>): void => {
            const entry = items.find(item => frames.current.get(item.key)?.contentWindow === event.source);

            if (! entry) return;

            if (event.data?.type === 'acconova:resize') {
                const height = Number(event.data.height);

                if (Number.isFinite(height) && height > 40) setHeights(current => ({ ...current, [entry.key]: Math.min(Math.ceil(height), 1400) }));

                return;
            }

            if (event.data?.type === 'acconova:insert') {
                const text = typeof event.data.text === 'string' ? event.data.text.slice(0, 2000) : '';

                if (entry.slot.startsWith('form.') && text !== '') inserters.current.get(entry.slot)?.(text, event.data.mode === 'replace' ? 'replace' : 'append');

                return;
            }

            if (event.data?.type !== 'acconova:request' || ! event.data.id) return;

            if (event.data.capability === 'form.context') {
                if (entry.slot.startsWith('form.')) frames.current.get(entry.key)?.contentWindow?.postMessage({ type: 'acconova:response', id: event.data.id, ok: true, data: formData.current.get(entry.slot) ?? null }, '*');

                return;
            }

            const id = event.data.id;
            const reply = (body: Record<string, unknown>): void => frames.current.get(entry.key)?.contentWindow?.postMessage({ type: 'acconova:response', id, ...body }, '*');

            apiRequest<{ data: unknown }>(`/api/marketplace/installations/${entry.installation_id}/gateway`, { method: 'POST', body: JSON.stringify({ capability: event.data.capability, params: event.data.params ?? {} }) })
                .then(response => reply({ ok: true, data: response.data }))
                .catch(failure => reply({ ok: false, error: failure instanceof Error ? failure.message : 'error' }));
        };

        window.addEventListener('message', listener);

        return () => window.removeEventListener('message', listener);
    }, [items]);

    const register = (key: string, frame: HTMLIFrameElement | null): void => {
        if (frame) frames.current.set(key, frame); else frames.current.delete(key);
    };
    const frameOf = (slot: string): Window[] => items.filter(item => item.slot === slot).map(item => frames.current.get(item.key)?.contentWindow).filter((win): win is Window => Boolean(win));
    const opened = items.find(item => item.key === open);

    return (
        <MarketplaceContext.Provider value={{ items, heights, register, open, setOpen, watch, inserters, formData, frameOf }}>
            {children}
            {opened && (
                <div className="fixed inset-0 z-[80] flex items-center justify-center bg-black/40 p-4" role="dialog" aria-modal="true" onClick={() => setOpen(null)}>
                    <div className="flex max-h-[88vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-2xl" onClick={event => event.stopPropagation()}>
                        <header className="flex items-center justify-between border-b border-[var(--ac-line)] px-4 py-3">
                            <h2 className="font-bold">{ar ? opened.name_ar || opened.name_en : opened.name_en}</h2>
                            <button type="button" aria-label={ar ? 'إغلاق' : 'Close'} onClick={() => setOpen(null)} className="rounded-lg p-1.5 hover:bg-[var(--ac-accent-soft)]"><X size={18} /></button>
                        </header>
                        <div className="overflow-y-auto p-4"><ToolFrame item={opened} /></div>
                    </div>
                </div>
            )}
        </MarketplaceContext.Provider>
    );
}

function ToolFrame({ item }: { item: Frame }): ReactElement {
    const context = useContext(MarketplaceContext) as Value;
    const guard = useSandboxGuard();

    if (guard.blocked) return <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-700">{item.name_en}: stopped, it tried to navigate away.</p>;

    return (
        <iframe
            ref={frame => context.register(item.key, frame)}
            onLoad={guard.onLoad}
            title={item.name_en}
            src={item.url}
            sandbox="allow-scripts"
            referrerPolicy="no-referrer"
            style={{ height: context.heights[item.key] ?? item.height }}
            scrolling="no"
            className="block w-full border-0 bg-transparent"
        />
    );
}

/** Renders the tools an admin placed at this position on the current page. "top" also holds the toolbar buttons. */
export function MarketplaceZone({ position }: { position: 'top' | 'bottom' }): ReactElement | null {
    const context = useContext(MarketplaceContext);
    const ar = useLocale() === 'ar';

    if (! context) return null;

    const tools = context.items.filter(item => item.position === position);
    const buttons = position === 'top' ? context.items.filter(item => item.position === 'button') : [];

    if (tools.length === 0 && buttons.length === 0) return null;

    const gutter = 'mx-auto w-full max-w-[1680px] px-3 sm:px-5 lg:px-8 2xl:px-10';

    return (
        <>
            {buttons.length > 0 && (
                <div className={`${gutter} mt-3 flex flex-wrap justify-end gap-2`}>
                    {buttons.map(item => (
                        <button key={item.key} type="button" onClick={() => context.setOpen(item.key)} className="inline-flex items-center gap-2 rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3.5 py-2 text-sm font-semibold text-[var(--ac-text)] shadow-[var(--ac-shadow-soft)] hover:border-[var(--ac-accent)]">
                            <Puzzle size={16} className="text-[var(--ac-accent)]" />{ar ? item.name_ar || item.name_en : item.name_en}
                        </button>
                    ))}
                </div>
            )}
            {tools.length > 0 && (
                <section aria-label={ar ? 'أدوات إضافية' : 'Extra tools'} className={`${gutter} ${position === 'top' ? 'mb-4 mt-3' : 'mb-8 mt-2'} grid gap-4`}>
                    {tools.map(item => <article key={item.key}><ToolFrame item={item} /></article>)}
                </section>
            )}
        </>
    );
}

/**
 * Puts the tools an admin placed in a form slot inside that form. A tool can hand text to the field it sits next to
 * (acconova:insert); the form decides how to apply it, and only the text goes through, never a script or a style.
 */
export function MarketplaceInline({ slot, onInsert, data }: { slot: string; onInsert: Inserter; data?: Record<string, string | number | null> }): ReactElement | null {
    const context = useContext(MarketplaceContext);
    const latest = useRef(onInsert);

    latest.current = onInsert;

    useEffect(() => {
        if (! context) return undefined;

        const stop = context.watch(slot);
        const inserters = context.inserters.current;

        inserters.set(slot, (text, mode) => latest.current(text, mode));

        return () => { stop(); inserters.delete(slot); };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [slot]);

    const snapshot = JSON.stringify(data ?? null);

    useEffect(() => {
        if (! context) return;

        context.formData.current.set(slot, data ?? null);
        context.frameOf(slot).forEach(win => win.postMessage({ type: 'acconova:context', data: data ?? null }, '*'));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [snapshot]);

    const tools = context?.items.filter(item => item.slot === slot && item.position === 'inline') ?? [];

    if (tools.length === 0) return null;

    return <div className="mt-3 grid gap-3">{tools.map(item => <article key={item.key}><ToolFrame item={item} /></article>)}</div>;
}
