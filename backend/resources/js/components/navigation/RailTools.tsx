import { apiRequest } from '@/lib/http';
import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Download, Plus, Store, X } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { createPortal } from 'react-dom';

type ToolPlan = {
    billing_type: string;
    monthly_minor: number;
    once_minor: number;
};

type RailTool = {
    id: number;
    slug: string;
    name_ar: string;
    name_en: string;
    description_ar: string | null;
    description_en: string | null;
    currency: string;
    available: boolean;
    locked: boolean;
    plans: ToolPlan[];
    installation: {
        id: number;
        usable: boolean;
        enabled: boolean;
    } | null;
};

/** Dispatch after installing, enabling or removing a tool so the rail reloads. */
export const MARKETPLACE_CHANGED_EVENT = 'acconova:marketplace-changed';

const tileColors = [
    'bg-sky-500/20 text-sky-300',
    'bg-emerald-500/20 text-emerald-300',
    'bg-violet-500/20 text-violet-300',
    'bg-amber-500/20 text-amber-300',
    'bg-rose-500/20 text-rose-300',
];

function tileColor(slug: string): string {
    let hash = 0;

    for (const char of slug) {
        hash = (hash * 31 + char.charCodeAt(0)) % 997;
    }

    return tileColors[hash % tileColors.length];
}

function useMarketplaceTools(enabled: boolean) {
    const [tools, setTools] = useState<RailTool[]>([]);

    const load = useCallback(() => {
        if (! enabled) {
            return;
        }

        apiRequest<{ data: { tools: RailTool[] } }>('/api/marketplace')
            .then((response) => setTools(response.data.tools))
            .catch(() => setTools([]));
    }, [enabled]);

    useEffect(() => {
        load();
        window.addEventListener(MARKETPLACE_CHANGED_EVENT, load);

        return () => window.removeEventListener(MARKETPLACE_CHANGED_EVENT, load);
    }, [load]);

    return tools;
}

function fromPrice(tool: RailTool, ar: boolean): string {
    const paid = tool.plans.filter((plan) => plan.billing_type !== 'free');

    if (paid.length === 0) {
        return ar ? 'مجاني' : 'Free';
    }

    const cheapest = [...paid].sort((a, b) =>
        (a.billing_type === 'once' ? a.once_minor : a.monthly_minor)
        - (b.billing_type === 'once' ? b.once_minor : b.monthly_minor),
    )[0];
    const minor = cheapest.billing_type === 'once' ? cheapest.once_minor : cheapest.monthly_minor;
    const amount = `${(minor / 100).toLocaleString(ar ? 'ar' : 'en', { maximumFractionDigits: 2 })} ${tool.currency}`;
    const suffix = cheapest.billing_type === 'once'
        ? (ar ? 'مرة واحدة' : 'one-time')
        : (ar ? '/ شهر' : '/ month');
    const hasFree = tool.plans.some((plan) => plan.billing_type === 'free');

    return `${hasFree ? (ar ? 'مجاني · من ' : 'Free · from ') : (ar ? 'من ' : 'From ')}${amount} ${suffix}`;
}

/**
 * "Apps" block of the rail: installed tools on top, an "Add" row that opens the
 * recommendation modal, and a heading that leads to the full marketplace.
 */
