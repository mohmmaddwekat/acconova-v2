import { ProductDataActions } from '@/features/products/components/ProductDataActions';
import { ProductImportDialog } from '@/features/products/components/ProductImportDialog';
import { BulkActionBar } from '@/components/data/BulkActionBar';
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
import { apiRequest } from '@/lib/http';
import { useLiveRefresh } from '@/lib/live';
import { useLocale } from '@/lib/i18n';
import { t } from '@/lib/i18n';
import {
    Head,
    Link,
    usePage,
} from '@inertiajs/react';
import {
    List,
    Package,
    PanelRightOpen,
    Plus,
    Search,
    ShieldCheck,
    Table,
    X,
} from 'lucide-react';
import {
    useCallback,
    useEffect,
    useState,
} from 'react';

import {
    DataPagination,
} from '@/components/data/DataPagination';
import {
    ConfirmDialog,
} from '@/components/feedback/ConfirmDialog';
import { useToast } from '@/components/feedback/ToastProvider';
import {
    archiveProduct,
    fetchProducts,
    fetchProduct,
    restoreProduct,
    updateProduct,
    type ProductFilters,
} from '@/features/products/api';
import {
    ProductDetailDrawer,
} from '@/features/products/components/ProductDetailDrawer';
import {
    ProductEditorDrawer,
} from '@/features/products/components/ProductEditorDrawer';
import {
    countProductFilters,
    ProductFilterPopover,
    type ProductFilterState,
} from '@/features/products/components/ProductFilterPopover';
import {
    ProductListItem,
} from '@/features/products/components/ProductListItem';
import { adjustInventoryStock, fetchWarehouses } from '@/features/inventory/api';
import { ProductSplitPreview } from '@/features/products/components/ProductSplitPreview';
import { ProductTable } from '@/features/products/components/ProductTable';
import {
    canArchiveProducts,
    canEditProducts,
} from '@/features/products/permissions';
import type {
    Product,
    ProductIndexResponse,
} from '@/features/products/types';
import {
    ApiError,
} from '@/lib/http';
import {
    AppShell,
} from '@/layouts/AppShell';
import type {
    AppPageProps,
} from '@/types/app';

type PendingAction = {
    kind:
        | 'archive'
        | 'restore';

    product: Product;
};

/**
 * Render the complete responsive Product and Service catalog workspace.
 */
export default function ProductsIndex() {
    const { workspace } = usePage<AppPageProps>().props;
    return <ProductsWorkspace key={workspace.activeOrganization?.id ?? 'none'} />;
}

