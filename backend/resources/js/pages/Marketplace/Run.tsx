import { AppShell } from '@/layouts/AppShell';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Head } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

type Message = { source?: string; type?: string; id?: string; capability?: string; params?: Record<string, unknown> };

/**
 * Hosts a tool in a sandboxed iframe (scripts only, no same-origin access). The tool can reach AccoNova data only by
 * posting requests here, which this page forwards to the permission-checked gateway.
 */
export default function Run({ installationId }: { installationId: number }) {
    const ar = useLocale() === 'ar';
    const frame = useRef<HTMLIFrameElement>(null);
    const [src, setSrc] = useState('');
    const [title, setTitle] = useState('');
    const [error, setError] = useState('');

    useEffect(() => {
        apiRequest<{ url: string; name: string }>(`/api/marketplace/installations/${installationId}/launch`, { method: 'POST' })
            .then(response => { setSrc(response.url); setTitle(response.name); })
            .catch(() => setError(ar ? 'تعذر فتح الأداة. تحقق من أنها مفعّلة وأن خطتها سارية.' : 'Could not open the tool. Check that it is on and its plan is active.'));
    }, [installationId, ar]);

    useEffect(() => {
        async function onMessage(event: MessageEvent<Message>): Promise<void> {
            if (event.source !== frame.current?.contentWindow || event.data?.type !== 'acconova:request' || ! event.data.id) return;

            const reply = (body: Record<string, unknown>): void => frame.current?.contentWindow?.postMessage({ type: 'acconova:response', id: event.data.id, ...body }, '*');

            try {
                const response = await apiRequest<{ data: unknown }>(`/api/marketplace/installations/${installationId}/gateway`, { method: 'POST', body: JSON.stringify({ capability: event.data.capability, params: event.data.params ?? {} }) });
                reply({ ok: true, data: response.data });
            } catch (failure) {
                reply({ ok: false, error: failure instanceof Error ? failure.message : 'error' });
            }
        }

        const listener = (event: MessageEvent<Message>): void => { void onMessage(event); };
        window.addEventListener('message', listener);

        return () => window.removeEventListener('message', listener);
    }, [installationId]);

    return (
        <AppShell>
            <Head title={title || (ar ? 'أداة' : 'Tool')} />
            <main dir={ar ? 'rtl' : 'ltr'} className="mx-auto w-full max-w-[1500px] px-3 py-5 sm:px-5 lg:px-8">
                {error ? <p role="alert" className="rounded-xl bg-red-50 p-4 text-sm font-semibold text-red-700">{error}</p> : src && (
                    <iframe ref={frame} title={title} src={src} sandbox="allow-scripts" referrerPolicy="no-referrer" className="h-[75vh] w-full rounded-2xl border border-[var(--ac-line)] bg-white" />
                )}
            </main>
        </AppShell>
    );
}
