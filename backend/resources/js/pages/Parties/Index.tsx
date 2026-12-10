import { useLocale } from '@/lib/i18n';
import { t } from '@/lib/i18n';
import {
    Head,
    Link,
    usePage,
} from '@inertiajs/react';
import {
    BellRing,
    CalendarClock,
    HandCoins,
    PanelRightOpen,
    Plus,
    Search,
    Sparkles,
    TrendingUp,
    UsersRound,
    X,
} from 'lucide-react';
import {
    useCallback,
    useEffect,
    useState,
} from 'react';

import { DataPagination } from '@/components/data/DataPagination';
import {
    CustomerSegmentsPanel,
} from '@/components/dashboard/CustomerSegmentsPanel';
import {
    AdvancedFilterBuilder,
    type AdvancedFilterCondition,
} from '@/components/data/AdvancedFilterBuilder';
import { BulkEditDialog } from '@/components/data/BulkEditDialog';
import {
    ListPreferencesControl,
    useListPreferences,
    type ListColumn,
} from '@/components/data/ListPreferences';
import { SavedViews } from '@/components/data/SavedViews';
import { SmartEmptyState } from '@/components/data/SmartEmptyState';
import { ConfirmDialog } from '@/components/feedback/ConfirmDialog';
import { useToast } from '@/components/feedback/ToastProvider';
import {
    archiveParty,
    bulkPartyAction,
    fetchParties,
    fetchParty,
    fetchPartyOverview,
    restoreParty,
    updateParty,
    type PartyBulkAction,
    type PartyFilters,
    type PartyPayload,
} from '@/features/parties/api';
import { PartyBulkActionBar } from '@/features/parties/components/PartyBulkActionBar';
import { PartyDataActions } from '@/features/parties/components/PartyDataActions';
import { PartyDetailDrawer } from '@/features/parties/components/PartyDetailDrawer';
import { PartyEditorDrawer } from '@/features/parties/components/PartyEditorDrawer';
import {
    countPartyFilters,
    PartyFilterPopover,
    type PartyFilterState,
} from '@/features/parties/components/PartyFilterPopover';
import { PartyImportDialog } from '@/features/parties/components/PartyImportDialog';
import { PartyAgingLegend } from '@/features/parties/components/PartyAgingBar';
import { PARTY_ROW_GRID, PartyListItem } from '@/features/parties/components/PartyListItem';
import {
    activeQuickTab,
    PartyOverviewCards,
    PartyQuickTabs,
    type PartyQuickTab,
} from '@/features/parties/components/PartyOverviewCards';
import { PartySplitPreview } from '@/features/parties/components/PartySplitPreview';
import {
    canArchiveParties,
    canEditParties,
} from '@/features/parties/permissions';
import type {
    Party,
    PartyBalanceFilter,
    PartyIndexResponse,
    PartyOverview,
} from '@/features/parties/types';
import { ApiError, apiRequest } from '@/lib/http';
import { useLiveRefresh } from '@/lib/live';
import { AppShell } from '@/layouts/AppShell';
import type {
    AppPageProps,
} from '@/types/app';

type PendingAction = {
    kind:
        | 'archive'
        | 'restore';

    party: Party;
};

type PendingBulkAction = {
    action: PartyBulkAction;

    ids: number[];
};

/**
 * Resolve the document language used by exports.
 */
function currentLocale(): string {
    if (
        typeof document ===
        'undefined'
    ) {
        return 'en';
    }

    return (
        document.documentElement
            .lang || 'en'
    );
}

/**
 * Render the complete AccoNova Party operating workspace.
 *
 * This index combines responsive pagination, live search, advanced filters,
 * full-dataset export, bulk import, Party details, internal notes, and atomic
 * multi-record archive or restore operations.
 */
export default function PartiesIndex() {
    const { workspace } = usePage<AppPageProps>().props;
    return <PartiesWorkspace key={workspace.activeOrganization?.id ?? 'none'} />;
}