/** Reset transient records, dialogs and selections when the authorized workspace changes. */
function ProductsWorkspace() {
    const ar = useLocale() === 'ar';
    const {
        workspace,
    } = usePage<AppPageProps>().props;

    const activeOrganization =
        workspace.activeOrganization;

    const role =
        activeOrganization?.role;

    const allowCreate = activeOrganization?.permissions ? activeOrganization.permissions.some(p=>['products.manage','products.create'].includes(p)) : canEditProducts(role);
    const allowEdit = activeOrganization?.permissions ? activeOrganization.permissions.some(p=>['products.manage','products.update'].includes(p)) : canEditProducts(role);

    const allowArchive = activeOrganization?.permissions ? activeOrganization.permissions.includes('products.archive') : canArchiveProducts(role);

    const [
        response,
        setResponse,
    ] =
        useState<ProductIndexResponse | null>(
            null,
        );

    const [importOpen, setImportOpen] = useState(false);
    const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set());
    const [pendingBulk, setPendingBulk] = useState<{ action: 'archive' | 'restore'; ids: number[] } | null>(null);
    const [actionBusy, setActionBusy] = useState(false);

    const [loading, setLoading] =
        useState(false);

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
        useState<ProductFilterState>({
            status: 'active',
            sort: 'name_asc',
        });

    const [
        advancedConditions,
        setAdvancedConditions,
    ] = useState<AdvancedFilterCondition[]>([]);

    const [bulkEditOpen, setBulkEditOpen] =
        useState(false);

    const [page, setPage] =
        useState(1);

    const [perPage, setPerPage] =
        useState(25);

    const [
        editorOpen,
        setEditorOpen,
    ] = useState(false);

    const [
        editingProduct,
        setEditingProduct,
    ] =
        useState<Product | null>(
            null,
        );

    const [
        copyingProduct,
        setCopyingProduct,
    ] =
        useState<Product | null>(
            null,
        );

    const [
        detailProduct,
        setDetailProduct,
    ] =
        useState<Product | null>(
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
        tableView,
        setTableView,
    ] = useState<boolean>(() => {
        try {
            return window.localStorage.getItem('acconova:products:view') !== 'list';
        } catch {
            return true;
        }
    });

    function toggleTableView(): void {
        const next = ! tableView;

        setTableView(next);

        try {
            window.localStorage.setItem('acconova:products:view', next ? 'table' : 'list');
        } catch {
            // The preference only lives in this browser; ignore blocked storage.
        }
    }

    const [
        pendingAction,
        setPendingAction,
    ] =
        useState<PendingAction | null>(
            null,
        );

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
                'acconova:split-view:products:'
                + String(activeOrganization.id),
            ) === '1',
        );
    }, [
        activeOrganization?.id,
    ]);

    const [error, setError] =
        useState<string | null>(
            null,
        );

    /*
     * Global search / quick-create deep links reuse the existing editor and
     * detail drawer rather than creating a second catalog workflow.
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

        if (createRequested && allowCreate) {
            create();
            url.searchParams.delete('create');
            window.history.replaceState({}, '', url);
        }

        if (Number.isInteger(focusId) && focusId > 0) {
            url.searchParams.delete('focus');
            window.history.replaceState({}, '', url);

            void fetchProduct(focusId)
                .then((product) => {
                    setDetailProduct(product);
                    setDetailDrawerOpen(
                        ! splitView,
                    );
                })
                .catch(() => {
                    setError(
                        ar
                            ? 'تعذر فتح عنصر الكتالوج المطلوب.'
                            : 'The requested catalog item could not be opened.',
                    );
                });
        }
    }, [
        activeOrganization?.id,
        allowCreate,
        ar,
        splitView,
    ]);

    const productColumns: ListColumn[] = [
        {
            key: 'identity',
            label: ar ? 'المنتج / الخدمة' : 'Product / service',
        },
        {
            key: 'sku',
            label: 'SKU',
        },
        {
            key: 'price',
            label: ar ? 'سعر البيع' : 'Selling price',
        },
        {
            key: 'unit_tax',
            label: ar ? 'الوحدة والضريبة' : 'Unit & tax',
        },
        {
            key: 'stock',
            label: ar ? 'المخزون' : 'Stock',
        },
        {
            key: 'actions',
            label: ar ? 'الإجراءات' : 'Actions',
        },
    ];

    const listPreferences = useListPreferences(
        `acconova:list-preferences:products:${activeOrganization?.id ?? 'none'}`,
        productColumns,
    );

    const advancedFilterValues = advancedConditions.reduce(
        (result, condition) => {
            const value = condition.value.trim();

            if (! value) {
                return result;
            }

            if (condition.field === 'unit') {
                result.unit = value;
            }

            if (condition.field === 'price') {
                if (
                    condition.operator === 'gte'
                    || condition.operator === 'after'
                ) {
                    result.min_price = value;
                }

                if (
                    condition.operator === 'lte'
                    || condition.operator === 'before'
                ) {
                    result.max_price = value;
                }

                if (condition.operator === 'equals') {
                    result.min_price = value;
                    result.max_price = value;
                }
            }

            return result;
        },
        {} as Pick<ProductFilters, 'unit' | 'min_price' | 'max_price'>,
    );

    const productFilters:
        ProductFilters = {
        search,

        type:
            filters.type,

        status:
            filters.status,

        quality:
            filters.quality,

        sort:
            filters.sort,

        ...advancedFilterValues,

        page,

        perPage,
    };

    /**
     * Load the current Product catalog page.
     */
    const loadProducts =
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
                    setResponse(
                        await fetchProducts(
                            productFilters,
                        ),
                    );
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
                            : t('ui.acconova_could_not_load_the_catalog'),
                    );
                } finally {
                    setLoading(
                        false,
                    );
                }
            },
            [
                activeOrganization,
                filters.quality,
                filters.sort,
                filters.status,
                filters.type,
                page,
                perPage,
                search,
                advancedFilterValues.unit,
                advancedFilterValues.min_price,
                advancedFilterValues.max_price,
            ],
        );

    useEffect(() => {
        void loadProducts();
    }, [
        loadProducts,
    ]);

    useLiveRefresh(
        () => void loadProducts(true),
    );

    useEffect(() => {
        const timeout =
            window.setTimeout(
                () => {
                    const next =
                        draftSearch.trim();

                    if (
                        next !== search
                    ) {
                        setSearch(
                            next,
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

    /**
     * Open a clean Product editor.
     */
    function create(): void {
        setDetailDrawerOpen(false);
        setEditingProduct(null);
        setCopyingProduct(null);
        setDetailProduct(null);
        setEditorOpen(true);
    }

    function copy(
        product: Product,
    ): void {
        setDetailDrawerOpen(false);
        setEditingProduct(null);
        setCopyingProduct(
            product,
        );
        setDetailProduct(null);
        setEditorOpen(true);
    }

    /**
     * Open one Product for editing.
     */
    function edit(
        product: Product,
    ): void {
        setDetailDrawerOpen(false);
        setDetailProduct(null);
        setCopyingProduct(null);
        setEditingProduct(
            product,
        );
        setEditorOpen(true);
    }

    function openDetail(
        product: Product,
    ): void {
        setDetailProduct(
            product,
        );
        setDetailDrawerOpen(
            ! splitView,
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
            setDetailProduct(
                null,
            );
        }

        if (
            typeof window !== 'undefined'
            && activeOrganization
        ) {
            window.localStorage.setItem(
                'acconova:split-view:products:'
                + String(
                    activeOrganization.id,
                ),
                next ? '1' : '0',
            );
        }
    }

    /**
     * Execute the confirmed archive or restore operation.
     */
    async function confirmAction(): Promise<void> {
        if (! pendingAction || actionBusy) {
            return;
        }

        try {
            if (
                pendingAction.kind ===
                'archive'
            ) {
                await archiveProduct(
                    pendingAction
                        .product.id,
                );

                const archivedProduct =
                    pendingAction.product;

                showToast(
                    t('ui.catalog_item_archived'),
                    'success',
                    {
                        label:
                            ar
                                ? 'تراجع'
                                : 'Undo',
                        run:
                            async () => {
                                await restoreProduct(
                                    archivedProduct.id,
                                );
                                await loadProducts();
                            },
                    },
                    8000,
                );
            } else {
                await restoreProduct(
                    pendingAction
                        .product.id,
                );

                showToast(
                    t('ui.catalog_item_restored'),
                );
            }

            setPendingAction(null);
            setDetailProduct(null);

            await loadProducts();
        } catch (exception) {
            setError(
                exception instanceof
                ApiError
                    ? exception.message
                    : t('ui.the_catalog_action_could_not_be_completed'),
            );
        }
    }

    useEffect(() => {
        setSelectedIds(new Set());
    }, [
        filters,
        page,
        perPage,
        search,
        advancedConditions,
        activeOrganization?.id,
    ]);

    /** Apply only the confirmed selection; the server authorizes every record atomically. */
    async function confirmBulkAction(): Promise<void> {
        if (!pendingBulk || actionBusy) return;
        setActionBusy(true);
        try {
            const result = await apiRequest<{ data: { affected: number } }>('/api/products/bulk-action', {
                method: 'POST', body: JSON.stringify({ action: pendingBulk.action, product_ids: pendingBulk.ids }),
            });
            if (pendingBulk.action === 'archive') {
                const archivedIds = [...pendingBulk.ids];

                showToast(
                    t('products.bulkSuccess', { count: result.data.affected }),
                    'success',
                    {
                        label: ar ? 'تراجع' : 'Undo',
                        run: async () => {
                            await apiRequest('/api/products/bulk-action', {
                                method: 'POST',
                                body: JSON.stringify({
                                    action: 'restore',
                                    product_ids: archivedIds,
                                }),
                            });
                            await loadProducts();
                        },
                    },
                    8000,
                );
            } else {
                showToast(t('products.bulkSuccess', { count: result.data.affected }));
            }
            setPendingBulk(null);
            setSelectedIds(new Set());
            setDetailProduct(null);
            await loadProducts();
        } catch (error) {
            showToast(error instanceof ApiError ? error.message : t('errors.unexpected'), 'error');
        } finally { setActionBusy(false); }
    }

    async function inlineUpdateProduct(
        product: Product,
        patch: Partial<Product>,
    ): Promise<void> {
        if (! allowEdit) {
            return;
        }

        const name = typeof patch.name === 'string'
            ? patch.name.trim()
            : product.name;

        // The editor stays open on a blank name, so the user can fix it instead of losing the edit.
        if (name === '') {
            showToast(
                ar ? 'اسم العنصر مطلوب.' : 'The item name is required.',
                'error',
            );

            throw new Error('name_required');
        }

        try {
            const updated = await updateProduct(
                product.id,
                {
                    type: product.type,
                    usage: patch.usage ?? product.usage,
                    name,
                    sku: patch.sku !== undefined ? patch.sku : product.sku,
                    description: product.description,
                    unit:
                        typeof patch.unit === 'string'
                            ? patch.unit
                            : product.unit,
                    unit_price:
                        typeof patch.unit_price === 'string'
                            ? patch.unit_price
                            : product.unit_price,
                    cost_price: patch.cost_price !== undefined ? patch.cost_price : product.cost_price,
                    tax_rate:
                        typeof patch.tax_rate === 'string'
                            ? patch.tax_rate
                            : product.tax_rate,
                },
            );

            setResponse((current) =>
                current
                    ? {
                        ...current,
                        data: current.data.map((item) =>
                            item.id === updated.id
                                ? { ...item, ...updated }
                                : item,
                        ),
                    }
                    : current,
            );

            if (detailProduct?.id === updated.id) {
                setDetailProduct(updated);
            }

            showToast(
                ar
                    ? 'تم تحديث العنصر مباشرة.'
                    : 'Item updated inline.',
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

    /**
     * Sets an item's on-hand stock to a new total typed in its table cell. The difference is booked
     * as a normal stock adjustment in the default warehouse, so it stays in the stock history.
     */
    async function inlineAdjustStock(
        product: Product,
        quantity: string,
    ): Promise<void> {
        if (! allowEdit) {
            return;
        }

        const target = Number(quantity.replace(/,/g, '').trim());

        if (quantity.trim() === '' || ! Number.isFinite(target) || target < 0) {
            showToast(
                ar ? 'اكتب كمية صحيحة (صفراً أو أكثر).' : 'Enter a valid quantity (zero or more).',
                'error',
            );

            throw new Error('quantity_invalid');
        }

        const difference = Math.round((target - Number(product.stock_on_hand ?? 0)) * 10000) / 10000;

        if (difference === 0) {
            return;
        }

        try {
            const warehouses = await fetchWarehouses('active');
            const warehouse = warehouses.find((item) => item.is_default) ?? warehouses[0];

            if (! warehouse) {
                showToast(ar ? 'أنشئ مستودعاً أولاً.' : 'Create a warehouse first.', 'error');

                throw new Error('no_warehouse');
            }

            await adjustInventoryStock(product.id, {
                warehouse_id: warehouse.id,
                quantity: difference.toFixed(4),
                note: ar ? 'تعديل سريع من جدول المنتجات' : 'Quick edit from the products table',
            });

            setResponse((current) =>
                current
                    ? {
                        ...current,
                        data: current.data.map((item) =>
                            item.id === product.id
                                ? { ...item, stock_on_hand: String(target) }
                                : item,
                        ),
                    }
                    : current,
            );

            showToast(
                ar
                    ? `تم تعديل المخزون إلى ${target} (${difference > 0 ? '+' : ''}${difference} في ${warehouse.name}).`
                    : `Stock set to ${target} (${difference > 0 ? '+' : ''}${difference} in ${warehouse.name}).`,
            );
        } catch (exception) {
            if (exception instanceof ApiError) {
                showToast(exception.message, 'error');
            } else if (! (exception instanceof Error) || exception.message !== 'no_warehouse') {
                showToast(t('errors.unexpected'), 'error');
            }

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
                '/api/products/bulk-edit',
                {
                    method: 'POST',
                    body: JSON.stringify({
                        product_ids:
                            Array.from(
                                selectedIds,
                            ),
                        changes: patch,
                    }),
                },
            );

            setBulkEditOpen(false);
            setSelectedIds(new Set());
            await loadProducts();

            showToast(
                ar
                    ? `تم تعديل ${result.data.affected} عنصر.`
                    : `Updated ${result.data.affected} items.`,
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

    const products =
        response?.data ??
        [];

    const detailProductPosition = detailProduct
        ? products.findIndex((item) => item.id === detailProduct.id)
        : -1;

    const productSiblings = detailProductPosition < 0
        ? undefined
        : {
            previous: detailProductPosition > 0
                ? { onSelect: () => setDetailProduct(products[detailProductPosition - 1]) }
                : null,
            next: detailProductPosition < products.length - 1
                ? { onSelect: () => setDetailProduct(products[detailProductPosition + 1]) }
                : null,
        };

    const total =
        response?.meta.total ??
        0;

    return (
        <AppShell>
            <Head title={t('ui.products_services_acconova')} />

            <main className="mx-auto w-full max-w-[1680px] px-3 py-5 sm:px-5 sm:py-7 lg:px-8 lg:py-9">
                <section className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_290px]">
                    <div>
                        <div className="flex items-center gap-2">
                            <span className="relative flex size-2">
                                <span className="absolute inline-flex size-full motion-safe:animate-ping rounded-full bg-[var(--ac-accent)] opacity-30" />

                                <span className="relative inline-flex size-2 rounded-full bg-[var(--ac-accent)]" />
                            </span>

                            <p className="text-[9px] font-semibold uppercase tracking-[0.2em] text-[var(--ac-accent-strong)]">
                                {t('ui.business_catalog')}
                            </p>
                        </div>

                        <h1 className="mt-3 max-w-[880px] text-[2rem] font-medium leading-[0.94] tracking-[-0.055em] sm:text-[2.8rem] md:text-[3.5rem] lg:text-[4.2rem]">
                            {t('ui.sell_once_reuse_everywhere')}
                        </h1>

                        <p className="mt-4 max-w-[650px] text-[13px] leading-6 text-[var(--ac-text-soft)] sm:text-sm">
                            {t('ui.products_and_services_become_reusable_pricing_building_blocks_for_quotes_invoices_aut')}
                        </p>
                    </div>

                    <div className="flex items-center gap-3 rounded-[20px] border border-[var(--ac-line)] bg-white p-4 shadow-[var(--ac-shadow-soft)] xl:flex-col xl:items-start xl:justify-end">
                        <div className="flex size-10 items-center justify-center rounded-[14px] bg-[var(--ac-accent-soft)] text-[var(--ac-accent-strong)]">
                            <Package
                                size={17}
                            />
                        </div>

                        <div>
                            <p className="text-[9px] font-semibold uppercase tracking-[0.14em] text-[var(--ac-text-muted)]">
                                {t('ui.catalog_view')}
                            </p>

                            <p className="mt-1 text-xl font-semibold tracking-[-0.04em]">
                                {t('count.items', { count: total })}
                            </p>
                        </div>
                    </div>
                </section>

                {activeOrganization && (
                    <div className="mt-5 flex flex-wrap items-center gap-2">
                        <Link
                            href="/app/products/warranties"
                            className="inline-flex h-10 items-center gap-2 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-xs font-semibold text-[var(--ac-text-soft)] transition hover:border-[var(--ac-accent)] hover:text-[var(--ac-accent)]"
                        >
                            <ShieldCheck size={14} />
                            {ar ? 'تتبع الضمانات' : 'Warranty tracking'}
                        </Link>
                    </div>
                )}

                <section className="mt-7 overflow-visible rounded-[22px] border border-[var(--ac-line)] bg-[var(--ac-surface-soft)] shadow-[var(--ac-shadow-soft)] lg:mt-10 lg:rounded-[28px]">
                    <div className="rounded-t-[22px] border-b border-[var(--ac-line)] bg-[var(--ac-surface)] p-3 sm:p-5 lg:rounded-t-[28px] lg:p-6">
                        <div className="grid gap-2 xl:grid-cols-[minmax(260px,1fr)_auto_auto] xl:items-center">
                            <div className="relative min-w-0">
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
                                    placeholder={t('ui.search_name_sku_description_unit')}
                                    className="h-11 w-full rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-bg)] ps-10 pe-11 text-sm outline-none transition placeholder:text-[var(--ac-text-faint)] focus:border-[var(--ac-accent)] focus:bg-[var(--ac-surface)] focus:ring-4 focus:ring-[var(--ac-accent-soft)]"
                                />

                                {draftSearch && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setDraftSearch(
                                                '',
                                            );

                                            setSearch(
                                                '',
                                            );

                                            setPage(
                                                1,
                                            );
                                        }}
                                        className="absolute end-2 top-1/2 flex size-8 -translate-y-1/2 items-center justify-center rounded-[10px] text-[var(--ac-text-muted)] hover:bg-[var(--ac-surface-soft)]"
                                    >
                                        <X
                                            size={14}
                                        />
                                    </button>
                                )}
                            </div>

                            <div className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center">
                                <ProductFilterPopover
                                    value={
                                        filters
                                    }
                                    onChange={(
                                        next,
                                    ) => {
                                        setFilters(
                                            next,
                                        );

                                        setPage(
                                            1,
                                        );
                                    }}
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
                                            key: 'unit',
                                            label: ar ? 'الوحدة' : 'Unit',
                                            type: 'text',
                                            operators: ['contains', 'equals'],
                                        },
                                        {
                                            key: 'price',
                                            label: ar ? 'سعر البيع' : 'Selling price',
                                            type: 'number',
                                            operators: ['gte', 'lte', 'equals'],
                                        },
                                    ]}
                                />

                                <ListPreferencesControl
                                    columns={productColumns}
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
                                    onClick={toggleTableView}
                                    aria-pressed={tableView}
                                    className={[
                                        'inline-flex h-10 items-center justify-center gap-2 rounded-[12px] border px-3 text-[11px] font-semibold transition',
                                        tableView
                                            ? 'border-[var(--ac-accent)] bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]'
                                            : 'border-[var(--ac-line)] bg-[var(--ac-surface)] text-[var(--ac-text-soft)] hover:border-[var(--ac-line-strong)]',
                                    ].join(' ')}
                                >
                                    {tableView ? <Table size={14} /> : <List size={14} />}
                                    {tableView
                                        ? (ar ? 'جدول مضغوط' : 'Compact table')
                                        : (ar ? 'قائمة' : 'List')}
                                </button>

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

                                <SavedViews
                                    storageKey={`acconova:saved-views:products:${activeOrganization?.id ?? 'none'}`}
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

                                {allowEdit && selectedIds.size > 0 && filters.status !== 'deleted' && (
                                    <button
                                        type="button"
                                        onClick={() => setBulkEditOpen(true)}
                                        className="inline-flex h-10 items-center justify-center rounded-[12px] border border-[var(--ac-accent)] bg-[var(--ac-accent-soft)] px-3 text-[11px] font-semibold text-[var(--ac-accent)]"
                                    >
                                        {ar
                                            ? `تعديل جماعي (${selectedIds.size})`
                                            : `Bulk edit (${selectedIds.size})`}
                                    </button>
                                )}

                                <ProductDataActions
                                    filters={productFilters}
                                    canImport={allowEdit && allowCreate}
                                    onImport={() =>
                                        setImportOpen(
                                            true,
                                        )
                                    }
                                />
                            </div>

                            {allowCreate && (
                                <button
                                    type="button"
                                    onClick={
                                        create
                                    }
                                    className="flex h-11 w-full items-center justify-center gap-2 rounded-[14px] bg-[var(--ac-accent-solid)] px-5 text-sm font-semibold text-[var(--ac-accent-solid-text)] shadow-[var(--ac-shadow-soft)] transition hover:-translate-y-0.5 xl:w-auto"
                                >
                                    <Plus
                                        size={16}
                                    />

                                    {t('ui.new_item')}
                                </button>
                            )}
                        </div>

                        {(search ||
                            countProductFilters(
                                filters,
                            ) > 0 ||
                            advancedConditions.length > 0) && (
                            <div className="mt-3 flex flex-wrap items-center gap-2 text-[11px] text-[var(--ac-text-muted)]">
                                <span>
                                    {t('ui.refined_catalog_view')}
                                </span>

                                {search && (
                                    <span className="rounded-full bg-[var(--ac-bg-soft)] px-2.5 py-1 font-semibold text-[var(--ac-text-soft)]">
                                        “{search}”
                                    </span>
                                )}

                                {(countProductFilters(filters) > 0
                                    || advancedConditions.length > 0) && (
                                    <span className="rounded-full bg-[var(--ac-accent-soft)] px-2.5 py-1 font-semibold text-[var(--ac-accent)]">
                                        {ar
                                            ? `${countProductFilters(filters) + advancedConditions.length} فلتر`
                                            : `${countProductFilters(filters) + advancedConditions.length} filters`}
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
                                    value,
                                ) => (
                                    <div
                                        key={
                                            value
                                        }
                                        className="h-[160px] animate-pulse rounded-[20px] bg-white/60 lg:h-[88px] lg:rounded-none lg:border-b lg:border-[var(--ac-line)]"
                                    />
                                ),
                            )}
                        </div>
                    ) : products.length ===
                      0 ? (
                        <SmartEmptyState
                            icon={Package}
                            title={t('ui.your_catalog_is_ready_to_grow')}
                            description={t('ui.add_reusable_products_and_services_now_then_pull_them_directly_into_future_quotes_and')}
                            primary={allowCreate ? (
                                <button
                                    type="button"
                                    onClick={create}
                                    className="inline-flex h-11 items-center gap-2 rounded-[14px] bg-[var(--ac-accent-solid)] px-5 text-sm font-semibold text-[var(--ac-accent-solid-text)]"
                                >
                                    <Plus size={15} />
                                    {t('ui.new_item')}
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
                                && detailProduct
                                    ? 'grid gap-4 xl:grid-cols-[minmax(0,1fr)_360px]'
                                    : ''
                            }
                        >
                            <div className="min-w-0">
                                {tableView ? (
                                    <ProductTable
                                        products={products}
                                        selectedIds={selectedIds}
                                        selectable={allowArchive}
                                        onSelectionChange={(product, selected) => setSelectedIds((current) => {
                                            const next = new Set(current);
                                            if (selected) next.add(product.id); else next.delete(product.id);
                                            return next;
                                        })}
                                        canEdit={allowEdit}
                                        canArchive={allowArchive}
                                        onView={openDetail}
                                        onEdit={edit}
                                        onArchive={(value) => setPendingAction({ kind: 'archive', product: value })}
                                        onRestore={(value) => setPendingAction({ kind: 'restore', product: value })}
                                        onInlineUpdate={inlineUpdateProduct}
                                        onStockChange={inlineAdjustStock}
                                        sort={filters.sort}
                                        onSort={(next) => {
                                            setFilters((current) => ({ ...current, sort: next }));
                                            setPage(1);
                                        }}
                                        search={search}
                                        onSearch={(value) => {
                                            setDraftSearch(value);
                                            setSearch(value);
                                            setPage(1);
                                        }}
                                    />
                                ) : products.map(
                                    (
                                        product,
                                    ) => (
                                        <ProductListItem
                                            key={
                                                product.id
                                            }
                                            product={product}
                                            selected={selectedIds.has(product.id)}
                                            selectable={allowArchive}
                                            onSelectionChange={(selected) => setSelectedIds((current) => {
                                                const next = new Set(current);
                                                if (selected) next.add(product.id); else next.delete(product.id);
                                                return next;
                                            })}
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
                                                inlineUpdateProduct
                                            }
                                            onView={
                                                openDetail
                                            }
                                            onEdit={
                                                edit
                                            }
                                            onArchive={(
                                                value,
                                            ) =>
                                                setPendingAction({
                                                    kind: 'archive',
                                                    product:
                                                        value,
                                                })
                                            }
                                            onRestore={(
                                                value,
                                            ) =>
                                                setPendingAction({
                                                    kind: 'restore',
                                                    product:
                                                        value,
                                                })
                                            }
                                        />
                                    ),
                                )}
                            </div>

                            {splitView
                            && detailProduct && (
                                <ProductSplitPreview
                                    product={
                                        detailProduct
                                    }
                                    ar={
                                        ar
                                    }
                                    canEdit={
                                        allowEdit
                                    }
                                    onOpenFull={() =>
                                        setDetailDrawerOpen(
                                            true,
                                        )
                                    }
                                    onEdit={() =>
                                        edit(
                                            detailProduct,
                                        )
                                    }
                                    onClose={() =>
                                        setDetailProduct(
                                            null,
                                        )
                                    }
                                />
                            )}
                        </div>
                    )}

                    <DataPagination
                        page={
                            response?.meta
                                .current_page ??
                            1
                        }
                        lastPage={
                            response?.meta
                                .last_page ??
                            1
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
                        onPerPageChange={(
                            value,
                        ) => {
                            setPerPage(
                                value,
                            );

                            setPage(
                                1,
                            );
                        }}
                    />
                </section>

                <ProductEditorDrawer
                    open={
                        editorOpen
                    }
                    product={
                        editingProduct
                    }
                    copyFrom={
                        copyingProduct
                    }
                    onClose={() => {
                        setEditorOpen(
                            false,
                        );

                        setEditingProduct(
                            null,
                        );
                        setCopyingProduct(
                            null,
                        );
                    }}
                    onSaved={(
                        saved,
                        keptOpen,
                    ) => {
                        showToast(
                            editingProduct
                                ? t('ui.catalog_item_updated')
                                : copyingProduct
                                    ? (
                                        ar
                                            ? 'تم إنشاء نسخة جديدة من العنصر.'
                                            : 'A new copy of the item was created.'
                                    )
                                    : t('ui.catalog_item_created'),
                        );

                        if (! keptOpen) {
                            setDetailProduct(
                                saved,
                            );
                            setDetailDrawerOpen(
                                ! splitView,
                            );
                        }

                        void loadProducts();
                    }}
                />

                <ProductDetailDrawer
                    siblings={productSiblings}
                    open={
                        detailDrawerOpen
                        && detailProduct !==
                            null
                    }
                    product={
                        detailProduct
                    }
                    canEdit={
                        allowEdit
                    }
                    canCreate={
                        allowCreate
                    }
                    canArchive={
                        allowArchive
                    }
                    onClose={() => {
                        setDetailDrawerOpen(
                            false,
                        );

                        if (! splitView) {
                            setDetailProduct(
                                null,
                            );
                        }
                    }}
                    onEdit={
                        edit
                    }
                    onCopy={
                        copy
                    }
                    onArchive={(
                        value,
                    ) =>
                        setPendingAction({
                            kind: 'archive',
                            product:
                                value,
                        })
                    }
                    onRestore={(
                        value,
                    ) =>
                        setPendingAction({
                            kind: 'restore',
                            product:
                                value,
                        })
                    }
                />

                <BulkEditDialog
                    open={bulkEditOpen}
                    title={
                        ar
                            ? 'تعديل المنتجات المحددة'
                            : 'Edit selected products'
                    }
                    description={
                        ar
                            ? 'اكتب فقط الحقول التي تريد تغييرها؛ الباقي سيبقى كما هو.'
                            : 'Fill only the fields you want to change; everything else stays untouched.'
                    }
                    fields={[
                        {
                            key: 'unit',
                            label: ar ? 'الوحدة' : 'Unit',
                        },
                        {
                            key: 'unit_price',
                            label: ar ? 'سعر البيع' : 'Selling price',
                            type: 'number',
                        },
                        {
                            key: 'tax_rate',
                            label: ar ? 'نسبة الضريبة %' : 'Tax rate %',
                            type: 'number',
                        },
                    ]}
                    busy={actionBusy}
                    ar={ar}
                    onClose={() => setBulkEditOpen(false)}
                    onApply={applyBulkEdit}
                />

                <ProductImportDialog open={importOpen} onClose={() => setImportOpen(false)} onImported={(result) => {
                    showToast(t('import.complete', result)); setPage(1); void loadProducts();
                }} />
                <BulkActionBar selectedCount={selectedIds.size} action={filters.status === 'deleted' ? 'restore' : 'archive'} allPageSelected={products.length > 0 && products.every((item) => selectedIds.has(item.id))}
                    onTogglePage={() => setSelectedIds(products.every((item) => selectedIds.has(item.id)) ? new Set() : new Set(products.map((item) => item.id)))}
                    onClear={() => setSelectedIds(new Set())}
                    onAction={() => setPendingBulk({ action: filters.status === 'deleted' ? 'restore' : 'archive', ids: [...selectedIds] })} />
                <ConfirmDialog open={pendingBulk !== null} title={t(pendingBulk?.action === 'restore' ? 'products.bulkRestore' : 'products.bulkArchive')}
                    description={t('products.bulkDescription', { count: pendingBulk?.ids.length ?? 0 })} confirmLabel={t(pendingBulk?.action === 'restore' ? 'ui.restore_selected' : 'ui.archive_selected')}
                    tone={pendingBulk?.action === 'restore' ? 'positive' : 'warning'} busy={actionBusy} onCancel={() => setPendingBulk(null)} onConfirm={() => void confirmBulkAction()} />
                <ConfirmDialog
                    open={
                        pendingAction !==
                        null
                    }
                    title={
                        pendingAction?.kind ===
                        'restore'
                            ? t('ui.restore_this_catalog_item')
                            : t('ui.archive_this_catalog_item')
                    }
                    description={
                        pendingAction?.kind ===
                        'restore'
                            ? t('ui.it_will_become_available_for_new_quotes_and_invoices_again')
                            : t('ui.historical_documents_remain_intact_but_this_item_will_no_longer_be_available_for_new_')
                    }
                    confirmLabel={
                        pendingAction?.kind ===
                        'restore'
                            ? t('ui.restore')
                            : t('ui.archive')
                    }
                    tone={
                        pendingAction?.kind ===
                        'restore'
                            ? 'positive'
                            : 'warning'
                    }
                    onCancel={() =>
                        setPendingAction(
                            null,
                        )
                    }
                    onConfirm={() =>
                        void confirmAction()
                    }
                />
            </main>
        </AppShell>
    );
}