export function RailToolsSection({
    enabled,
    expanded,
    ar,
    badge,
    currentUrl,
}: {
    enabled: boolean;
    expanded: boolean;
    ar: boolean;
    badge: number;
    currentUrl: string;
}) {
    const tools = useMarketplaceTools(enabled);
    const [pickerOpen, setPickerOpen] = useState(false);

    const installed = useMemo(
        () => tools.filter((tool) => tool.installation?.usable && tool.installation.enabled),
        [tools],
    );

    if (! enabled) {
        return null;
    }

    const row = [
        'relative flex h-8 items-center rounded-[9px] transition duration-150',
        expanded ? 'gap-2.5 px-2.5' : 'justify-center px-0',
    ].join(' ');

    return (
        <div>
            {expanded ? (
                <Link
                    href="/app/marketplace"
                    className="mb-0.5 mt-3 flex w-full items-center gap-1 rounded-[8px] px-2.5 py-1 text-[11px] font-semibold text-[var(--ac-text-muted)] transition hover:bg-[var(--ac-button-hover-bg)] hover:text-[var(--ac-text)]"
                >
                    {ar ? 'الأدوات' : 'Apps'}
                    {ar ? <ChevronLeft size={12} /> : <ChevronRight size={12} />}
                    {badge > 0 && (
                        <span className="ms-auto rounded-full bg-red-500 px-1.5 text-[10px] font-bold leading-[16px] text-white">
                            {badge}
                        </span>
                    )}
                </Link>
            ) : (
                <div className="mx-2 my-2 border-t border-[var(--ac-line)]" />
            )}

            <div className="flex flex-col gap-0.5">
                {installed.map((tool) => {
                    const name = ar ? tool.name_ar : tool.name_en;
                    const href = `/app/marketplace/open/${tool.installation?.id}`;
                    const active = currentUrl.startsWith(href);

                    return (
                        <Link
                            key={tool.id}
                            href={href}
                            title={expanded ? undefined : name}
                            className={[
                                row,
                                active
                                    ? 'bg-white/[0.12] font-semibold text-white'
                                    : 'text-[var(--ac-text-soft)] hover:bg-white/[0.07] hover:text-white',
                            ].join(' ')}
                        >
                            <span className={['flex size-5 shrink-0 items-center justify-center rounded-[6px] text-[10px] font-bold', tileColor(tool.slug)].join(' ')}>
                                {name.charAt(0).toUpperCase()}
                            </span>
                            {expanded && <span className="min-w-0 flex-1 truncate text-[13px] font-medium">{name}</span>}
                        </Link>
                    );
                })}

                <button
                    type="button"
                    title={expanded ? undefined : (ar ? 'إضافة أداة' : 'Add a tool')}
                    onClick={() => setPickerOpen(true)}
                    className={[row, 'text-[var(--ac-text-soft)] hover:bg-white/[0.07] hover:text-white'].join(' ')}
                >
                    <span className="flex size-5 shrink-0 items-center justify-center rounded-full border border-current">
                        <Plus size={12} />
                    </span>
                    {expanded && <span className="text-[13px] font-medium">{ar ? 'إضافة' : 'Add'}</span>}
                </button>
            </div>

            <ToolPicker
                open={pickerOpen}
                onClose={() => setPickerOpen(false)}
                tools={tools.filter((tool) => ! tool.installation && tool.available && ! tool.locked)}
                ar={ar}
            />
        </div>
    );
}

