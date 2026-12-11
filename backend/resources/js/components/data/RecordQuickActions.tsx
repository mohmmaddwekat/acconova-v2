import {
    ArrowLeft,
    ArrowRight,
    Star,
} from 'lucide-react';
import {
    router,
    usePage,
} from '@inertiajs/react';
import {
    useEffect,
} from 'react';
import type {
    AppPageProps,
} from '@/types/app';
import {
    rememberNavigation,
    rememberRecent,
    toggleFavorite,
    useRecordNavigation,
    useWorkspaceRecords,
    type WorkspaceRecordKind,
} from '@/lib/workspaceRecords';

export type RecordSibling = { href?: string; onSelect?: () => void; label?: string };

export type RecordSiblings = {
    previous: RecordSibling | null;
    next: RecordSibling | null;
};

function goTo(target: RecordSibling | null): void {
    if (! target) {
        return;
    }

    if (target.onSelect) {
        target.onSelect();

        return;
    }

    if (target.href) {
        router.visit(target.href);
    }
}

export function RecordQuickActions({
    recordKey,
    kind,
    label,
    detail,
    href,
    ar,
    siblings,
}: {
    recordKey: string;
    kind: WorkspaceRecordKind;
    label: string;
    detail?: string | null;
    href: string;
    ar: boolean;
    /** When given, the arrows follow this list order instead of the recently opened records. */
    siblings?: RecordSiblings;
}) {
    const organizationId =
        usePage<AppPageProps>()
            .props
            .workspace
            .activeOrganization
            ?.id
        ?? null;

    const {
        favorites,
    } =
        useWorkspaceRecords(
            organizationId,
        );

    const history =
        useRecordNavigation(
            organizationId,
            kind,
            recordKey,
        );

    const previous = siblings ? siblings.previous : history.previous;
    const next = siblings ? siblings.next : history.next;

    const favorite =
        favorites.some(
            (item) =>
                item.key ===
                    recordKey,
        );

    const item = {
        key:
            recordKey,
        kind,
        label,
        detail,
        href,
    };

    useEffect(() => {
        rememberRecent(
            organizationId,
            item,
        );
        rememberNavigation(
            organizationId,
            item,
        );
    }, [
        organizationId,
        recordKey,
        kind,
        label,
        detail,
        href,
    ]);

    return (
        <div className="flex items-center gap-1.5">
            <button
                type="button"
                disabled={! previous}
                onClick={() => goTo(previous)}
                title={ar
                    ? 'السجل السابق'
                    : 'Previous record'}
                className="flex h-9 min-w-9 items-center justify-center gap-1.5 rounded-[11px] border border-[var(--ac-line)] px-2.5 text-[var(--ac-text-muted)] transition hover:bg-[var(--ac-surface-soft)] disabled:opacity-35"
            >
                {ar
                    ? <ArrowRight size={14} className="shrink-0" />
                    : <ArrowLeft size={14} className="shrink-0" />}
                {previous?.label && <span className="hidden max-w-[130px] truncate text-xs font-semibold text-[var(--ac-text)] sm:inline">{previous.label}</span>}
            </button>

            <button
                type="button"
                disabled={! next}
                onClick={() => goTo(next)}
                title={ar
                    ? 'السجل التالي'
                    : 'Next record'}
                className="flex h-9 min-w-9 items-center justify-center gap-1.5 rounded-[11px] border border-[var(--ac-line)] px-2.5 text-[var(--ac-text-muted)] transition hover:bg-[var(--ac-surface-soft)] disabled:opacity-35"
            >
                {next?.label && <span className="hidden max-w-[130px] truncate text-xs font-semibold text-[var(--ac-text)] sm:inline">{next.label}</span>}
                {ar
                    ? <ArrowLeft size={14} className="shrink-0" />
                    : <ArrowRight size={14} className="shrink-0" />}
            </button>

            <button
                type="button"
                aria-pressed={
                    favorite
                }
                onClick={() =>
                    toggleFavorite(
                        organizationId,
                        item,
                    )}
                title={favorite
                    ? (
                        ar
                            ? 'إزالة من المفضلة'
                            : 'Remove from favorites'
                    )
                    : (
                        ar
                            ? 'تثبيت في المفضلة'
                            : 'Pin to favorites'
                    )}
                className={[
                    'flex size-9 items-center justify-center rounded-[11px] border transition',
                    favorite
                        ? 'border-amber-400/50 bg-[var(--ac-surface-soft)] text-amber-500'
                        : 'border-[var(--ac-line)] text-[var(--ac-text-muted)] hover:bg-[var(--ac-surface-soft)]',
                ].join(' ')}
            >
                <Star
                    size={14}
                    fill={
                        favorite
                            ? 'currentColor'
                            : 'none'
                    }
                />
            </button>
        </div>
    );
}
