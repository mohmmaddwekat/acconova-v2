import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

type Placement = { slot: string; installation_id: number; name_en: string; name_ar: string | null; height: number };
type Frame = Placement & { key: string; url: string };
type Message = { type?: string; id?: string; capability?: string; params?: Record<string, unknown> };

/**
 * Shows the marketplace tools that belong to the page the user is on. Every page of the app gets this through
 * AppShell, so a tool can be placed on any page (or on all of them) without each page knowing about it. The server
 * decides which tools: installed here, declared by the tool, switched on by an admin, and matching this page.
 * Each tool runs in the same sandbox as its own page and reaches data only through the permission-checked gateway.
 */
export function MarketplaceSlot() {
    const ar = useLocale() === 'ar';
    const path = usePage().url.split('?')[0];
    const [items, setItems] = useState<Frame[]>([]);
    const [heights, setHeights] = useState<Record<string, number>>({});
    const frames = useRef(new Map<string, HTMLIFrameElement>());

    useEffect(() => {
        let alive = true;

        async function load(): Promise<void> {
            const list = await apiRequest<{ data: Placement[] }>(`/api/marketplace/placements?path=${encodeURIComponent(path)}`).catch(() => ({ data: [] as Placement[] }));
            const launched = await Promise.all(list.data.map(async item => {
                const launch = await apiRequest<{ url: string }>(`/api/marketplace/installations/${item.installation_id}/launch`, { method: 'POST' }).catch(() => null);

                return launch ? { ...item, key: `${item.slot}:${item.installation_id}`, url: `${launch.url}?slot=${encodeURIComponent(item.slot)}&lang=${ar ? 'ar' : 'en'}` } : null;
            }));

            if (alive) setItems(launched.filter((item): item is Frame => item !== null));
        }

        setItems([]);
        void load();

        return () => { alive = false; };
    }, [path]);

    useEffect(() => {
        if (items.length === 0) return undefined;

        const listener = (event: MessageEvent<Message>): void => {
            const entry = items.find(item => frames.current.get(item.key)?.contentWindow === event.source);

            if (! entry) return;

            if (event.data?.type === 'acconova:resize') {
                const height = Number((event.data as { height?: number }).height);

                if (Number.isFinite(height) && height > 40) setHeights(current => ({ ...current, [entry.key]: Math.min(Math.ceil(height), 1400) }));

                return;
            }

            if (event.data?.type !== 'acconova:request' || ! event.data.id) return;

            const id = event.data.id;
            const reply = (body: Record<string, unknown>): void => frames.current.get(entry.key)?.contentWindow?.postMessage({ type: 'acconova:response', id, ...body }, '*');

            apiRequest<{ data: unknown }>(`/api/marketplace/installations/${entry.installation_id}/gateway`, { method: 'POST', body: JSON.stringify({ capability: event.data.capability, params: event.data.params ?? {} }) })
                .then(response => reply({ ok: true, data: response.data }))
                .catch(failure => reply({ ok: false, error: failure instanceof Error ? failure.message : 'error' }));
        };

        window.addEventListener('message', listener);

        return () => window.removeEventListener('message', listener);
    }, [items]);

    if (items.length === 0) return null;

    return (
        <section aria-label={ar ? 'أدوات إضافية' : 'Extra tools'} className="mx-auto mb-8 mt-2 grid w-full max-w-[1680px] gap-4 px-3 sm:px-5 lg:px-8 2xl:px-10">
            {items.map(item => (
                <article key={item.key}>
                    <iframe
                        ref={frame => { if (frame) frames.current.set(item.key, frame); else frames.current.delete(item.key); }}
                        title={item.name_en}
                        src={item.url}
                        sandbox="allow-scripts"
                        referrerPolicy="no-referrer"
                        style={{ height: heights[item.key] ?? item.height }}
                        scrolling="no"
                        className="block w-full border-0 bg-transparent"
                    />
                </article>
            ))}
        </section>
    );
}