function ToolPicker({
    open,
    onClose,
    tools,
    ar,
}: {
    open: boolean;
    onClose: () => void;
    tools: RailTool[];
    ar: boolean;
}) {
    useEffect(() => {
        if (! open) {
            return;
        }

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [open, onClose]);

    if (! open || typeof document === 'undefined') {
        return null;
    }

    const featured = tools.slice(0, 3);
    const others = tools.slice(3);
    const headings = ar
        ? ['أداة مقترحة للبداية', 'أداة لتوسيع نظامك', 'أداة لرفع الكفاءة']
        : ['Top starter tool', 'Top tool to extend your system', 'Top efficiency tool'];

    const installButton = (
        <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-[var(--ac-bg-soft)] text-[var(--ac-text-soft)] transition group-hover:bg-[var(--ac-accent)] group-hover:text-white">
            <Download size={16} />
        </span>
    );

    return createPortal(
        <div className="fixed inset-0 z-[120] flex items-center justify-center p-4" role="dialog" aria-modal="true">
            <button
                type="button"
                aria-label={ar ? 'إغلاق' : 'Close'}
                className="absolute inset-0 bg-black/45 backdrop-blur-[2px]"
                onClick={onClose}
            />

            <div className="relative flex max-h-[88vh] w-full max-w-[860px] flex-col overflow-hidden rounded-[22px] bg-[var(--ac-surface)] text-[var(--ac-text)] shadow-[0_30px_80px_rgba(0,0,0,.35)]">
                <div className="flex items-center justify-between gap-3 px-7 pb-3 pt-6">
                    <h2 className="text-[17px] font-bold">{ar ? 'مختارة لك' : 'Picked for you'}</h2>
                    <button
                        type="button"
                        aria-label={ar ? 'إغلاق' : 'Close'}
                        onClick={onClose}
                        className="flex size-9 items-center justify-center rounded-full bg-[var(--ac-bg-soft)] transition hover:bg-[var(--ac-line)]"
                    >
                        <X size={16} />
                    </button>
                </div>

                <div className="space-y-5 overflow-y-auto px-7 pb-4 pt-2">
                    {tools.length === 0 ? (
                        <div className="flex flex-col items-center rounded-[16px] border border-dashed border-[var(--ac-line)] px-6 py-14 text-center">
                            <span className="flex size-12 items-center justify-center rounded-[14px] bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]">
                                <Store size={22} />
                            </span>
                            <p className="mt-3 text-sm font-bold">{ar ? 'ركّبت كل الأدوات المتاحة' : 'You have every available tool'}</p>
                            <p className="mt-1 text-xs text-[var(--ac-text-muted)]">{ar ? 'ستظهر هنا الأدوات الجديدة عند إضافتها.' : 'New tools will show up here when they are added.'}</p>
                        </div>
                    ) : (
                        <>
                            <div className="grid gap-3 md:grid-cols-3">
                                {featured.map((tool, index) => {
                                    const name = ar ? tool.name_ar : tool.name_en;

                                    return (
                                        <Link
                                            key={tool.id}
                                            href="/app/marketplace"
                                            onClick={onClose}
                                            className="group flex flex-col overflow-hidden rounded-[16px] border border-[var(--ac-line)] transition hover:border-[var(--ac-line-strong)]"
                                        >
                                            <span className="block flex-1 p-4">
                                                <strong className="block text-[15px] leading-6">{headings[index]}</strong>
                                                <span className="mt-1 line-clamp-3 block text-[13px] leading-5 text-[var(--ac-text-muted)]">
                                                    {ar ? tool.description_ar : tool.description_en}
                                                </span>
                                            </span>
                                            <span className="flex items-center gap-3 bg-[var(--ac-bg-soft)] px-4 py-3">
                                                <span className={['flex size-10 shrink-0 items-center justify-center rounded-[11px] text-sm font-bold', tileColor(tool.slug)].join(' ')}>
                                                    {name.charAt(0).toUpperCase()}
                                                </span>
                                                <span className="min-w-0 flex-1">
                                                    <strong className="block truncate text-[13px]">{name}</strong>
                                                    <span className="block truncate text-[11px] text-[var(--ac-text-muted)]">{fromPrice(tool, ar)}</span>
                                                </span>
                                                {installButton}
                                            </span>
                                        </Link>
                                    );
                                })}
                            </div>

                            {others.length > 0 && (
                                <div>
                                    <h3 className="mb-3 text-[13px] font-bold">{ar ? 'أدوات قد يحتاجها عملك' : 'More tools your business might need'}</h3>
                                    <div className="grid gap-3 md:grid-cols-2">
                                        {others.map((tool) => {
                                            const name = ar ? tool.name_ar : tool.name_en;

                                            return (
                                                <Link
                                                    key={tool.id}
                                                    href="/app/marketplace"
                                                    onClick={onClose}
                                                    className="group flex items-start gap-3 rounded-[16px] border border-[var(--ac-line)] p-4 transition hover:border-[var(--ac-line-strong)]"
                                                >
                                                    <span className={['flex size-11 shrink-0 items-center justify-center rounded-[12px] text-base font-bold', tileColor(tool.slug)].join(' ')}>
                                                        {name.charAt(0).toUpperCase()}
                                                    </span>
                                                    <span className="min-w-0 flex-1">
                                                        <strong className="block truncate text-[13px]">{name}</strong>
                                                        <span className="block text-[11px] font-semibold text-[var(--ac-text-muted)]">{fromPrice(tool, ar)}</span>
                                                        <span className="mt-1 line-clamp-2 block text-xs leading-5 text-[var(--ac-text-muted)]">
                                                            {ar ? tool.description_ar : tool.description_en}
                                                        </span>
                                                    </span>
                                                    {installButton}
                                                </Link>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}
                        </>
                    )}
                </div>

                <div className="px-7 pb-5 pt-1 text-xs text-[var(--ac-text-muted)]">
                    {ar ? 'اكتشف المزيد في ' : 'Discover more in the '}
                    <Link
                        href="/app/marketplace"
                        onClick={onClose}
                        className="font-semibold text-[var(--ac-text)] underline underline-offset-2"
                    >
                        {ar ? 'متجر الأدوات' : 'Tools marketplace'}
                    </Link>
                </div>
            </div>
        </div>,
        document.body,
    );
}