/** Reset transient records, dialogs and selections when the authorized workspace changes. */
function PartiesWorkspace() {
    const ar = useLocale() === 'ar';
    const {
        workspace,
    } = usePage<AppPageProps>().props;

    const activeOrganization =
        workspace.activeOrganization;

    const activeRole =
        activeOrganization?.role;

    const customPermissions =
        activeOrganization?.permissions;

    const builtInFinanceAccess = [
        'owner',
        'admin',
        'manager',
        'accountant',
    ].includes(
        activeRole
        ?? '',
    );

    const canViewSalesFinance =
        customPermissions
            ? customPermissions.includes(
                'finance.sales.view',
            )
            : builtInFinanceAccess;

    const canViewPipeline =
        customPermissions
            ? customPermissions.includes(
                'parties.view',
            )
            : Boolean(activeOrganization);

    const allowCreate = activeOrganization?.permissions ? activeOrganization.permissions.some(p=>['parties.manage','parties.create'].includes(p)) : canEditParties(activeRole);
    const allowEdit = activeOrganization?.permissions ? activeOrganization.permissions.some(p=>['parties.manage','parties.update'].includes(p)) : canEditParties(activeRole);

    const allowArchive = activeOrganization?.permissions ? activeOrganization.permissions.includes('parties.archive') : canArchiveParties(activeRole);

    const [
        response,
        setResponse,
    ] =
        useState<PartyIndexResponse | null>(
            null,
        );

    const [loading, setLoading] =
        useState(false);

    const [error, setError] =
        useState<string | null>(
            null,
        );

    const [
        draftSearch,
        setDraftSearch,
    ] = useState('');

    const [search, setSearch] =
        useState('');

    const [
        filters,
        setFilters,
    ] =
        useState<PartyFilterState>({
            status: 'active',
            sort: 'name_asc',
        });

    const [
        advancedConditions,
        setAdvancedConditions,
    ] = useState<AdvancedFilterCondition[]>([]);

    const [balance, setBalance] =
        useState<PartyBalanceFilter | undefined>(undefined);

    const [overview, setOverview] =
        useState<PartyOverview | null>(null);

    const [bulkEditOpen, setBulkEditOpen] =
        useState(false);

    const [page, setPage] =
        useState(1);

    const [perPage, setPerPage] =
        useState(25);

    const [
        selectedIds,
        setSelectedIds,
    ] =
        useState<Set<number>>(
            new Set(),
        );

    const [
        editorOpen,
        setEditorOpen,
    ] = useState(false);

    const [
        editingParty,
        setEditingParty,
    ] =
        useState<Party | null>(
            null,
        );

    const [
        detailParty,
        setDetailParty,
    ] =
        useState<Party | null>(
            null,
        );

    const [
        detailDrawerOpen,
        setDetailDrawerOpen,
    ] = useState(false);

    const [
        splitView,
        setSplitView,
    ] = useState(false);

    const [
        pendingAction,
        setPendingAction,
    ] =
        useState<PendingAction | null>(
            null,
        );

    const [
        pendingBulk,
        setPendingBulk,
    ] =
        useState<PendingBulkAction | null>(
            null,
        );

    const [
        actionBusy,
        setActionBusy,
    ] = useState(false);

    const [
        importOpen,
        setImportOpen,
    ] = useState(false);

    const { showToast } = useToast();

    useEffect(() => {
        if (
            typeof window === 'undefined'
            || ! activeOrganization
        ) {
            return;
        }

        setSplitView(
            window.localStorage.getItem(
                'acconova:split-view:parties:'
                + String(activeOrganization.id),
            ) === '1',
        );
    }, [
        activeOrganization?.id,
    ]);

    /*
     * Global search / quick-create deep links are intentionally handled by the
     * destination page so the same editor/detail drawer is reused everywhere.
     */
    useEffect(() => {
        if (
            typeof window === 'undefined'
            || ! activeOrganization
        ) {
            return;
        }

        const url = new URL(window.location.href);
        const createRequested =
            url.searchParams.get('create') === '1';
        const focusId =
            Number(url.searchParams.get('focus') ?? 0);
        const editId =
            Number(url.searchParams.get('edit') ?? 0);

        if (createRequested && allowCreate) {
            openCreate();
            url.searchParams.delete('create');
            window.history.replaceState({}, '', url);
        }

        if (
            Number.isInteger(editId)
            && editId > 0
            && allowEdit
        ) {
            url.searchParams.delete('edit');
            window.history.replaceState({}, '', url);

            void fetchParty(editId)
                .then((party) => {
                    openEdit(party);
                })
                .catch(() => {
                    setError(
                        ar
                            ? 'تعذر فتح الجهة للتعديل.'
                            : 'The Party could not be opened for editing.',
                    );
                });

            return;
        }

        if (Number.isInteger(focusId) && focusId > 0) {
            url.searchParams.delete('focus');
            window.history.replaceState({}, '', url);

            void fetchParty(focusId)
                .then((party) => {
                    setDetailParty(party);
                    setDetailDrawerOpen(
                        ! splitView,
                    );
                })
                .catch(() => {
                    setError(
                        ar
                            ? 'تعذر فتح الجهة المطلوبة.'
                            : 'The requested Party could not be opened.',
                    );
                });
        }
    }, [
        activeOrganization?.id,
        allowCreate,
        allowEdit,
        ar,
        splitView,
    ]);

    const partyColumns: ListColumn[] = [
        {
            key: 'identity',
            label: ar ? 'الجهة' : 'Party',
        },
        {
            key: 'roles',
            label: ar ? 'النوع' : 'Type',
        },
        {
            key: 'contact',
            label: ar ? 'التواصل' : 'Contact',
        },
        {
            key: 'owed_to_us',
            label: ar ? 'لي عليه' : 'Owes me',
        },
        {
            key: 'we_owe',
            label: ar ? 'له عليّ' : 'I owe',
        },
        {
            key: 'aging',
            label: ar ? 'عمر الدين' : 'Debt age',
        },
        {
            key: 'location',
            label: ar ? 'الموقع' : 'Location',
        },
        {
            key: 'actions',
            label: ar ? 'الإجراءات' : 'Actions',
        },
    ];

    const listPreferences = useListPreferences(
        `acconova:list-preferences:parties-v4:${activeOrganization?.id ?? 'none'}`,
        partyColumns,
    );

    const advancedFilterValues = advancedConditions.reduce(
        (result, condition) => {
            const value = condition.value.trim();

            if (! value) {
                return result;
            }

            if (condition.field === 'city') {
                result.city = value;
            }

            if (condition.field === 'country_code') {
                result.country_code = value;
            }

            return result;
        },
        {} as Pick<PartyFilters, 'city' | 'country_code'>,
    );

    const partyFilters:
        PartyFilters = {
        search,

        role:
            filters.role,

        type:
            filters.type,

        contact:
            filters.contact,

        status:
            filters.status,

        sort:
            filters.sort,

        balance,

        ...advancedFilterValues,

        page,

        perPage,

        locale:
            currentLocale(),
    };

    /**
     * Load the current Party page from Laravel.
     */
    const loadParties =
        useCallback(
            async (silent = false): Promise<void> => {
                if (
                    ! activeOrganization
                ) {
                    setResponse(null);

                    return;
                }

                if (! silent) {
                    setLoading(true);
                    setError(null);
                }

                try {
                    const data =
                        await fetchParties(
                            partyFilters,
                        );

                    setResponse(
                        data,
                    );

                    void fetchPartyOverview()
                        .then(setOverview)
                        .catch(() => setOverview(null));
                } catch (
                    exception
                ) {
                    if (silent) {
                        return;
                    }

                    setError(
                        exception instanceof
                        ApiError
                            ? exception.message
                            : t('ui.acconova_could_not_load_your_relationships'),
                    );
                } finally {
                    setLoading(
                        false,
                    );
                }
            },
            [
                activeOrganization,
                filters.contact,
                filters.role,
                filters.sort,
                filters.status,
                filters.type,
                balance,
                page,
                perPage,
                search,
                advancedFilterValues.city,
                advancedFilterValues.country_code,
            ],
        );

    useEffect(() => {
        void loadParties();
    }, [
        loadParties,
    ]);

    useLiveRefresh(
        () => void loadParties(true),
    );

    useEffect(() => {
        const timeout =
            window.setTimeout(
                () => {
                    const nextSearch =
                        draftSearch.trim();

                    if (
                        nextSearch !==
                        search
                    ) {
                        setSearch(
                            nextSearch,
                        );

                        setPage(1);
                    }
                },
                350,
            );

        return () => {
            window.clearTimeout(
                timeout,
            );
        };
    }, [
        draftSearch,
        search,
    ]);

    useEffect(() => {
        /*
         * Selection intentionally belongs to one visible view. Changing
         * search, filtering, page, or page size clears it so hidden records
         * are never modified accidentally.
         */
        setSelectedIds(
            new Set(),
        );
    }, [
        filters,
        balance,
        page,
        perPage,
        search,
    ]);

    const quickTab = activeQuickTab(
        filters.role,
        balance,
    );

    /**
     * Switch the role / overdue quick tab above the list.
     */
    function changeQuickTab(
        tab: PartyQuickTab,
    ): void {
        setFilters((current) => ({
            ...current,
            role: tab === 'customer' || tab === 'supplier'
                ? tab
                : undefined,
        }));

        setBalance((current) =>
            tab === 'overdue'
                ? 'overdue'
                : current === 'overdue'
                    ? undefined
                    : current,
        );

        setPage(1);
    }

    /**
     * Toggle the balance filter from the summary cards.
     */
    function changeBalance(
        next: PartyBalanceFilter | undefined,
    ): void {
        setBalance(next);
        setPage(1);
    }





    /**
     * Reset the live Party search.
     */
    function clearSearch(): void {
        setDraftSearch('');
        setSearch('');
        setPage(1);
    }

    /**
     * Apply advanced Party filters.
     */
    function applyFilters(
        nextFilters: PartyFilterState,
    ): void {
        setFilters(
            nextFilters,
        );

        setPage(1);
    }

    /**
     * Change page size and return to page one.
     */
    function changePerPage(
        nextPerPage: number,
    ): void {
        setPerPage(
            nextPerPage,
        );

        setPage(1);
    }

    /**
     * Open the clean Party creation editor.
     */
    function openCreate(): void {
        setDetailDrawerOpen(false);
        setDetailParty(null);
        setEditingParty(null);
        setEditorOpen(true);
    }

    /**
     * Open one Party for editing.
     */
    function openEdit(
        party: Party,
    ): void {
        setDetailDrawerOpen(false);
        setDetailParty(null);
        setEditingParty(
            party,
        );
        setEditorOpen(true);
    }

    /**
     * Open the Party context surface.
     */
    function openDetail(
        party: Party,
    ): void {
        if (
            splitView
        ) {
            setDetailParty(
                party,
            );
            setDetailDrawerOpen(
                false,
            );

            return;
        }

        window.location.assign(
            '/app/parties/'
            + String(
                party.id,
            ),
        );
    }

    function toggleSplitView(): void {
        const next =
            ! splitView;

        setSplitView(
            next,
        );
        setDetailDrawerOpen(
            false,
        );

        if (! next) {
            setDetailParty(
                null,
            );
        }

        if (
            typeof window !== 'undefined'
            && activeOrganization
        ) {
            window.localStorage.setItem(
                'acconova:split-view:parties:'
                + String(
                    activeOrganization.id,
                ),
                next ? '1' : '0',
            );
        }
    }

    /**
     * Reflect an inline Party detail update and refresh the list data.
     */
    function handlePartyChanged(
        party: Party,
    ): void {
        setDetailParty(
            party,
        );

        void loadParties();
    }

    /**
     * Toggle one Party selection.
     */
    function handleSelectionChange(
        party: Party,
        selected: boolean,
    ): void {
        setSelectedIds(
            (
                current,
            ) => {
                const next =
                    new Set(
                        current,
                    );

                if (selected) {
                    next.add(
                        party.id,
                    );
                } else {
                    next.delete(
                        party.id,
                    );
                }

                return next;
            },
        );
    }

    function partyPayload(
        party: Party,
        patch: Partial<Party> = {},
    ): PartyPayload {
        return {
            type: party.type,
            ...(party.type === 'company'
                ? {
                    company_name:
                        patch.company_name
                        ?? party.company_name
                        ?? '',
                }
                : {
                    name:
                        patch.name
                        ?? party.name
                        ?? '',
                }),
            email:
                patch.email !== undefined
                    ? patch.email
                    : party.email,
            phone:
                patch.phone !== undefined
                    ? patch.phone
                    : party.phone,
            tax_number:
                patch.tax_number !== undefined
                    ? patch.tax_number
                    : party.tax_number,
            credit_limit:
                patch.credit_limit !== undefined
                    ? patch.credit_limit
                    : party.credit_limit,
            address_line_1:
                patch.address_line_1 !== undefined
                    ? patch.address_line_1
                    : party.address_line_1,
            address_line_2:
                patch.address_line_2 !== undefined
                    ? patch.address_line_2
                    : party.address_line_2,
            city:
                patch.city !== undefined
                    ? patch.city
                    : party.city,
            state:
                patch.state !== undefined
                    ? patch.state
                    : party.state,
            postal_code:
                patch.postal_code !== undefined
                    ? patch.postal_code
                    : party.postal_code,
            country_code:
                patch.country_code !== undefined
                    ? patch.country_code
                    : party.country_code,
            roles: patch.roles ?? party.roles,
        };
    }

    async function inlineUpdateParty(
        party: Party,
        patch: Partial<Party>,
    ): Promise<void> {
        if (! allowEdit) {
            return;
        }

        // A blank name is refused here and the editor stays open, so the user can fix it.
        const renamed = patch.company_name ?? patch.name;

        if (typeof renamed === 'string' && renamed.trim() === '') {
            showToast(
                ar ? 'الاسم مطلوب.' : 'The name is required.',
                'error',
            );

            throw new Error('name_required');
        }

        try {
            const updated = await updateParty(
                party.id,
                partyPayload(
                    party,
                    patch,
                ),
            );

            setResponse((current) =>
                current
                    ? {
                        ...current,
                        data: current.data.map((item) =>
                            item.id === updated.id
                                ? {
                                    ...updated,
                                    balance_summary:
                                        item.balance_summary,
                                }
                                : item,
                        ),
                    }
                    : current,
            );

            if (detailParty?.id === updated.id) {
                setDetailParty({
                    ...updated,
                    balance_summary:
                        detailParty.balance_summary,
                });
            }

            showToast(
                ar
                    ? 'تم تحديث الجهة مباشرة.'
                    : 'Party updated inline.',
            );
        } catch (exception) {
            showToast(
                exception instanceof ApiError
                    ? exception.message
                    : t('errors.unexpected'),
                'error',
            );
            throw exception;
        }
    }

    async function applyBulkEdit(
        patch: Record<string, string>,
    ): Promise<void> {
        if (
            ! allowEdit
            || actionBusy
            || selectedIds.size === 0
        ) {
            return;
        }

        setActionBusy(true);

        try {
            const result = await apiRequest<{
                data: {
                    affected: number;
                };
            }>(
                '/api/parties/bulk-edit',
                {
                    method: 'POST',
                    body: JSON.stringify({
                        party_ids:
                            Array.from(
                                selectedIds,
                            ),
                        changes: patch,
                    }),
                },
            );

            setBulkEditOpen(false);
            setSelectedIds(new Set());
            await loadParties();

            showToast(
                ar
                    ? `تم تعديل ${result.data.affected} جهة.`
                    : `Updated ${result.data.affected} Parties.`,
            );
        } catch (exception) {
            showToast(
                exception instanceof ApiError
                    ? exception.message
                    : t('errors.unexpected'),
                'error',
            );
        } finally {
            setActionBusy(false);
        }
    }

    const parties =
        response?.data ?? [];

    const detailPartyPosition = detailParty
        ? parties.findIndex((item) => item.id === detailParty.id)
        : -1;

    const partySiblings = detailPartyPosition < 0
        ? undefined
        : {
            previous: detailPartyPosition > 0
                ? { onSelect: () => setDetailParty(parties[detailPartyPosition - 1]) }
                : null,
            next: detailPartyPosition < parties.length - 1
                ? { onSelect: () => setDetailParty(parties[detailPartyPosition + 1]) }
                : null,
        };

    const total =
        response?.meta.total ??
        0;

    const currentPage =
        response?.meta
            .current_page ?? 1;

    const lastPage =
        response?.meta
            .last_page ?? 1;

    const selectedCount =
        selectedIds.size;

    const allPageSelected =
        parties.length > 0 &&
        parties.every(
            (
                party,
            ) =>
                selectedIds.has(
                    party.id,
                ),
        );

    /**
     * Select or unselect every record on the currently visible page.
     */
    function toggleCurrentPageSelection(): void {
        setSelectedIds(
            (
                current,
            ) => {
                const next =
                    new Set(
                        current,
                    );

                if (
                    allPageSelected
                ) {
                    parties.forEach(
                        (
                            party,
                        ) =>
                            next.delete(
                                party.id,
                            ),
                    );
                } else {
                    parties.forEach(
                        (
                            party,
                        ) =>
                            next.add(
                                party.id,
                            ),
                    );
                }

                return next;
            },
        );
    }

    /**
     * Ask for confirmation before archiving one Party.
     */
    function requestArchive(
        party: Party,
    ): void {
        setPendingAction({
            kind: 'archive',
            party,
        });
    }

    /**
     * Ask for confirmation before restoring one Party.
     */
    function requestRestore(
        party: Party,
    ): void {
        setPendingAction({
            kind: 'restore',
            party,
        });
    }

    /**
     * Execute one confirmed Party lifecycle action.
     */
    async function confirmPendingAction(): Promise<void> {
        if (
            ! pendingAction ||
            actionBusy
        ) {
            return;
        }

        setActionBusy(true);

        try {
            if (
                pendingAction.kind ===
                'archive'
            ) {
                await archiveParty(
                    pendingAction
                        .party.id,
                );

                const archivedParty =
                    pendingAction.party;

                showToast(
                    t('ui.relationship_archived_historical_data_remains_preserved'),
                    'success',
                    {
                        label:
                            ar
                                ? 'تراجع'
                                : 'Undo',
                        run:
                            async () => {
                                await restoreParty(
                                    archivedParty.id,
                                );
                                await loadParties();
                            },
                    },
                    8000,
                );
            } else {
                await restoreParty(
                    pendingAction
                        .party.id,
                );

                showToast(
                    t('ui.relationship_restored_to_the_active_ledger'),
                );
            }

            setDetailParty(null);
            setPendingAction(null);

            await loadParties();
        } catch (exception) {
            showToast(
                exception instanceof
                ApiError
                    ? exception.message
                    : t('ui.acconova_could_not_complete_this_action'),
                'error',
            );
        } finally {
            setActionBusy(
                false,
            );
        }
    }

    /**
     * Open bulk-action confirmation for all selected visible records.
     */
    function requestBulkAction(): void {
        if (
            selectedIds.size ===
            0
        ) {
            return;
        }

        setPendingBulk({
            action:
                filters.status ===
                'deleted'
                    ? 'restore'
                    : 'archive',

            ids:
                Array.from(
                    selectedIds,
                ),
        });
    }

    /**
     * Execute one confirmed bulk Party action.
     */
    async function confirmBulkAction(): Promise<void> {
        if (
            ! pendingBulk ||
            actionBusy
        ) {
            return;
        }

        setActionBusy(true);

        try {
            const result =
                await bulkPartyAction(
                    pendingBulk.action,
                    pendingBulk.ids,
                );

            if (
                pendingBulk.action ===
                'archive'
            ) {
                const archivedIds =
                    [
                        ...pendingBulk.ids,
                    ];

                showToast(
                    t('parties.bulkArchived', { count: result.affected }),
                    'success',
                    {
                        label:
                            ar
                                ? 'تراجع'
                                : 'Undo',
                        run:
                            async () => {
                                await bulkPartyAction(
                                    'restore',
                                    archivedIds,
                                );
                                await loadParties();
                            },
                    },
                    8000,
                );
            } else {
                showToast(
                    t('parties.bulkRestored', { count: result.affected }),
                );
            }

            setSelectedIds(
                new Set(),
            );

            setPendingBulk(null);

            await loadParties();
        } catch (exception) {
            showToast(
                exception instanceof
                ApiError
                    ? exception.message
                    : t('ui.acconova_could_not_complete_the_bulk_action'),
                'error',
            );
        } finally {
            setActionBusy(
                false,
            );
        }
    }

    const activeFilterCount =
        countPartyFilters(
            filters,
        );

    const pendingLabel =
        pendingAction?.party
            .type === 'company'
            ? pendingAction.party
                  .company_name
            : pendingAction?.party
                  .name;

    return (
        <AppShell>
            <Head title={t('ui.relationships_acconova')} />

            <main className="mx-auto w-full max-w-[1680px] min-w-0 px-3 py-5 sm:px-5 sm:py-7 lg:px-8 lg:py-9 2xl:px-10">
                <section className="flex flex-wrap items-end justify-between gap-3">
                    <div className="min-w-0">
                        <h1 className="text-2xl font-semibold tracking-[-0.04em] sm:text-3xl">
                            {ar ? 'العلاقات' : 'Relationships'}
                        </h1>

                        <p className="mt-1 text-sm text-[var(--ac-text-soft)]">
                            {ar
                                ? 'العملاء والموردون وأرصدتهم في مكان واحد'
                                : 'Customers, suppliers and their balances in one place'}
                            {activeOrganization && (
                                <span className="text-[var(--ac-text-muted)]">
                                    {' · '}
                                    {total}{' '}
                                    {t('ui.relationship')}
                                </span>
                            )}
                        </p>
                    </div>

                    {activeOrganization && allowCreate && (
                        <button
                            type="button"
                            onClick={openCreate}
                            className="flex h-11 items-center justify-center gap-2 rounded-[14px] bg-[var(--ac-text)] px-5 text-sm font-semibold text-[var(--ac-surface)] shadow-[var(--ac-shadow-soft)] transition hover:-translate-y-0.5"
                        >
                            <Plus size={16} />
                            {t('ui.new_relationship')}
                        </button>
                    )}
                </section>

                {activeOrganization && (
                    <PartyOverviewCards
                        overview={overview}
                        balance={balance}
                        ar={ar}
                        onBalanceChange={changeBalance}
                    />
                )}

                {activeOrganization && (
                    <div className="mt-5 flex flex-wrap items-center gap-2">
                        <Link
                            href="/app/parties/intelligence"
                            className="inline-flex h-10 items-center gap-2 rounded-[12px] border border-[var(--ac-accent)] bg-[var(--ac-accent-soft)] px-3 text-xs font-semibold text-[var(--ac-accent)] transition hover:-translate-y-px"
                        >
                            <Sparkles size={14} />
                            {ar ? 'ذكاء العملاء' : 'Customer intelligence'}
                        </Link>

                        <Link
                            href="/app/follow-ups"
                            className="inline-flex h-10 items-center gap-2 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-xs font-semibold text-[var(--ac-text-soft)] transition hover:border-[var(--ac-accent)] hover:text-[var(--ac-accent)]"
                        >
                            <BellRing size={14} />
                            {ar ? 'طابور المتابعة' : 'Follow-up queue'}
                        </Link>

                        {canViewPipeline && (
                            <Link
                                href="/app/crm/pipeline"
                                className="inline-flex h-10 items-center gap-2 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-xs font-semibold text-[var(--ac-text-soft)] transition hover:border-[var(--ac-accent)] hover:text-[var(--ac-accent)]"
                            >
                                <TrendingUp size={14} />
                                {ar ? 'مسار المبيعات' : 'Sales pipeline'}
                            </Link>
                        )}

                        {canViewSalesFinance && (
                            <>
                                <Link
                                    href="/app/parties/payment-promises"
                                    className="inline-flex h-10 items-center gap-2 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-xs font-semibold text-[var(--ac-text-soft)] transition hover:border-[var(--ac-accent)] hover:text-[var(--ac-accent)]"
                                >
                                    <CalendarClock size={14} />
                                    {ar ? 'وعود الدفع' : 'Payment promises'}
                                </Link>

                                <Link
                                    href="/app/finance/collections"
                                    className="inline-flex h-10 items-center gap-2 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-xs font-semibold text-[var(--ac-text-soft)] transition hover:border-[var(--ac-accent)] hover:text-[var(--ac-accent)]"
                                >
                                    <HandCoins size={14} />
                                    {ar ? 'التحصيل' : 'Collections'}
                                </Link>
                            </>
                        )}
                    </div>
                )}

                {activeOrganization && (
                    <CustomerSegmentsPanel
                        ar={ar}
                        currency={activeOrganization.currency ?? ''}
                    />
                )}

                {activeOrganization && (
                    <section className="mt-7 overflow-visible rounded-[22px] border border-[var(--ac-line)] bg-[var(--ac-surface-soft)] shadow-[var(--ac-shadow-soft)] lg:mt-10 lg:rounded-[28px]">
                        <div className="rounded-t-[22px] border-b border-[var(--ac-line)] bg-[var(--ac-surface)] p-3 sm:p-5 lg:rounded-t-[28px] lg:p-6">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <PartyQuickTabs
                                    overview={overview}
                                    active={quickTab}
                                    ar={ar}
                                    onChange={changeQuickTab}
                                />

                                <div className="flex flex-wrap items-center gap-2 [&_a]:whitespace-nowrap [&_button]:whitespace-nowrap">
                                    <SavedViews
                                        storageKey={`acconova:saved-views:parties:${activeOrganization?.id ?? 'none'}`}
                                        ar={ar}
                                        value={{
                                            search,
                                            filters,
                                            perPage,
                                            advancedConditions,
                                        }}
                                        onApply={(saved) => {
                                            setDraftSearch(saved.search);
                                            setSearch(saved.search);
                                            setFilters(saved.filters);
                                            setPerPage(saved.perPage);
                                            setAdvancedConditions(
                                                saved.advancedConditions ?? [],
                                            );
                                            setPage(1);
                                        }}
                                    />

                                    <PartyDataActions
                                        filters={
                                            partyFilters
                                        }
                                        canImport={allowEdit && allowCreate}
                                        onImport={() =>
                                            setImportOpen(
                                                true,
                                            )
                                        }
                                    />

                                    <Link
                                        href="/app/follow-ups"
                                        className="flex h-11 items-center justify-center gap-2 rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-4 text-sm font-semibold text-[var(--ac-text-soft)] transition hover:bg-[var(--ac-surface-soft)]"
                                    >
                                        <BellRing size={15} />
                                        {ar ? 'قائمة المتابعة' : 'Follow-ups'}
                                    </Link>
                                </div>
                            </div>

                            <div className="mt-4 flex flex-col gap-2 border-t border-[var(--ac-line)] pt-4 lg:flex-row lg:items-center">
                                <div className="relative min-w-0 flex-1 lg:max-w-[460px]">
                                    <Search
                                        size={15}
                                        className="absolute start-3.5 top-1/2 -translate-y-1/2 text-[var(--ac-text-muted)]"
                                    />

                                    <input
                                        value={
                                            draftSearch
                                        }
                                        onChange={(
                                            event,
                                        ) =>
                                            setDraftSearch(
                                                event
                                                    .target
                                                    .value,
                                            )
                                        }
                                        placeholder={ar ? 'ابحث بالاسم أو الهاتف أو المدينة' : 'Search name, phone or city'}
                                        title={t('ui.search_name_email_phone_tax_number_city')}
                                        className="h-10 w-full rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-bg)] ps-10 pe-11 text-sm outline-none transition placeholder:text-[var(--ac-text-faint)] focus:border-[var(--ac-accent)] focus:bg-[var(--ac-surface)] focus:ring-4 focus:ring-[var(--ac-accent-soft)]"
                                    />

                                    {draftSearch && (
                                        <button
                                            type="button"
                                            aria-label={t('ui.clear_search')}
                                            onClick={
                                                clearSearch
                                            }
                                            className="absolute end-1 top-1/2 flex size-8 -translate-y-1/2 items-center justify-center rounded-[10px] text-[var(--ac-text-muted)]"
                                        >
                                            <X
                                                size={14}
                                            />
                                        </button>
                                    )}
                                </div>

                                <div className="flex flex-wrap items-center gap-2 [&_button]:whitespace-nowrap">
                                    <PartyFilterPopover
                                        value={
                                            filters
                                        }
                                        onChange={
                                            applyFilters
                                        }
                                    />

                                    <AdvancedFilterBuilder
                                        ar={ar}
                                        value={advancedConditions}
                                        onChange={(next) => {
                                            setAdvancedConditions(next);
                                            setPage(1);
                                        }}
                                        fields={[
                                            {
                                                key: 'city',
                                                label: ar ? 'المدينة' : 'City',
                                                type: 'text',
                                                operators: ['contains', 'equals'],
                                            },
                                            {
                                                key: 'country_code',
                                                label: ar ? 'رمز الدولة' : 'Country code',
                                                type: 'text',
                                                operators: ['equals'],
                                                placeholder: 'PS / JO / US',
                                            },
                                        ]}
                                    />

                                    <ListPreferencesControl
                                        columns={partyColumns}
                                        order={listPreferences.order}
                                        hidden={listPreferences.hidden}
                                        density={listPreferences.density}
                                        onOrderChange={listPreferences.setOrder}
                                        onToggleColumn={listPreferences.toggleColumn}
                                        onDensityChange={listPreferences.setDensity}
                                        ar={ar}
                                    />

                                    <button
                                        type="button"
                                        onClick={
                                            toggleSplitView
                                        }
                                        aria-pressed={
                                            splitView
                                        }
                                        className={[
                                            'inline-flex h-10 items-center justify-center gap-2 rounded-[12px] border px-3 text-[11px] font-semibold transition',
                                            splitView
                                                ? 'border-[var(--ac-accent)] bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]'
                                                : 'border-[var(--ac-line)] bg-[var(--ac-surface)] text-[var(--ac-text-soft)] hover:border-[var(--ac-line-strong)]',
                                        ].join(' ')}
                                    >
                                        <PanelRightOpen
                                            size={14}
                                        />
                                        {ar
                                            ? 'عرض مقسوم'
                                            : 'Split view'}
                                    </button>

                                    {allowEdit && selectedIds.size > 0 && filters.status !== 'deleted' && (
                                        <button
                                            type="button"
                                            onClick={() => setBulkEditOpen(true)}
                                            className="inline-flex h-10 items-center rounded-[12px] border border-[var(--ac-accent)] bg-[var(--ac-accent-soft)] px-3 text-[11px] font-semibold text-[var(--ac-accent)]"
                                        >
                                            {ar
                                                ? `تعديل جماعي (${selectedIds.size})`
                                                : `Bulk edit (${selectedIds.size})`}
                                        </button>
                                    )}
                                </div>
                            </div>

                            {(search ||
                                activeFilterCount >
                                    0) && (
                                <div className="mt-3 flex flex-wrap items-center gap-2 text-[11px] text-[var(--ac-text-muted)]">
                                    <span>
                                        {t('ui.view_refined_by')}
                                    </span>

                                    {search && (
                                        <span className="rounded-full bg-[var(--ac-bg-soft)] px-2.5 py-1 font-semibold text-[var(--ac-text-soft)]">
                                            “{search}”
                                        </span>
                                    )}

                                    {activeFilterCount >
                                        0 && (
                                        <span className="rounded-full bg-[var(--ac-accent-soft)] px-2.5 py-1 font-semibold text-[var(--ac-accent-strong)]">
                                            {t('count.filters', { count: activeFilterCount })}
                                        </span>
                                    )}
                                </div>
                            )}
                        </div>

                        {error && (
                            <div className="border-b border-[var(--ac-danger)]/15 bg-[var(--ac-danger)]/5 px-4 py-3 text-sm text-[var(--ac-danger)]">
                                {error}
                            </div>
                        )}

                        {loading ? (
                            <div className="space-y-3 p-3 lg:space-y-0 lg:p-0">
                                {[
                                    1,
                                    2,
                                    3,
                                    4,
                                ].map(
                                    (
                                        item,
                                    ) => (
                                        <div
                                            key={
                                                item
                                            }
                                            className="h-[165px] animate-pulse rounded-[20px] border border-[var(--ac-line)] bg-white/60 lg:h-[90px] lg:rounded-none lg:border-x-0 lg:border-t-0"
                                        />
                                    ),
                                )}
                            </div>
                        ) : parties.length ===
                          0 ? (
                            <SmartEmptyState
                                icon={UsersRound}
                                title={t('ui.no_relationships_match_this_view')}
                                description={t('ui.clear_the_search_adjust_the_filters_or_import_existing_business_data')}
                                primary={allowCreate ? (
                                    <button
                                        type="button"
                                        onClick={openCreate}
                                        className="inline-flex h-11 items-center gap-2 rounded-[14px] bg-[var(--ac-accent-solid)] px-5 text-sm font-semibold text-[var(--ac-accent-solid-text)]"
                                    >
                                        <Plus size={15} />
                                        {t('ui.new_relationship')}
                                    </button>
                                ) : undefined}
                                secondary={(allowEdit && allowCreate) ? (
                                    <button
                                        type="button"
                                        onClick={() => setImportOpen(true)}
                                        className="inline-flex h-11 items-center rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-5 text-sm font-semibold text-[var(--ac-text-soft)]"
                                    >
                                        {ar ? 'استيراد Excel / CSV' : 'Import Excel / CSV'}
                                    </button>
                                ) : undefined}
                            />
                        ) : (
                            <div
                                className={
                                    splitView
                                    && detailParty
                                        ? 'grid gap-4 xl:grid-cols-[minmax(0,1fr)_360px]'
                                        : ''
                                }
                            >
                                <div className="min-w-0">
                                    <div className={`hidden border-b border-[var(--ac-line)] bg-[var(--ac-surface-soft)] px-5 py-3 text-[10px] font-semibold text-[var(--ac-text-muted)] lg:grid lg:items-center lg:gap-4 xl:px-6 ${PARTY_ROW_GRID}`}>
                                        <span aria-hidden="true" />

                                        {! listPreferences.hidden.includes('identity') && (
                                            <span
                                                style={{
                                                    order: Math.max(
                                                        listPreferences.order.indexOf('identity'),
                                                        0,
                                                    ),
                                                }}
                                            >
                                                {ar ? 'الجهة' : 'Party'}
                                            </span>
                                        )}

                                        {! listPreferences.hidden.includes('roles') && (
                                            <span
                                                style={{
                                                    order: Math.max(
                                                        listPreferences.order.indexOf('roles'),
                                                        0,
                                                    ),
                                                }}
                                            >
                                                {ar ? 'النوع' : 'Type'}
                                            </span>
                                        )}

                                        {! listPreferences.hidden.includes('contact') && (
                                            <span
                                                style={{
                                                    order: Math.max(
                                                        listPreferences.order.indexOf('contact'),
                                                        0,
                                                    ),
                                                }}
                                            >
                                                {ar ? 'التواصل' : 'Contact'}
                                            </span>
                                        )}

                                        {! listPreferences.hidden.includes('owed_to_us') && (
                                            <span
                                                style={{
                                                    order: Math.max(
                                                        listPreferences.order.indexOf('owed_to_us'),
                                                        0,
                                                    ),
                                                }}
                                            >
                                                {ar ? 'لي عليه' : 'Owes me'}
                                            </span>
                                        )}

                                        {! listPreferences.hidden.includes('we_owe') && (
                                            <span
                                                style={{
                                                    order: Math.max(
                                                        listPreferences.order.indexOf('we_owe'),
                                                        0,
                                                    ),
                                                }}
                                            >
                                                {ar ? 'له عليّ' : 'I owe'}
                                            </span>
                                        )}

                                        {! listPreferences.hidden.includes('aging') && (
                                            <span
                                                style={{
                                                    order: Math.max(
                                                        listPreferences.order.indexOf('aging'),
                                                        0,
                                                    ),
                                                }}
                                            >
                                                {ar ? 'عمر الدين' : 'Debt age'}
                                            </span>
                                        )}

                                        {! listPreferences.hidden.includes('location') && (
                                            <span
                                                style={{
                                                    order: Math.max(
                                                        listPreferences.order.indexOf('location'),
                                                        0,
                                                    ),
                                                }}
                                            >
                                                {ar ? 'الموقع' : 'Location'}
                                            </span>
                                        )}

                                        {! listPreferences.hidden.includes('actions') && (
                                            <span
                                                className="text-end"
                                                style={{
                                                    order: Math.max(
                                                        listPreferences.order.indexOf('actions'),
                                                        0,
                                                    ),
                                                }}
                                            >
                                                {ar ? 'الإجراءات' : 'Actions'}
                                            </span>
                                        )}
                                    </div>

                                    {parties.map(
                                        (
                                            party,
                                        ) => (
                                            <PartyListItem
                                                key={
                                                    party.id
                                                }
                                                party={
                                                    party
                                                }
                                                selected={selectedIds.has(
                                                    party.id,
                                                )}
                                                selectable={
                                                    allowArchive
                                                }
                                                canEdit={
                                                    allowEdit
                                                }
                                                canArchive={
                                                    allowArchive
                                                }
                                                columnOrder={
                                                    listPreferences.order
                                                }
                                                hiddenColumns={
                                                    listPreferences.hidden
                                                }
                                                density={
                                                    listPreferences.density
                                                }
                                                onInlineUpdate={
                                                    inlineUpdateParty
                                                }
                                                onSelectionChange={
                                                    handleSelectionChange
                                                }
                                                onView={
                                                    openDetail
                                                }
                                                onEdit={
                                                    openEdit
                                                }
                                                onArchive={
                                                    requestArchive
                                                }
                                                onRestore={
                                                    requestRestore
                                                }
                                            />
                                        ),
                                    )}
                                </div>

                                {splitView
                                && detailParty && (
                                    <PartySplitPreview
                                        party={
                                            detailParty
                                        }
                                        ar={
                                            ar
                                        }
                                        canEdit={
                                            allowEdit
                                        }
                                        onOpenFull={() =>
                                            window.location.assign(
                                                '/app/parties/'
                                                + String(
                                                    detailParty.id,
                                                ),
                                            )
                                        }
                                        onEdit={() =>
                                            openEdit(
                                                detailParty,
                                            )
                                        }
                                        onClose={() =>
                                            setDetailParty(
                                                null,
                                            )
                                        }
                                    />
                                )}
                            </div>
                        )}

                        {overview?.balances_visible && parties.length > 0 && (
                            <div className="border-t border-[var(--ac-line)] px-5 py-3 xl:px-6">
                                <PartyAgingLegend ar={ar} />
                            </div>
                        )}

                        <DataPagination
                            page={
                                currentPage
                            }
                            lastPage={
                                lastPage
                            }
                            perPage={
                                perPage
                            }
                            total={
                                total
                            }
                            loading={
                                loading
                            }
                            onPageChange={
                                setPage
                            }
                            onPerPageChange={
                                changePerPage
                            }
                        />
                    </section>
                )}

                <PartyDetailDrawer
                    siblings={partySiblings}
                    open={
                        detailDrawerOpen
                        && detailParty !==
                            null
                    }
                    party={
                        detailParty
                    }
                    canEdit={
                        allowEdit
                    }
                    canArchive={
                        allowArchive
                    }
                    onClose={() => {
                        setDetailDrawerOpen(
                            false,
                        );

                        if (! splitView) {
                            setDetailParty(
                                null,
                            );
                        }
                    }}
                    onChanged={
                        handlePartyChanged
                    }
                    onEdit={
                        openEdit
                    }
                    onArchive={
                        requestArchive
                    }
                    onRestore={
                        requestRestore
                    }
                />

                <PartyEditorDrawer
                    open={
                        editorOpen
                    }
                    party={
                        editingParty
                    }
                    onClose={() => {
                        setEditorOpen(
                            false,
                        );

                        setEditingParty(
                            null,
                        );
                    }}
                    onSaved={() => {
                        showToast(
                            editingParty
                                ? t('ui.relationship_updated_successfully')
                                : t('ui.relationship_added_successfully'),
                        );

                        void loadParties();
                    }}
                />

                <BulkEditDialog
                    open={bulkEditOpen}
                    title={
                        ar
                            ? 'تعديل الجهات المحددة'
                            : 'Edit selected Parties'
                    }
                    description={
                        ar
                            ? 'اكتب فقط بيانات الموقع التي تريد توحيدها على السجلات المحددة.'
                            : 'Fill only the location fields you want to apply to the selected records.'
                    }
                    fields={[
                        {
                            key: 'city',
                            label: ar ? 'المدينة' : 'City',
                        },
                        {
                            key: 'state',
                            label: ar ? 'المحافظة / الولاية' : 'State / region',
                        },
                        {
                            key: 'country_code',
                            label: ar ? 'رمز الدولة' : 'Country code',
                            placeholder: 'PS / JO / US',
                        },
                    ]}
                    busy={actionBusy}
                    ar={ar}
                    onClose={() => setBulkEditOpen(false)}
                    onApply={applyBulkEdit}
                />

                <PartyImportDialog
                    open={
                        importOpen
                    }
                    onClose={() =>
                        setImportOpen(
                            false,
                        )
                    }
                    onImported={(
                        result,
                    ) => {
                        setPage(1);

                        showToast(
                            t('import.complete', result),
                        );

                        void loadParties();
                    }}
                />

                <PartyBulkActionBar
                    selectedCount={
                        selectedCount
                    }
                    action={
                        filters.status ===
                        'deleted'
                            ? 'restore'
                            : 'archive'
                    }
                    allPageSelected={
                        allPageSelected
                    }
                    onTogglePage={
                        toggleCurrentPageSelection
                    }
                    onClear={() =>
                        setSelectedIds(
                            new Set(),
                        )
                    }
                    onAction={
                        requestBulkAction
                    }
                />

                <ConfirmDialog
                    open={
                        pendingAction !==
                        null
                    }
                    title={
                        pendingAction
                            ?.kind ===
                        'restore'
                            ? t('ui.restore_this_relationship')
                            : t('ui.archive_this_relationship')
                    }
                    description={
                        pendingAction
                            ?.kind ===
                        'restore'
                            ? t('parties.restoreDescription', { name: pendingLabel ?? t('ui.this_relationship') })
                            : t('parties.archiveDescription', { name: pendingLabel ?? t('ui.this_relationship') })
                    }
                    confirmLabel={
                        pendingAction
                            ?.kind ===
                        'restore'
                            ? t('ui.restore')
                            : t('ui.archive')
                    }
                    tone={
                        pendingAction
                            ?.kind ===
                        'restore'
                            ? 'positive'
                            : 'warning'
                    }
                    busy={
                        actionBusy
                    }
                    onCancel={() => {
                        if (
                            ! actionBusy
                        ) {
                            setPendingAction(
                                null,
                            );
                        }
                    }}
                    onConfirm={() =>
                        void confirmPendingAction()
                    }
                />

                <ConfirmDialog
                    open={
                        pendingBulk !==
                        null
                    }
                    title={
                        pendingBulk
                            ?.action ===
                        'restore'
                            ? t('ui.restore_selected_relationships')
                            : t('ui.archive_selected_relationships')
                    }
                    description={
                        pendingBulk
                            ?.action ===
                        'restore'
                            ? t('parties.bulkRestoreDescription', { count: pendingBulk.ids.length })
                            : t('parties.bulkArchiveDescription', { count: pendingBulk?.ids.length ?? 0 })
                    }
                    confirmLabel={
                        pendingBulk
                            ?.action ===
                        'restore'
                            ? t('ui.restore_selected')
                            : t('ui.archive_selected')
                    }
                    tone={
                        pendingBulk
                            ?.action ===
                        'restore'
                            ? 'positive'
                            : 'warning'
                    }
                    busy={
                        actionBusy
                    }
                    onCancel={() => {
                        if (
                            ! actionBusy
                        ) {
                            setPendingBulk(
                                null,
                            );
                        }
                    }}
                    onConfirm={() =>
                        void confirmBulkAction()
                    }
                />
            </main>
        </AppShell>
    );
}
