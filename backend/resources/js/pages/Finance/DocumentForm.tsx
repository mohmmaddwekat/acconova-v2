import { confirmBeforeNavigationOrDraftRestore, requestConfirmation } from '@/lib/confirmation';
import { SearchableSelect } from '@/components/data/SearchableSelect';
import { MarketplaceInline } from '@/components/marketplace/MarketplaceSlot';
import { KeepOpenToggle, SavedNote, useKeepOpenPreference } from '@/components/data/KeepOpenToggle';
import { apiRequest } from '@/lib/http';
import { useLiveSoftRefresh } from '@/lib/live';
import { ModalPortal } from '@/components/feedback/ModalPortal';
import { quickCreateParty } from '@/lib/quickParty';
import {
    useGlobalSave,
    useUnsavedChanges,
} from '@/lib/editorSafety';
import {
    clearLocalDraft,
    readLocalDraft,
    useLocalDraft,
} from '@/lib/localDraft';
import { Link } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Building2,
    Check,
    ChevronDown,
    FileText,
    History,
    Banknote,
    Package,
    Plus,
    Save,
    Send,
    Trash2,
    Truck,
} from 'lucide-react';
import {
    useEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import { PaymentDialog } from './PaymentDialog';
import {
    FPanel,
    FinanceHeader,
    Money,
    apiErrorText,
    financeButton,
    financeInput,
    financePrimary,
    todayValue,
} from './shared';
import type {
    DocumentDetail,
    DocumentLine,
    DocumentRow,
    FinanceLookups,
    TaxPartySnapshot,
} from './types';
import { Select } from '@/components/ui/Select';

type EditableLine = DocumentLine & {
    client_id: string;
};

type PriceReference = {
    source: 'party_override' | 'party_history' | 'catalog';
    unit_price: string;
    document_number: string | null;
    issue_date: string | null;
};

function emptyLine(
    warehouseId: number | null,
): EditableLine {
    return {
        client_id:
            String(Date.now()) +
            '-' +
            String(Math.random()),
        product_id: null,
        warehouse_id: warehouseId,
        tax_rule_id: null,
        description: '',
        unit: '',
        quantity: '1',
        unit_price: '0',
        price_status: 'final',
        discount_percent: '0',
        discount_type: 'fixed',
        discount_value: '0',
        tax_rate: '0',
        affects_inventory: false,
    };
}

function blankTaxSnapshot(): TaxPartySnapshot {
    return {
        name: '',
        tax_number: '',
        registration_number: '',
        address: '',
        city: '',
        region: '',
        country: '',
        phone: '',
        email: '',
        website: '',
    };
}

function organizationTaxSnapshot(
    lookups: FinanceLookups,
): TaxPartySnapshot {
    const organization =
        lookups.settings.organization;

    return {
        name:
            organization.legal_name
            || organization.trade_name
            || organization.name,
        tax_number:
            organization.vat_number
            || '',
        registration_number:
            organization.commercial_registration
            || '',
        address:
            organization.address
            || '',
        city:
            organization.city
            || '',
        region: '',
        country:
            organization.country
            || '',
        phone:
            organization.phone
            || '',
        email:
            organization.support_email
            || '',
        website:
            organization.website
            || '',
    };
}

function partyTaxSnapshot(
    party:
        | FinanceLookups['parties'][number]
        | null
        | undefined,
): TaxPartySnapshot {
    if (! party) {
        return blankTaxSnapshot();
    }

    return {
        name:
            party.name
            || '',
        tax_number:
            party.tax_number
            || '',
        registration_number: '',
        address:
            [
                party.address_line_1,
                party.address_line_2,
            ]
                .filter(Boolean)
                .join(', '),
        city:
            party.city
            || '',
        region:
            party.region_code
            || '',
        country:
            party.country_code
            || '',
        phone:
            party.phone
            || '',
        email:
            party.email
            || '',
        website: '',
    };
}


function TaxSnapshotEditor({
    title,
    value,
    onChange,
    ar,
}: {
    title: string;
    value: TaxPartySnapshot;
    onChange: (
        value: TaxPartySnapshot,
    ) => void;
    ar: boolean;
}) {
    const text = (
        arabic: string,
        english: string,
    ): string => ar ? arabic : english;

    const update = (
        key: keyof TaxPartySnapshot,
        next: string,
    ): void => {
        onChange({
            ...value,
            [key]: next,
        });
    };

    return (
        <div className="rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-bg)] p-4">
            <h3 className="text-xs font-bold text-[var(--ac-text)]">
                {title}
            </h3>

            <div className="mt-4 grid gap-3 md:grid-cols-2">
                <label className="text-[10px] font-semibold text-[var(--ac-text-soft)] md:col-span-2">
                    {text(
                        'الاسم القانوني / اسم الجهة',
                        'Legal / entity name',
                    )}
                    <input
                        className={
                            financeInput
                            + ' mt-2'
                        }
                        value={value.name}
                        onChange={event =>
                            update(
                                'name',
                                event.target.value,
                            )
                        }
                    />
                </label>

                <label className="text-[10px] font-semibold text-[var(--ac-text-soft)]">
                    {text(
                        'الرقم الضريبي',
                        'Tax / VAT number',
                    )}
                    <input
                        className={
                            financeInput
                            + ' mt-2'
                        }
                        value={value.tax_number}
                        onChange={event =>
                            update(
                                'tax_number',
                                event.target.value,
                            )
                        }
                    />
                </label>

                <label className="text-[10px] font-semibold text-[var(--ac-text-soft)]">
                    {text(
                        'رقم التسجيل',
                        'Registration number',
                    )}
                    <input
                        className={
                            financeInput
                            + ' mt-2'
                        }
                        value={value.registration_number}
                        onChange={event =>
                            update(
                                'registration_number',
                                event.target.value,
                            )
                        }
                    />
                </label>

                <label className="text-[10px] font-semibold text-[var(--ac-text-soft)] md:col-span-2">
                    {text(
                        'العنوان',
                        'Address',
                    )}
                    <input
                        className={
                            financeInput
                            + ' mt-2'
                        }
                        value={value.address}
                        onChange={event =>
                            update(
                                'address',
                                event.target.value,
                            )
                        }
                    />
                </label>

                <label className="text-[10px] font-semibold text-[var(--ac-text-soft)]">
                    {text(
                        'المدينة',
                        'City',
                    )}
                    <input
                        className={
                            financeInput
                            + ' mt-2'
                        }
                        value={value.city}
                        onChange={event =>
                            update(
                                'city',
                                event.target.value,
                            )
                        }
                    />
                </label>

                <label className="text-[10px] font-semibold text-[var(--ac-text-soft)]">
                    {text(
                        'المحافظة / المنطقة',
                        'State / region',
                    )}
                    <input
                        className={
                            financeInput
                            + ' mt-2'
                        }
                        value={value.region}
                        onChange={event =>
                            update(
                                'region',
                                event.target.value,
                            )
                        }
                    />
                </label>

                <label className="text-[10px] font-semibold text-[var(--ac-text-soft)]">
                    {text(
                        'الدولة',
                        'Country',
                    )}
                    <input
                        className={
                            financeInput
                            + ' mt-2'
                        }
                        value={value.country}
                        onChange={event =>
                            update(
                                'country',
                                event.target.value,
                            )
                        }
                    />
                </label>

                <label className="text-[10px] font-semibold text-[var(--ac-text-soft)]">
                    {text(
                        'الهاتف',
                        'Phone',
                    )}
                    <input
                        className={
                            financeInput
                            + ' mt-2'
                        }
                        value={value.phone}
                        onChange={event =>
                            update(
                                'phone',
                                event.target.value,
                            )
                        }
                    />
                </label>

                <label className="text-[10px] font-semibold text-[var(--ac-text-soft)]">
                    {text(
                        'البريد الإلكتروني',
                        'Email',
                    )}
                    <input
                        type="email"
                        className={
                            financeInput
                            + ' mt-2'
                        }
                        value={value.email}
                        onChange={event =>
                            update(
                                'email',
                                event.target.value,
                            )
                        }
                    />
                </label>

                <label className="text-[10px] font-semibold text-[var(--ac-text-soft)]">
                    {text(
                        'الموقع الإلكتروني',
                        'Website',
                    )}
                    <input
                        className={
                            financeInput
                            + ' mt-2'
                        }
                        value={value.website}
                        onChange={event =>
                            update(
                                'website',
                                event.target.value,
                            )
                        }
                    />
                </label>
            </div>
        </div>
    );
}

/** A one-time note left by the previous save, so a kept-open form can confirm it. */
function takeSavedNote(kind: string): string | null {
    try {
        const key = 'acconova:invoice-saved:' + kind;
        const value = sessionStorage.getItem(key);
        sessionStorage.removeItem(key);

        return value;
    } catch {
        return null;
    }
}

export function DocumentForm({
    kind,
    lookups,
    ar,
    initial,
    onSaved,
    onDeleted,
}: {
    onSaved?: (document: DocumentDetail) => void;
    onDeleted?: () => void;
    kind: 'sale_invoice' | 'purchase_invoice';
    lookups: FinanceLookups;
    ar: boolean;
    initial?: DocumentDetail | null;
}) {
    const text = (
        arabic: string,
        english: string,
    ): string => ar ? arabic : english;

    const sales =
        kind ===
        'sale_invoice';

    const initialPartyRecord =
        initial?.party?.id
            ? (
                lookups.parties.find(
                    party =>
                        party.id
                        === initial.party?.id,
                )
                ?? null
            )
            : null;

    const organizationTaxDefaults =
        organizationTaxSnapshot(
            lookups,
        );

    const initialPartyTax =
        partyTaxSnapshot(
            initialPartyRecord,
        );

    const canManage =
        sales
            ? lookups.permissions.sales_manage
            : lookups.permissions.purchases_manage;

    const defaultWarehouse =
        lookups.warehouses.find(
            warehouse =>
                warehouse.is_default,
        )
        ?? lookups.warehouses[0]
        ?? null;

    const issueDate =
        initial?.issue_date
        ?? todayValue();

    const [
        partyId,
        setPartyId,
    ] = useState(
        initial?.party?.id
            ? String(
                initial.party.id,
            )
            : '',
    );

    const [
        externalNumber,
        setExternalNumber,
    ] = useState(
        initial?.external_number
        ?? '',
    );

    const [
        selectedIssueDate,
        setSelectedIssueDate,
    ] = useState(
        issueDate,
    );

    const [
        dueDate,
        setDueDate,
    ] = useState(
        initial?.due_date
        ?? '',
    );

    const [
        activityType,
        setActivityType,
    ] = useState(
        initial?.activity_type
        ?? (
            'trade'
        ),
    );

    const [
        marketType,
        setMarketType,
    ] = useState(
        initial?.market_type
        ?? 'local',
    );

    const [
        warehouseId,
        setWarehouseId,
    ] = useState(
        initial?.warehouse_id
            ? String(
                initial.warehouse_id,
            )
            : '',
    );

    const [
        departmentId,
        setDepartmentId,
    ] = useState(
        initial?.department_id
            ? String(
                initial.department_id,
            )
            : '',
    );

    const [
        branchLabel,
        setBranchLabel,
    ] = useState(
        initial?.branch_label
        ?? '',
    );

    const currency =
        lookups.currency;

    const exchangeRate =
        '1';

    const [
        paymentTerms,
        setPaymentTerms,
    ] = useState(
        initial?.payment_terms
        ?? '',
    );

    const [
        shippingTotal,
        setShippingTotal,
    ] = useState(
        initial?.shipping_total
        ?? '0',
    );

    const [docDiscountType, setDocDiscountType] = useState<'percent' | 'fixed'>(
        initial?.document_discount_type ?? 'fixed',
    );
    const [docDiscountValue, setDocDiscountValue] = useState(
        Number(initial?.document_discount_value) > 0
            ? String(Number(initial?.document_discount_value))
            : '0',
    );

    const enabledPayMethods = lookups.settings.payment_methods.length
        ? lookups.settings.payment_methods
        : ['bank_transfer'];
    const payMethodChoices = ([
        ['cash', text('نقدي', 'Cash')],
        ['bank_transfer', text('تحويل بنكي', 'Bank transfer')],
        ['card', text('بطاقة', 'Card')],
        ['electronic_wallet', text('محفظة إلكترونية', 'E-wallet')],
    ] as Array<[string, string]>).filter(([value]) => enabledPayMethods.includes(value));
    const primaryBank = lookups.settings.bank_accounts.find(account => account.is_primary)
        ?? lookups.settings.bank_accounts[0]
        ?? null;
    const [payOn, setPayOn] = useState(false);
    const [payMode, setPayMode] = useState<'invoice' | 'all' | 'custom'>('invoice');
    const [collapsedLines, setCollapsedLines] = useState<Set<string>>(() => new Set());

    function toggleLine(clientId: string): void {
        setCollapsedLines(current => {
            const next = new Set(current);

            if (next.has(clientId)) {
                next.delete(clientId);
            } else {
                next.add(clientId);
            }

            return next;
        });
    }
    const [payAmount, setPayAmount] = useState('');
    const [payMethod, setPayMethod] = useState(payMethodChoices[0]?.[0] ?? 'cash');
    const [payRef, setPayRef] = useState('');
    const [endorsedId, setEndorsedId] = useState('');
    const [payCheckNo, setPayCheckNo] = useState('');
    const [payCheckDue, setPayCheckDue] = useState('');
    const [payCheckBank, setPayCheckBank] = useState('');
    /* More payments on the same invoice: a second cash amount, a transfer or more checks. */
    const [payExtra, setPayExtra] = useState<Array<{
        key: number;
        method: string;
        amount: string;
        endorsedId: string;
        checkNo: string;
        checkBank: string;
        checkDue: string;
    }>>([]);
    const [chequesOnHand, setChequesOnHand] = useState<Array<{
        id: number;
        number: string;
        amount: string;
        currency: string;
        check_number: string | null;
        check_bank: string | null;
        check_due_date: string | null;
        party_name: string | null;
    }>>([]);
    const [oldInvoices, setOldInvoices] = useState<DocumentRow[]>([]);
    const [skippedInvoices, setSkippedInvoices] = useState<number[]>([]);

    const [
        notes,
        setNotes,
    ] = useState(
        initial?.notes
        ?? '',
    );

    const [
        internalNotes,
        setInternalNotes,
    ] = useState(
        initial?.internal_notes
        ?? '',
    );

    const [
        sellerTax,
        setSellerTax,
    ] = useState<TaxPartySnapshot>(
        initial?.seller_tax_snapshot
        ?? (
            sales
                ? organizationTaxDefaults
                : initialPartyTax
        ),
    );

    const [
        buyerTax,
        setBuyerTax,
    ] = useState<TaxPartySnapshot>(
        initial?.buyer_tax_snapshot
        ?? (
            sales
                ? initialPartyTax
                : organizationTaxDefaults
        ),
    );

    const [
        lines,
        setLines,
    ] = useState<EditableLine[]>(
        initial?.lines.length
            ? initial.lines.map(
                (
                    line,
                    index,
                ) => ({
                    ...line,
                    discount_type:
                        line.discount_type
                        ?? 'percent',
                    discount_value:
                        line.discount_value
                        ?? line.discount_percent
                        ?? '0',
                    client_id:
                        'existing-'
                        + String(
                            line.id
                            ?? index,
                        ),
                }),
            )
            : [
                emptyLine(
                    defaultWarehouse?.id
                    ?? null,
                ),
            ],
    );

    const [
        priceReferences,
        setPriceReferences,
    ] = useState<Record<string, PriceReference>>({});

    const [
        busy,
        setBusy,
    ] = useState(
        false,
    );

    const [keepOpen, setKeepOpen] = useKeepOpenPreference('invoice-' + kind);
    const [savedNote] = useState<string | null>(() => takeSavedNote(kind));
    const [paymentOpen, setPaymentOpen] = useState(false);
    const afterPayment = useRef<(() => void) | null>(null);
    const savedDraftId = useRef<number | null>(null);

    const [
        error,
        setError,
    ] = useState(
        '',
    );

    const [
        acknowledgeWarnings,
        setAcknowledgeWarnings,
    ] = useState(
        false,
    );

    // The price and credit warnings are shown in a window when the invoice is issued, not under the lines.
    const [warningsDialog, setWarningsDialog] = useState<{ thenPay: boolean } | null>(null);

    const [
        serverWarnings,
        setServerWarnings,
    ] = useState<string[]>([]);

    const localDraftKey =
        'acconova:draft:finance:'
        + kind
        + ':'
        + String(
            initial?.id
            ?? 'new',
        );

    const draftState = {
        partyId,
        externalNumber,
        selectedIssueDate,
        dueDate,
        activityType,
        marketType,
        warehouseId,
        departmentId,
        branchLabel,
        paymentTerms,
        shippingTotal,
        notes,
        internalNotes,
        sellerTax,
        buyerTax,
        lines,
    };

    const initialDraftRef =
        useRef(
            JSON.stringify(
                draftState,
            ),
        );
    const reviewStateSignature =
        JSON.stringify({
            partyId,
            externalNumber,
            selectedIssueDate,
            dueDate,
            shippingTotal,
            lines,
        });

    const previousReviewSignature =
        useRef(
            reviewStateSignature,
        );

    useEffect(
        () => {
            if (
                previousReviewSignature.current
                === reviewStateSignature
            ) {
                return;
            }

            previousReviewSignature.current =
                reviewStateSignature;

            setAcknowledgeWarnings(
                false,
            );
            setServerWarnings(
                [],
            );
        },
        [
            reviewStateSignature,
        ],
    );


    const dirty =
        JSON.stringify(
            draftState,
        ) !==
            initialDraftRef.current;

    useUnsavedChanges(
        dirty && ! busy,
        ar,
    );

    useGlobalSave(
        () => {
            if (
                ! busy
                && canManage
            ) {
                void save(
                    false,
                );
            }
        },
        canManage,
    );

    useLocalDraft(
        localDraftKey,
        draftState,
        canManage
        && ! busy,
        900,
    );

    useEffect(() => {
        if (
            initial
            || typeof window === 'undefined'
        ) {
            return;
        }

        let cancelled =
            false;

        const applyDraft = (
            draft: typeof draftState,
        ): void => {
            setPartyId(
                draft.partyId
                ?? '',
            );
            setExternalNumber(
                draft.externalNumber
                ?? '',
            );
            setSelectedIssueDate(
                draft.selectedIssueDate
                || todayValue(),
            );
            setDueDate(
                draft.dueDate
                ?? '',
            );
            setActivityType(
                draft.activityType
                || 'trade',
            );
            setMarketType(
                draft.marketType
                || 'local',
            );
            setWarehouseId(
                draft.warehouseId
                ?? '',
            );
            setDepartmentId(
                draft.departmentId
                ?? '',
            );
            setBranchLabel(
                draft.branchLabel
                ?? '',
            );
            setPaymentTerms(
                draft.paymentTerms
                ?? '',
            );
            setShippingTotal(
                draft.shippingTotal
                ?? '0',
            );
            setNotes(
                draft.notes
                ?? '',
            );
            setInternalNotes(
                draft.internalNotes
                ?? '',
            );
            setSellerTax(
                draft.sellerTax
                ?? (
                    sales
                        ? organizationTaxDefaults
                        : blankTaxSnapshot()
                ),
            );
            setBuyerTax(
                draft.buyerTax
                ?? (
                    sales
                        ? blankTaxSnapshot()
                        : organizationTaxDefaults
                ),
            );
            setLines(
                draft.lines?.length
                    ? draft.lines
                    : [
                        emptyLine(
                            defaultWarehouse?.id
                            ?? null,
                        ),
                    ],
            );
        };

        const params =
            new URLSearchParams(
                window.location.search,
            );

        const requestedPartyId =
            params.get(
                'party_id',
            );

        if (
            requestedPartyId
            && lookups.parties.some(
                party =>
                    String(party.id)
                    === requestedPartyId
                    && party.roles.includes(
                        sales
                            ? 'customer'
                            : 'supplier',
                    ),
            )
        ) {
            setPartyId(
                requestedPartyId,
            );
        }

        const requestedDate = params.get('issue_date');

        if (
            requestedDate
            && /^\d{4}-\d{2}-\d{2}$/.test(requestedDate)
            && requestedDate <= todayValue()
        ) {
            setSelectedIssueDate(requestedDate);
        }

        const copyFrom =
            Number(
                params.get(
                    'copy_from',
                )
                ?? 0,
            );

        if (
            Number.isInteger(
                copyFrom,
            )
            && copyFrom > 0
        ) {
            void apiRequest<{
                data:
                    DocumentDetail;
            }>(
                '/api/finance/documents/'
                + String(
                    copyFrom,
                ),
            )
                .then(
                    response => {
                        if (
                            cancelled
                            || response
                                .data
                                .kind !==
                                kind
                        ) {
                            return;
                        }

                        const source =
                            response.data;

                        const date =
                            todayValue();

                        applyDraft({
                            partyId:
                                source.party?.id
                                    ? String(
                                        source.party.id,
                                    )
                                    : '',
                            externalNumber:
                                '',
                            selectedIssueDate:
                                date,
                            dueDate:
                                '',
                            activityType:
                                source.activity_type
                                ?? 'trade',
                            marketType:
                                source.market_type
                                ?? 'local',
                            warehouseId:
                                source.warehouse_id
                                    ? String(
                                        source.warehouse_id,
                                    )
                                    : '',
                            departmentId:
                                source.department_id
                                    ? String(
                                        source.department_id,
                                    )
                                    : '',
                            branchLabel:
                                source.branch_label
                                ?? '',
                            paymentTerms:
                                source.payment_terms
                                ?? '',
                            shippingTotal:
                                source.shipping_total
                                ?? '0',
                            notes:
                                source.notes
                                ?? '',
                            internalNotes:
                                source.internal_notes
                                ?? '',
                            sellerTax:
                                source.seller_tax_snapshot
                                ?? (
                                    sales
                                        ? organizationTaxDefaults
                                        : partyTaxSnapshot(
                                            lookups.parties.find(
                                                item =>
                                                    item.id
                                                    === source.party?.id,
                                            ),
                                        )
                                ),
                            buyerTax:
                                source.buyer_tax_snapshot
                                ?? (
                                    sales
                                        ? partyTaxSnapshot(
                                            lookups.parties.find(
                                                item =>
                                                    item.id
                                                    === source.party?.id,
                                            ),
                                        )
                                        : organizationTaxDefaults
                                ),
                            lines:
                                source.lines.map(
                                    (
                                        line,
                                        index,
                                    ) => ({
                                        ...line,
                                        id:
                                            undefined,
                                        client_id:
                                            'copy-'
                                            + String(
                                                index,
                                            )
                                            + '-'
                                            + String(
                                                Date.now(),
                                            ),
                                    }),
                                ),
                        });

                        params.delete(
                            'copy_from',
                        );

                        window.history
                            .replaceState(
                                {},
                                '',
                                window.location.pathname
                                + (
                                    params.toString()
                                        ? '?'
                                            + params.toString()
                                        : ''
                                ),
                            );
                    },
                )
                .catch(
                    () =>
                        setError(
                            text(
                                'تعذر نسخ الفاتورة المطلوبة.',
                                'The invoice could not be copied.',
                            ),
                        ),
                );

            return () => {
                cancelled =
                    true;
            };
        }

        if (requestedPartyId) {
            return () => {
                cancelled =
                    true;
            };
        }

        const stored =
            readLocalDraft<
                typeof draftState
            >(
                localDraftKey,
            );

        const meaningful =
            stored
            && (
                stored.value
                    .partyId
                || stored.value
                    .externalNumber
                || stored.value
                    .notes
                || stored.value
                    .lines
                    ?.some(
                        line =>
                            Boolean(
                                line.product_id
                                || line.description
                                    ?.trim(),
                            ),
                    )
            );

        if (
            meaningful
            && confirmBeforeNavigationOrDraftRestore(
                text(
                    'وجدت مسودة محفوظة تلقائياً لهذه الفاتورة. هل تريد استعادتها؟',
                    'An autosaved invoice draft was found. Restore it?',
                ),
            )
        ) {
            applyDraft(
                stored.value,
            );
        }

        return () => {
            cancelled =
                true;
        };
    }, [
        initial?.id,
        kind,
        localDraftKey,
    ]);

    // A party added from the picker is usable at once, before the next refresh of the lists brings it in.
    const [addedParties, setAddedParties] = useState<Array<{ id: number; name: string; roles: string[] }>>([]);

    const availableParties = [
        ...lookups.parties.filter(
            party =>
                party.roles.includes(
                    sales
                        ? 'customer'
                        : 'supplier',
                ),
        ),
        ...addedParties.filter(
            party => party.roles.includes(sales ? 'customer' : 'supplier')
                && ! lookups.parties.some(known => known.id === party.id && known.roles.includes(sales ? 'customer' : 'supplier')),
        ),
    ] as typeof lookups.parties;

    const availableTaxRules =
        lookups.tax_rules.filter(
            rule =>
                rule.applies_to ===
                    'both'
                || rule.applies_to ===
                    (
                        sales
                            ? 'sales'
                            : 'purchases'
                    ),
        );

    const selectedParty =
        availableParties.find(
            party =>
                String(
                    party.id,
                ) ===
                partyId,
        )
        ?? null;

    function changeLine(
        clientId: string,
        patch: Partial<EditableLine>,
    ): void {
        /*
         * A price change invalidates any previous warning acknowledgement.
         * Users must review the final value they are actually issuing.
         */
        if (Object.prototype.hasOwnProperty.call(patch, 'unit_price')) {
            setAcknowledgeWarnings(false);
        }

        setLines(
            current =>
                current.map(
                    line =>
                        line.client_id ===
                        clientId
                            ? {
                                ...line,
                                ...patch,
                            }
                            : line,
                ),
        );
    }

    function catalogPrice(
        product: FinanceLookups['products'][number],
    ): string {
        if (sales) {
            return product.unit_price
                ?? '0';
        }

        return product.cost_price
            ?? '0';
    }

    function applyResolvedPrice(
        clientId: string,
        productId: number,
        price: string,
    ): void {
        setLines(
            current =>
                current.map(
                    item =>
                        item.client_id === clientId
                        && item.product_id === productId
                            ? {
                                ...item,
                                unit_price: price,
                            }
                            : item,
                ),
        );
    }

    async function loadPartyPrice(
        clientId: string,
        productId: number,
        selectedPartyId = partyId,
    ): Promise<void> {
        const product =
            lookups.products.find(
                item =>
                    item.id ===
                    productId,
            );

        if (! product) {
            return;
        }

        if (! selectedPartyId) {
            const unitPrice =
                catalogPrice(
                    product,
                );

            applyResolvedPrice(
                clientId,
                productId,
                unitPrice,
            );

            setPriceReferences(
                current => ({
                    ...current,
                    [clientId]: {
                        source: 'catalog',
                        unit_price: unitPrice,
                        document_number: null,
                        issue_date: null,
                    },
                }),
            );

            return;
        }

        try {
            const result =
                await apiRequest<PriceReference>(
                    '/api/finance/reference-price?party_id='
                    + encodeURIComponent(
                        selectedPartyId,
                    )
                    + '&product_id='
                    + String(
                        productId,
                    )
                    + '&kind='
                    + kind,
                );

            applyResolvedPrice(
                clientId,
                productId,
                result.unit_price,
            );

            setPriceReferences(
                current => ({
                    ...current,
                    [clientId]:
                        result,
                }),
            );
        } catch {
            const unitPrice =
                catalogPrice(
                    product,
                );

            applyResolvedPrice(
                clientId,
                productId,
                unitPrice,
            );

            setPriceReferences(
                current => ({
                    ...current,
                    [clientId]: {
                        source: 'catalog',
                        unit_price: unitPrice,
                        document_number: null,
                        issue_date: null,
                    },
                }),
            );
        }
    }

    function selectParty(
        value: string,
    ): void {
        setPartyId(
            value,
        );

        const party =
            availableParties.find(
                item =>
                    String(item.id)
                    === value,
            )
            ?? null;

        if (sales) {
            setBuyerTax(
                partyTaxSnapshot(
                    party,
                ),
            );
        } else {
            setSellerTax(
                partyTaxSnapshot(
                    party,
                ),
            );
        }

        setPriceReferences(
            {},
        );

        lines.forEach(
            line => {
                if (
                    line.product_id
                ) {
                    void loadPartyPrice(
                        line.client_id,
                        line.product_id,
                        value,
                    );
                }
            },
        );
    }

    function selectProduct(
        line: EditableLine,
        value: string,
    ): void {
        if (! value) {
            changeLine(
                line.client_id,
                {
                    product_id:
                        null,
                    description:
                        '',
                    unit:
                        '',
                    unit_price:
                        '0',
                    tax_rate:
                        '0',
                    tax_rule_id:
                        null,
                    affects_inventory:
                        false,
                    price_status:
                        'final',
                },
            );

            return;
        }

        const numericValue =
            Number(
                value,
            );

        if (
            lines.some(
                item =>
                    item.client_id !==
                        line.client_id
                    && item.product_id ===
                        numericValue,
            )
        ) {
            setError(
                text(
                    'هذا المنتج مضاف بالفعل في الفاتورة. عدّل الكمية في البند الموجود بدلاً من تكراره.',
                    'This product is already on the invoice. Update the existing line quantity instead of adding it twice.',
                ),
            );

            return;
        }

        const product =
            lookups.products.find(
                item =>
                    item.id ===
                    numericValue,
            );

        if (! product) {
            return;
        }

        changeLine(
            line.client_id,
            {
                product_id:
                    product.id,
                description:
                    product.name,
                unit:
                    product.unit
                    ?? '',
                unit_price:
                    catalogPrice(
                        product,
                    ),
                tax_rate:
                    product.tax_rate
                    ?? '0',
                affects_inventory:
                    product.track_inventory,
                warehouse_id:
                    product.track_inventory
                        ? (
                            line.warehouse_id
                            ?? defaultWarehouse?.id
                            ?? null
                        )
                        : null,
            },
        );

        const immediatePrice =
            catalogPrice(
                product,
            );

        setPriceReferences(
            current => ({
                ...current,
                [line.client_id]: {
                    source: 'catalog',
                    unit_price: immediatePrice,
                    document_number: null,
                    issue_date: null,
                },
            }),
        );

        void loadPartyPrice(
            line.client_id,
            product.id,
        );
    }

    function selectTaxRule(
        line: EditableLine,
        value: string,
    ): void {
        if (! value) {
            changeLine(
                line.client_id,
                {
                    tax_rule_id:
                        null,
                },
            );

            return;
        }

        const rule =
            availableTaxRules.find(
                item =>
                    item.id ===
                    Number(
                        value,
                    ),
            );

        changeLine(
            line.client_id,
            {
                tax_rule_id:
                    rule?.id
                    ?? null,
                tax_rate:
                    rule?.rate
                    ?? line.tax_rate,
            },
        );
    }

    const calculated =
        useMemo(
            () => {
                const baseRows =
                    lines.map(
                        line => {
                            const quantity =
                                Number(
                                    line.quantity,
                                )
                                || 0;

                            const price =
                                Number(
                                    line.unit_price,
                                )
                                || 0;

                            const discountValue =
                                Number(
                                    line.discount_value
                                    ?? line.discount_percent,
                                )
                                || 0;

                            const taxRate =
                                Number(
                                    line.tax_rate,
                                )
                                || 0;

                            const subtotal =
                                quantity
                                * price;

                            const discount =
                                line.discount_type ===
                                'fixed'
                                    ? Math.min(
                                        Math.max(
                                            discountValue,
                                            0,
                                        ),
                                        subtotal,
                                    )
                                    : subtotal
                                        * (
                                            Math.min(
                                                Math.max(
                                                    discountValue,
                                                    0,
                                                ),
                                                100,
                                            )
                                            / 100
                                        );

                            const taxable =
                                Math.max(
                                    subtotal
                                    - discount,
                                    0,
                                );

                            const rule =
                                availableTaxRules.find(
                                    item =>
                                        item.id ===
                                        line.tax_rule_id,
                                );

                            const tax =
                                rule?.inclusive
                                && taxRate > 0
                                    ? taxable
                                        - (
                                            taxable
                                            / (
                                                1
                                                + (
                                                    taxRate
                                                    / 100
                                                )
                                            )
                                        )
                                    : taxable
                                        * (
                                            taxRate
                                            / 100
                                        );

                            const total =
                                rule?.inclusive
                                    ? taxable
                                    : taxable
                                        + tax;

                            return {
                                subtotal,
                                discount,
                                tax,
                                total,
                            };
                        },
                    );

                const lineNet = baseRows.reduce(
                    (sum, row) => sum + row.subtotal - row.discount,
                    0,
                );
                const docValue = Math.max(Number(docDiscountValue) || 0, 0);
                const docDiscount = lineNet > 0
                    ? Math.min(
                        docDiscountType === 'fixed'
                            ? docValue
                            : lineNet * (Math.min(docValue, 100) / 100),
                        lineNet,
                    )
                    : 0;

                const rows = baseRows.map((row, index) => {
                    if (docDiscount <= 0) {
                        return row;
                    }

                    const net = row.subtotal - row.discount;
                    const share = docDiscount * (net / lineNet);
                    const line = lines[index];
                    const rule = availableTaxRules.find(item => item.id === line.tax_rule_id);
                    const taxRate = Number(line.tax_rate) || 0;
                    const taxable = Math.max(net - share, 0);
                    const tax = rule?.inclusive && taxRate > 0
                        ? taxable - (taxable / (1 + (taxRate / 100)))
                        : taxable * (taxRate / 100);

                    return {
                        subtotal: row.subtotal,
                        discount: row.discount + share,
                        tax,
                        total: rule?.inclusive ? taxable : taxable + tax,
                    };
                });

                const subtotal =
                    rows.reduce(
                        (
                            sum,
                            row,
                        ) =>
                            sum
                            + row.subtotal,
                        0,
                    );

                const discount =
                    rows.reduce(
                        (
                            sum,
                            row,
                        ) =>
                            sum
                            + row.discount,
                        0,
                    );

                const tax =
                    rows.reduce(
                        (
                            sum,
                            row,
                        ) =>
                            sum
                            + row.tax,
                        0,
                    );

                const lineTotal =
                    rows.reduce(
                        (
                            sum,
                            row,
                        ) =>
                            sum
                            + row.total,
                        0,
                    );

                return {
                    rows,
                    subtotal,
                    discount,
                    tax,
                    total:
                        lineTotal
                        + (
                            Number(
                                shippingTotal,
                            )
                            || 0
                        ),
                };
            },
            [
                lines,
                shippingTotal,
                availableTaxRules,
                docDiscountType,
                docDiscountValue,
            ],
        );

    const payment = useMemo(() => {
        const round4 = (value: number): number => Math.round(value * 10000) / 10000;
        const total = round4(calculated.total);
        const selectedOldTotal = oldInvoices
            .filter(invoice => ! skippedInvoices.includes(invoice.id))
            .reduce((sum, invoice) => sum + (Number(invoice.balance_due) || 0), 0);
        const extrasTotal = payOn
            ? round4(payExtra.reduce((sum, part) => sum + (Number(part.amount) || 0), 0))
            : 0;
        // The first payment is what the invoice (or invoice and old ones) still needs after the extra parts.
        const raw = ! payOn
            ? 0
            : payMode === 'invoice'
                ? Math.max(round4(total - extrasTotal), 0)
                : payMode === 'all'
                    ? Math.max(round4(total + selectedOldTotal - extrasTotal), 0)
                    : round4(Number(payAmount) || 0);
        const sum = round4(raw + extrasTotal);
        const forInvoice = Math.min(sum, total);
        let left = round4(sum - forInvoice);
        const old = oldInvoices.map(invoice => {
            const skipped = skippedInvoices.includes(invoice.id);
            const applied = skipped
                ? 0
                : Math.min(left, Number(invoice.balance_due) || 0);
            left = round4(left - applied);

            return { invoice, skipped, applied };
        });

        return {
            raw,
            sum,
            extrasTotal,
            forInvoice,
            old,
            credit: Math.max(left, 0),
            oldTotal: oldInvoices.reduce(
                (sum, invoice) => sum + (Number(invoice.balance_due) || 0),
                0,
            ),
        };
    }, [
        calculated.total,
        oldInvoices,
        skippedInvoices,
        payOn,
        payMode,
        payAmount,
        payExtra,
    ]);

    useEffect(() => {
        if (! payOn || ! partyId) {
            setOldInvoices([]);

            return;
        }

        let cancelled = false;

        apiRequest<{ data: DocumentRow[] }>(
            '/api/finance/documents?'
            + new URLSearchParams({
                kind,
                open_only: '1',
                per_page: '100',
                party_id: partyId,
            }).toString(),
        )
            .then(response => {
                if (! cancelled) {
                    setOldInvoices(
                        response.data.filter(
                            row => row.currency === currency
                                && row.id !== initial?.id,
                        ),
                    );
                }
            })
            .catch(() => {
                if (! cancelled) {
                    setOldInvoices([]);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [payOn, partyId, kind, currency, initial?.id]);

    const [chequesTick, setChequesTick] = useState(0);

    useLiveSoftRefresh(() => setChequesTick(value => value + 1));

    /* Paying a supplier by a received cheque still on hand (endorsement). */
    useEffect(() => {
        if (sales || ! payOn || payMethod !== 'check') {
            return;
        }

        let cancelled = false;

        apiRequest<{ data: typeof chequesOnHand }>('/api/finance/cash-movements/cheques-on-hand')
            .then(response => {
                if (! cancelled) {
                    setChequesOnHand(response.data.filter(cheque => cheque.currency === currency));
                }
            })
            .catch(() => {
                if (! cancelled) {
                    setChequesOnHand([]);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [sales, payOn, payMethod, currency, chequesTick]);

    async function recordInlinePayment(
        issued: DocumentDetail,
    ): Promise<void> {
        const money = (value: number): string => value.toFixed(4);

        type Part = { method: string; amount: number; endorsedId: string; checkNo: string; checkBank: string; checkDue: string };

        const parts: Part[] = [
            { method: payMethod, amount: payment.raw, endorsedId, checkNo: payCheckNo, checkBank: payCheckBank, checkDue: payCheckDue },
            ...payExtra.map(part => ({
                method: part.method,
                amount: Number(part.amount) || 0,
                endorsedId: part.endorsedId,
                checkNo: part.checkNo,
                checkBank: part.checkBank,
                checkDue: part.checkDue,
            })),
        ].filter(part => part.amount > 0.00005);

        for (const part of parts) {
            if (part.method === 'check' && ! part.endorsedId && (! part.checkNo.trim() || ! part.checkDue)) {
                throw new Error(text(
                    'الدفعة بشيك: اختر شيكاً من شيكاتك أو اكتب رقم الشيك وتاريخ استحقاقه.',
                    'A check payment needs a check on hand, or the check number and due date.',
                ));
            }
        }

        // The invoice is paid first, then older invoices; each payment part takes its share in order.
        const queue = [
            { financial_document_id: issued.id, amount: payment.forInvoice },
            ...payment.old
                .filter(row => row.applied > 0.00005)
                .map(row => ({ financial_document_id: row.invoice.id, amount: row.applied })),
        ].filter(row => row.amount > 0.00005);

        for (const part of parts) {
            let remaining = part.amount;
            const allocations: Array<{ financial_document_id: number; amount: string }> = [];

            for (const item of queue) {
                if (remaining <= 0.00005) {
                    break;
                }

                if (item.amount <= 0.00005) {
                    continue;
                }

                const take = Math.min(item.amount, remaining);

                allocations.push({ financial_document_id: item.financial_document_id, amount: money(take) });
                item.amount -= take;
                remaining -= take;
            }

            const cheque = part.method === 'check' && part.endorsedId
                ? chequesOnHand.find(item => String(item.id) === part.endorsedId)
                : null;

            const movement = await apiRequest<{ data: { id: number } }>(
                '/api/finance/cash-movements',
                {
                    method: 'POST',
                    body: JSON.stringify({
                        direction: sales ? 'incoming' : 'outgoing',
                        party_id: Number(partyId),
                        category: sales ? 'customer_receipt' : 'supplier_payment',
                        amount: money(part.amount),
                        currency,
                        movement_date: selectedIssueDate,
                        method: part.method,
                        account_label:
                            part.method === 'bank_transfer' && primaryBank
                                ? [
                                    primaryBank.bank_name,
                                    primaryBank.account_name,
                                    primaryBank.iban || primaryBank.account_number,
                                ].filter(Boolean).join(' · ')
                                : null,
                        reference: payRef || null,
                        check_number: part.method === 'check' ? (cheque?.check_number ?? part.checkNo.trim()) : null,
                        check_bank: part.method === 'check' ? (cheque?.check_bank ?? (part.checkBank.trim() || null)) : null,
                        check_due_date: part.method === 'check' ? (cheque?.check_due_date ?? part.checkDue) : null,
                        check_status: part.method === 'check' ? 'pending' : null,
                        method_details: part.method === 'check' && cheque
                            ? { endorsed_movement_id: Number(part.endorsedId) }
                            : null,
                        allocations,
                    }),
                },
            );

            await apiRequest(
                '/api/finance/cash-movements/' + movement.data.id + '/post',
                {
                    method: 'POST',
                    body: JSON.stringify({ acknowledge_duplicate: false }),
                },
            );
        }
    }

    const warnings =
        useMemo(
            () =>
                lines.flatMap(
                    line => {
                        if (! line.product_id) {
                            return [];
                        }

                        const product =
                            lookups.products.find(
                                item =>
                                    item.id ===
                                    line.product_id,
                            );

                        if (! product) {
                            return [];
                        }

                        const reference =
                            priceReferences[
                                line.client_id
                            ];

                        const baseline =
                            Number(
                                reference?.unit_price
                                ?? (
                                    sales
                                        ? product.unit_price
                                        : product.cost_price
                                ),
                            );

                        const entered =
                            Number(
                                line.unit_price,
                            );

                        const lineWarnings:
                            string[] = [];

                        if (
                            baseline > 0
                            && entered > 0
                        ) {
                            const ratio =
                                entered
                                / baseline;

                            /*
                             * Three-times / one-third catches common decimal-place
                             * and extra-zero mistakes (3.5 -> 35, 120 -> 12) while
                             * still allowing normal negotiated price movement.
                             */
                            if (
                                ratio >= 3
                                || ratio <= (1 / 3)
                            ) {
                                const referenceLabel =
                                    reference?.source === 'party_override'
                                        ? text(
                                            'السعر الخاص لهذا العميل',
                                            'the customer-specific price',
                                        )
                                        : reference?.source === 'party_history'
                                            ? text(
                                                'آخر سعر لهذه الجهة',
                                                'the last price for this Party',
                                            )
                                            : text(
                                                'سعر الكتالوج',
                                                'the catalog price',
                                            );

                                lineWarnings.push(
                                    text(
                                        'السعر المدخل للبند «'
                                        + product.name
                                        + '» هو '
                                        + String(entered)
                                        + ' بينما '
                                        + referenceLabel
                                        + ' هو '
                                        + String(baseline)
                                        + '. راجع احتمال وجود صفر زائد أو فاصلة عشرية خاطئة.',
                                        'The entered price for “'
                                        + product.name
                                        + '” is '
                                        + String(entered)
                                        + ' while '
                                        + referenceLabel
                                        + ' is '
                                        + String(baseline)
                                        + '. Check for an extra zero or misplaced decimal before issuing.',
                                    ),
                                );
                            }
                        }

                        if (
                            sales
                            && entered > 0
                        ) {
                            const cost =
                                Number(
                                    product.cost_price
                                    ?? 0,
                                );
                            const quantity =
                                Math.max(
                                    Number(
                                        line.quantity,
                                    ),
                                    1,
                                );
                            const discount =
                                Number(
                                    line.discount_value
                                    ?? 0,
                                );
                            const effectiveUnitPrice =
                                line.discount_type === 'fixed'
                                    ? Math.max(
                                        entered
                                        - (
                                            discount
                                            / quantity
                                        ),
                                        0,
                                    )
                                    : entered
                                        * (
                                            1
                                            - Math.min(
                                                Math.max(
                                                    discount,
                                                    0,
                                                ),
                                                100,
                                            )
                                            / 100
                                        );

                            if (
                                cost > 0
                                && effectiveUnitPrice < cost
                            ) {
                                lineWarnings.push(
                                    text(
                                        'سعر البيع الفعلي للبند «'
                                        + product.name
                                        + '» بعد الخصم ('
                                        + effectiveUnitPrice.toFixed(2)
                                        + ') أقل من التكلفة الحالية ('
                                        + cost.toFixed(2)
                                        + ').',
                                        'The effective selling price for “'
                                        + product.name
                                        + '” after discount ('
                                        + effectiveUnitPrice.toFixed(2)
                                        + ') is below the current cost ('
                                        + cost.toFixed(2)
                                        + ').',
                                    ),
                                );
                            } else if (
                                cost > 0
                                && effectiveUnitPrice > 0
                            ) {
                                const margin =
                                    (
                                        effectiveUnitPrice
                                        - cost
                                    )
                                    / effectiveUnitPrice
                                    * 100;

                                if (
                                    margin < 10
                                ) {
                                    lineWarnings.push(
                                        text(
                                            'هامش الربح للبند «'
                                            + product.name
                                            + '» منخفض (حوالي '
                                            + margin.toFixed(1)
                                            + '%). راجع السعر والخصم قبل الإصدار.',
                                            'The margin for “'
                                            + product.name
                                            + '” is low (about '
                                            + margin.toFixed(1)
                                            + '%). Review the price and discount before issuing.',
                                        ),
                                    );
                                }
                            }
                        }

                        return lineWarnings;
                    },
                ),
            [
                lines,
                lookups.products,
                priceReferences,
                sales,
                ar,
            ],
        );

    const creditWarnings =
        useMemo(
            () => {
                if (
                    ! sales
                    || ! partyId
                ) {
                    return [] as string[];
                }

                const party =
                    lookups.parties.find(
                        item =>
                            String(item.id)
                            === partyId,
                    );

                const limit =
                    Number(
                        party?.credit_limit
                        ?? 0,
                    );
                const used =
                    Number(
                        party?.credit_used
                        ?? 0,
                    );

                if (
                    ! party
                    || limit <= 0
                ) {
                    return [] as string[];
                }

                const projected =
                    used
                    + calculated.total;

                if (
                    projected
                    <= limit
                ) {
                    return [] as string[];
                }

                return [
                    text(
                        'هذه الفاتورة سترفع رصيد العميل الائتماني المتوقع إلى '
                        + projected.toFixed(2)
                        + ' بينما الحد المسجل هو '
                        + limit.toFixed(2)
                        + '. راجع الائتمان قبل الإصدار.',
                        'This invoice would raise the customer’s projected credit exposure to '
                        + projected.toFixed(2)
                        + ' while the recorded limit is '
                        + limit.toFixed(2)
                        + '. Review credit before issuing.',
                    ),
                ];
            },
            [
                sales,
                partyId,
                lookups.parties,
                calculated.total,
                ar,
            ],
        );

    const reviewWarnings =
        Array.from(
            new Set([
                ...warnings,
                ...creditWarnings,
                ...serverWarnings,
            ]),
        );

    function payload() {
        return {
            kind,
            party_id:
                Number(
                    partyId,
                ),
            warehouse_id:
                warehouseId
                    ? Number(
                        warehouseId,
                    )
                    : null,
            department_id:
                departmentId
                    ? Number(
                        departmentId,
                    )
                    : null,
            external_number:
                externalNumber
                    || null,
            seller_tax_snapshot:
                sellerTax,
            buyer_tax_snapshot:
                buyerTax,
            issue_date:
                selectedIssueDate,
            due_date:
                dueDate
                    || null,
            activity_type:
                activityType,
            market_type:
                marketType,
            branch_label:
                branchLabel
                    || null,
            currency,
            exchange_rate:
                exchangeRate,
            shipping_total:
                shippingTotal
                    || '0',
            document_discount_type:
                docDiscountType,
            document_discount_value:
                docDiscountValue
                    || '0',
            payment_terms:
                paymentTerms
                    || null,
            notes:
                notes
                    || null,
            internal_notes:
                internalNotes
                    || null,
            lines:
                lines.map(
                    line => ({
                        product_id:
                            line.product_id,
                        warehouse_id:
                            line.warehouse_id,
                        tax_rule_id:
                            line.tax_rule_id,
                        description:
                            line.description,
                        unit:
                            line.unit,
                        quantity:
                            line.quantity,
                        unit_price:
                            line.unit_price,
                        price_status:
                            line.price_status,
                        discount_percent:
                            line.discount_type === 'percent'
                                ? line.discount_value
                                : '0',
                        discount_type:
                            line.discount_type,
                        discount_value:
                            line.discount_value,
                        tax_rate:
                            line.tax_rate,
                        affects_inventory:
                            line.affects_inventory,
                    }),
                ),
        };
    }

    const estimatedPriceCount =
        sales
            ? 0
            : lines.filter(
                line =>
                    line.price_status ===
                    'estimated',
            ).length;

    async function save(
        issue: boolean,
        thenPay = false,
        acknowledged = false,
    ): Promise<void> {
        if (
            busy
            || ! canManage
        ) {
            return;
        }

        const manualLineNames =
            lines
                .filter(
                    line =>
                        ! line.product_id
                        && line.description.trim(),
                )
                .map(
                    line =>
                        line.description
                            .trim()
                            .toLocaleLowerCase(),
                );

        if (
            new Set(
                manualLineNames,
            ).size !==
            manualLineNames.length
        ) {
            setError(
                text(
                    'يوجد بند يدوي مكرر. عدّل الكمية في البند الموجود أو غيّر الوصف بدل تكراره.',
                    'A manual line is duplicated. Update the existing line quantity or change its description instead of repeating it.',
                ),
            );

            return;
        }

        const invalidFixedDiscount =
            lines.findIndex(
                (
                    line,
                    index,
                ) =>
                    line.discount_type ===
                        'fixed'
                    && Number(
                        line.discount_value,
                    ) >
                        (
                            calculated.rows[
                                index
                            ]?.subtotal
                            ?? 0
                        ),
            );

        if (
            invalidFixedDiscount !==
            -1
        ) {
            setError(
                text(
                    'قيمة الخصم الثابت في البند '
                    + String(
                        invalidFixedDiscount
                        + 1,
                    )
                    + ' أكبر من قيمة البند قبل الخصم.',
                    'The fixed discount on line '
                    + String(
                        invalidFixedDiscount
                        + 1,
                    )
                    + ' is greater than the line subtotal.',
                ),
            );

            return;
        }

        const incompleteLine =
            lines.findIndex(
                line =>
                    (! line.product_id && ! line.description.trim())
                    || ! (Number(line.quantity) > 0)
                    || line.unit_price === ''
                    || ! Number.isFinite(Number(line.unit_price))
                    || Number(line.unit_price) < 0,
            );

        if (incompleteLine !== -1) {
            setError(
                text(
                    'البند ' + String(incompleteLine + 1) + ' غير مكتمل: اختر المنتج أو اكتب وصفاً، وأدخل كمية أكبر من صفر وسعراً صحيحاً، أو احذف البند الفارغ.',
                    'Line ' + String(incompleteLine + 1) + ' is incomplete: pick a product or enter a description, with a quantity above zero and a valid price, or remove the empty line.',
                ),
            );

            return;
        }

        if (! partyId) {
            setError(
                sales
                    ? text(
                        'اختر العميل أولاً.',
                        'Select a customer first.',
                    )
                    : text(
                        'اختر المورد أولاً.',
                        'Select a supplier first.',
                    ),
            );

            return;
        }

        if (
            issue
            && reviewWarnings.length
            && ! acknowledgeWarnings
            && ! acknowledged
        ) {
            setWarningsDialog({ thenPay });

            return;
        }

        if (
            issue
            && ! (await requestConfirmation(
                text(
                    'تأكيد الإصدار: إجمالي الفاتورة '
                    + new Intl.NumberFormat().format(calculated.total)
                    + ' '
                    + currency
                    + ' وعدد البنود '
                    + String(lines.length)
                    + (estimatedPriceCount > 0
                        ? ' ويوجد ' + String(estimatedPriceCount) + ' بند بسعر مبدئي سيحتاج تثبيتاً لاحقاً.'
                        : '')
                    + '. بعد الإصدار لن يتم تعديل السجل بصمت؛ أي خطأ لاحق سيحتاج تصحيحاً موثقاً. هل راجعت المبلغ؟',
                    'Issue confirmation: invoice total '
                    + new Intl.NumberFormat().format(calculated.total)
                    + ' '
                    + currency
                    + ' across '
                    + String(lines.length)
                    + ' line(s)'
                    + (estimatedPriceCount > 0
                        ? ' and ' + String(estimatedPriceCount) + ' provisional-price line(s) that must be finalized later'
                        : '')
                    + '. After issue, the record cannot be silently edited; later mistakes require a documented correction. Did you review the amount?',
                ),
            ))
        ) {
            return;
        }

        setBusy(
            true,
        );

        setError(
            '',
        );

        try {
            /*
             * A new invoice is saved as a draft before the issue checks run. If
             * those checks stop the issue, the next attempt must update that same
             * draft; posting again would create a second draft for the same day.
             */
            const draftId =
                initial?.id
                ?? savedDraftId.current;

            /*
             * A new invoice for a party that already has one on the same day is
             * added to that invoice by the server (a documented correction).
             */
            let mergedDocument: DocumentDetail | null = null;

            if (issue && ! draftId) {
                const attempt = await apiRequest<{
                    data: { merged: boolean; document?: DocumentDetail };
                }>('/api/finance/documents/merge-same-day', {
                    method: 'POST',
                    body: JSON.stringify(payload()),
                });

                mergedDocument = attempt.data.merged ? attempt.data.document ?? null : null;
            }

            const response = mergedDocument
                ? { data: mergedDocument }
                : await apiRequest<{
                    data:
                        DocumentDetail;
                }>(
                    draftId
                        ? '/api/finance/documents/'
                            + draftId
                        : '/api/finance/documents',
                    {
                        method:
                            draftId
                                ? 'PATCH'
                                : 'POST',

                        body:
                            JSON.stringify(
                                payload(),
                            ),
                    },
                );

            let document =
                response.data;
            let paymentFailure = '';

            savedDraftId.current =
                document.id;

            if (issue && mergedDocument) {
                if (payOn && payment.sum > 0.00005) {
                    try {
                        await recordInlinePayment(document);
                    } catch (failure) {
                        paymentFailure = apiErrorText(failure);
                    }
                }
            } else if (issue) {
                const preflight =
                    await apiRequest<{
                        data: string[];
                    }>(
                        '/api/finance/documents/'
                        + document.id
                        + '/warnings',
                    );

                const sameServerWarnings =
                    JSON.stringify(
                        preflight.data,
                    ) ===
                    JSON.stringify(
                        serverWarnings,
                    );

                setServerWarnings(
                    preflight.data,
                );

                if (
                    preflight.data.length > 0
                    && (
                        ! sameServerWarnings
                        || ! (acknowledgeWarnings || acknowledged)
                    )
                ) {
                    if (! sameServerWarnings) {
                        setAcknowledgeWarnings(
                            false,
                        );
                    }

                    setWarningsDialog({ thenPay });

                    return;
                }

                const issued =
                    await apiRequest<{
                        data:
                            DocumentDetail;
                    }>(
                        '/api/finance/documents/'
                        + document.id
                        + '/issue',
                        {
                            method:
                                'POST',

                            body:
                                JSON.stringify({
                                    acknowledge_warnings:
                                        acknowledgeWarnings || acknowledged,
                                }),
                        },
                    );

                document =
                    issued.data;

                if (payOn && payment.sum > 0.00005) {
                    try {
                        await recordInlinePayment(document);
                    } catch (failure) {
                        paymentFailure = apiErrorText(failure);
                    }
                }
            }

            clearLocalDraft(
                localDraftKey,
            );

            const saved = document;
            const finish = (): void => {
                if (onSaved) {
                    onSaved(saved);
                    return;
                }
                if (! initial?.id && keepOpen) {
                    try {
                        sessionStorage.setItem(
                            'acconova:invoice-saved:' + kind,
                            saved.number ?? ('#' + String(saved.id)),
                        );
                    } catch {
                        // The form still resets; only the confirmation note is lost.
                    }

                    window.location.assign(window.location.pathname);

                    return;
                }

                window.location.assign(
                    sales
                        ? '/app/invoices/sales/' + saved.id
                        : '/app/invoices/purchases/' + saved.id,
                );
            };

            if (paymentFailure) {
                setError(
                    text(
                        'تم إصدار الفاتورة، لكن تعذّر تسجيل الدفعة: ',
                        'The invoice was issued, but the payment could not be recorded: ',
                    ) + paymentFailure,
                );
                window.setTimeout(finish, 4000);

                return;
            }

            if (thenPay && issue) {
                afterPayment.current = finish;
                setPaymentOpen(true);

                return;
            }

            finish();
        } catch (
            failure
        ) {
            setError(
                apiErrorText(
                    failure,
                ),
            );
        } finally {
            setBusy(
                false,
            );
        }
    }

    async function deleteDraftInvoice(): Promise<void> {
        if (! initial?.id || busy || ! canManage) {
            return;
        }

        if (! (await requestConfirmation(
            text(
                'حذف هذه المسودة نهائياً؟ هذا مسموح فقط قبل إصدار الفاتورة. الفواتير الصادرة لا تُحذف؛ يتم إلغاؤها أو تصحيحها حتى يبقى السجل المحاسبي محفوظاً.',
                'Delete this draft permanently? This is only allowed before issue. Issued invoices are voided or corrected instead so the accounting history stays intact.',
            ),
        ))) {
            return;
        }

        setBusy(true);
        setError('');

        try {
            await apiRequest(
                '/api/finance/documents/' + initial.id,
                { method: 'DELETE' },
            );

            clearLocalDraft(
                localDraftKey,
            );

            if (onDeleted) {
                onDeleted();
                return;
            }
            window.location.assign(
                sales
                    ? '/app/invoices'
                    : '/app/invoices/purchases',
            );
        } catch (failure) {
            setError(apiErrorText(failure));
        } finally {
            setBusy(false);
        }
    }

    const title =
        initial
            ? (
                sales
                    ? text(
                        'تعديل مسودة فاتورة البيع',
                        'Edit sales invoice draft',
                    )
                    : text(
                        'تعديل مسودة فاتورة الشراء',
                        'Edit purchase invoice draft',
                    )
            )
            : (
                sales
                    ? text(
                        'إنشاء فاتورة بيع',
                        'Create sales invoice',
                    )
                    : text(
                        'إنشاء فاتورة شراء',
                        'Create purchase invoice',
                    )
            );

    const activityOptions =
        [
            [
                'trade',
                text(
                    'تجارة فقط',
                    'Trade only',
                ),
            ],
            [
                'import_distribution',
                text(
                    'استيراد وتوزيع',
                    'Import & distribution',
                ),
            ],
            [
                'manufacturing',
                text(
                    'تصنيع وبيع',
                    'Manufacturing & sales',
                ),
            ],
            [
                'packaging',
                text(
                    'تعبئة وتغليف وبيع',
                    'Packaging & sales',
                ),
            ],
            [
                'services',
                text(
                    'خدمات',
                    'Services',
                ),
            ],
            [
                'other',
                text(
                    'نشاط آخر',
                    'Other',
                ),
            ],
        ];

    return (
        <div className="space-y-4">
            <FinanceHeader
                title={
                    title
                }
                subtitle={
                    sales
                        ? text(
                            'أنشئ فاتورة للعملاء لأي نموذج عمل: تجارة، استيراد وتوزيع، تصنيع، تعبئة أو خدمات.',
                            'Create customer invoices for trading, importing, manufacturing, packaging or service businesses.',
                        )
                        : text(
                            'سجل مشتريات الموردين سواء كانت مخزوناً أو مواد خام أو خدمات أو شحناً أو مصروفاً لا يؤثر على المخزون.',
                            'Record supplier purchases for stock, raw materials, services, freight or non-inventory costs.',
                        )
                }
                actions={
                    <>
                        <Link
                            href={
                                sales
                                    ? '/app/invoices'
                                    : '/app/invoices/purchases'
                            }
                            aria-label={text(
                                'رجوع',
                                'Back',
                            )}
                            className={
                                financeButton
                            }
                        >
                            <ArrowLeft
                                size={
                                    15
                                }
                                className="rtl:rotate-180"
                            />
                            {text(
                                'رجوع',
                                'Back',
                            )}
                        </Link>

                        {initial?.id && (
                            <button
                                type="button"
                                className={financeButton + ' !text-red-600'}
                                disabled={busy || ! canManage}
                                onClick={() => void deleteDraftInvoice()}
                            >
                                <Trash2 size={15} />
                                {text('حذف المسودة', 'Delete draft')}
                            </button>
                        )}

                        <button
                            type="button"
                            className={
                                financeButton
                            }
                            disabled={
                                busy
                                || ! canManage
                            }
                            onClick={() =>
                                void save(
                                    false,
                                )
                            }
                        >
                            <Save
                                size={
                                    15
                                }
                            />
                            {text(
                                'حفظ كمسودة',
                                'Save draft',
                            )}
                        </button>

                        <button
                            type="button"
                            className={financeButton}
                            disabled={busy || ! canManage}
                            onClick={() => void save(true, true)}
                        >
                            <Banknote size={15} />
                            {sales
                                ? text('إصدار وتسجيل مقبوض', 'Issue and record receipt')
                                : text('إصدار وتسجيل دفعة', 'Issue and record payment')}
                        </button>

                        <button
                            type="button"
                            className={
                                financePrimary
                            }
                            disabled={
                                busy
                                || ! canManage
                            }
                            onClick={() =>
                                void save(
                                    true,
                                )
                            }
                        >
                            <Send
                                size={
                                    15
                                }
                            />
                            {text(
                                'اعتماد وإصدار',
                                'Issue invoice',
                            )}
                        </button>
                    </>
                }
            />

            {! canManage && (
                <div className="rounded-[14px] border border-amber-400/30 bg-amber-500/10 p-4 text-sm text-[var(--ac-text)]">
                    {text(
                        'دورك الحالي يسمح بالعرض فقط ولا يسمح بإنشاء أو تعديل الفواتير.',
                        'Your current role is read-only for this invoice type.',
                    )}
                </div>
            )}

            <div className="rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-accent-soft)] px-4 py-3 text-xs leading-5 text-[var(--ac-text-soft)]">
                {text(
                    'الحقول التي تحمل علامة * مطلوبة. أي حقل آخر اختياري ما لم يظهر شرط مرتبط بطريقة الدفع أو المخزون.',
                    'Fields marked * are required. Other fields are optional unless a payment or inventory condition says otherwise.',
                )}
            </div>

            {savedNote && <SavedNote name={savedNote} ar={ar} />}

            {! initial?.id && (
                <KeepOpenToggle checked={keepOpen} onChange={setKeepOpen} ar={ar} />
            )}

            {paymentOpen && (
                <PaymentDialog
                    direction={sales ? 'incoming' : 'outgoing'}
                    lookups={lookups}
                    ar={ar}
                    defaultPartyId={partyId ? Number(partyId) : null}
                    onChanged={() => undefined}
                    onClose={() => {
                        setPaymentOpen(false);
                        afterPayment.current?.();
                    }}
                />
            )}

            {initial?.correction_reason && (
                <div className="rounded-[14px] border border-violet-400/30 bg-violet-500/10 p-4 text-sm text-violet-200">
                    <strong>
                        {text(
                            'هذه مسودة تصحيح:',
                            'Correction draft:',
                        )}
                    </strong>{' '}
                    {
                        initial.correction_reason
                    }
                </div>
            )}

            {error && (
                <div
                    role="alert"
                    className="rounded-[14px] border border-red-400/30 bg-red-500/10 p-4 text-sm text-[var(--ac-danger)]"
                >
                    {
                        error
                    }
                </div>
            )}

            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_320px] 2xl:grid-cols-[minmax(0,1fr)_340px]">
                <div className="space-y-4">
                    <FPanel
                        title={text(
                            'معلومات الفاتورة',
                            'Invoice information',
                        )}
                        icon={
                            Building2
                        }
                    >
                        <div className="grid gap-4 p-4 md:grid-cols-2 xl:grid-cols-4">
                            <label className="text-xs font-semibold text-[var(--ac-text-soft)] md:col-span-2">
                                {sales
                                    ? text(
                                        'العميل *',
                                        'Customer *',
                                    )
                                    : text(
                                        'المورد *',
                                        'Supplier *',
                                    )}

                                <Select
                                    className={
                                        financeInput
                                        + ' mt-2'
                                    }
                                    value={
                                        partyId
                                    }
                                    createLabel={name => '+ ' + (sales ? text('إضافة عميل «', 'Add customer "') : text('إضافة مورد «', 'Add supplier "')) + name + (ar ? '»' : '"')}
                                    onCreate={name => {
                                        void quickCreateParty(name, sales ? 'customer' : 'supplier', [...lookups.parties, ...addedParties], ar)
                                            .then(created => {
                                                if (created) {
                                                    setAddedParties(current => [...current.filter(party => party.id !== created.id), created]);
                                                    setPartyId(String(created.id));
                                                }
                                            })
                                            .catch((failure) => setError(apiErrorText(failure)));
                                    }}
                                    onChange={
                                        event =>
                                            selectParty(
                                                event
                                                    .target
                                                    .value,
                                            )
                                    }
                                >
                                    <option value="">
                                        {sales
                                            ? text(
                                                'اختر العميل',
                                                'Select customer',
                                            )
                                            : text(
                                                'اختر المورد',
                                                'Select supplier',
                                            )}
                                    </option>

                                    {availableParties.map(
                                        party => (
                                            <option
                                                key={
                                                    party.id
                                                }
                                                value={
                                                    party.id
                                                }
                                            >
                                                {
                                                    party.name
                                                }
                                            </option>
                                        ),
                                    )}
                                </Select>
                            </label>

                            <label className="text-xs font-semibold text-[var(--ac-text-soft)]">
                                {text(
                                    'تاريخ الإصدار *',
                                    'Issue date *',
                                )}

                                <input
                                    type="date"
                                    className={
                                        financeInput
                                        + ' mt-2'
                                    }
                                    value={
                                        selectedIssueDate
                                    }
                                    onChange={
                                        event =>
                                            setSelectedIssueDate(
                                                event
                                                    .target
                                                    .value,
                                            )
                                    }
                                />
                            </label>

                            <label className="text-xs font-semibold text-[var(--ac-text-soft)]">
                                {text(
                                    'تاريخ الاستحقاق (اختياري)',
                                    'Due date (optional)',
                                )}

                                <input
                                    type="date"
                                    className={
                                        financeInput
                                        + ' mt-2'
                                    }
                                    value={
                                        dueDate
                                    }
                                    onChange={
                                        event =>
                                            setDueDate(
                                                event
                                                    .target
                                                    .value,
                                            )
                                    }
                                />
                            </label>

                            {! sales && (
                                <label className="text-xs font-semibold text-[var(--ac-text-soft)]">
                                    {text(
                                        'رقم فاتورة المورد (اختياري)',
                                        'Supplier invoice number (optional)',
                                    )}

                                    <input
                                        className={
                                            financeInput
                                            + ' mt-2'
                                        }
                                        value={
                                            externalNumber
                                        }
                                        onChange={
                                            event =>
                                                setExternalNumber(
                                                    event
                                                        .target
                                                        .value,
                                                )
                                        }
                                    />
                                </label>
                            )}

                            <label className="text-xs font-semibold text-[var(--ac-text-soft)]">
                                {text(
                                    'العملة',
                                    'Currency',
                                )}

                                <input
                                    className={
                                        financeInput
                                        + ' mt-2'
                                    }
                                    value={
                                        currency
                                    }
                                    maxLength={
                                        3
                                    }
                                    readOnly
                                    aria-readonly="true"
                                    title={text(
                                        'تُحدد العملة من إعدادات مساحة العمل',
                                        'Currency is controlled by workspace settings',
                                    )}
                                />
                            </label>

                            <label className="text-xs font-semibold text-[var(--ac-text-soft)]">
                                {text(
                                    'سعر الصرف',
                                    'Exchange rate',
                                )}

                                <input
                                    type="number"
                                    step="0.00000001"
                                    min="0.00000001"
                                    className={
                                        financeInput
                                        + ' mt-2'
                                    }
                                    value={
                                        exchangeRate
                                    }
                                    readOnly
                                    aria-readonly="true"
                                    title={text(
                                        'سعر الصرف ثابت لأن العملة موحدة من الإعدادات',
                                        'Exchange rate is fixed because the workspace uses one configured currency',
                                    )}
                                />
                            </label>

                            <label className="text-xs font-semibold text-[var(--ac-text-soft)]">
                                {text(
                                    'السوق',
                                    'Market',
                                )}

                                <Select
                                    className={
                                        financeInput
                                        + ' mt-2'
                                    }
                                    value={
                                        marketType
                                    }
                                    onChange={
                                        event =>
                                            setMarketType(
                                                event
                                                    .target
                                                    .value,
                                            )
                                    }
                                >
                                    <option value="local">
                                        {text(
                                            'محلي',
                                            'Local',
                                        )}
                                    </option>
                                    <option value="import">
                                        {text(
                                            'استيراد',
                                            'Import',
                                        )}
                                    </option>
                                    <option value="export">
                                        {text(
                                            'تصدير',
                                            'Export',
                                        )}
                                    </option>
                                </Select>
                            </label>

                            <label className="text-xs font-semibold text-[var(--ac-text-soft)]">
                                {text(
                                    'نوع النشاط',
                                    'Business activity',
                                )}

                                <Select
                                    className={
                                        financeInput
                                        + ' mt-2'
                                    }
                                    value={
                                        activityType
                                    }
                                    onChange={
                                        event =>
                                            setActivityType(
                                                event
                                                    .target
                                                    .value,
                                            )
                                    }
                                >
                                    {activityOptions.map(
                                        ([
                                            value,
                                            label,
                                        ]) => (
                                            <option
                                                key={
                                                    value
                                                }
                                                value={
                                                    value
                                                }
                                            >
                                                {
                                                    label
                                                }
                                            </option>
                                        ),
                                    )}
                                </Select>
                            </label>

                            <label className="text-xs font-semibold text-[var(--ac-text-soft)]">
                                {text(
                                    'المستودع الافتراضي (اختياري)',
                                    'Default warehouse (optional)',
                                )}

                                <Select
                                    className={
                                        financeInput
                                        + ' mt-2'
                                    }
                                    value={
                                        warehouseId
                                    }
                                    onChange={
                                        event =>
                                            setWarehouseId(
                                                event
                                                    .target
                                                    .value,
                                            )
                                    }
                                >
                                    <option value="">
                                        {text(
                                            'بدون مستودع',
                                            'No warehouse',
                                        )}
                                    </option>

                                    {lookups.warehouses.map(
                                        warehouse => (
                                            <option
                                                key={
                                                    warehouse.id
                                                }
                                                value={
                                                    warehouse.id
                                                }
                                            >
                                                {
                                                    warehouse.name
                                                }
                                            </option>
                                        ),
                                    )}
                                </Select>
                            </label>

                            <label className="text-xs font-semibold text-[var(--ac-text-soft)]">
                                {text(
                                    'الفرع / الموقع (اختياري)',
                                    'Branch / location (optional)',
                                )}

                                <input
                                    className={
                                        financeInput
                                        + ' mt-2'
                                    }
                                    value={
                                        branchLabel
                                    }
                                    onChange={
                                        event =>
                                            setBranchLabel(
                                                event
                                                    .target
                                                    .value,
                                            )
                                    }
                                />
                            </label>

                            <label className="text-xs font-semibold text-[var(--ac-text-soft)]">
                                {text(
                                    'شروط الدفع (اختياري)',
                                    'Payment terms (optional)',
                                )}

                                <input
                                    className={
                                        financeInput
                                        + ' mt-2'
                                    }
                                    value={
                                        paymentTerms
                                    }
                                    onChange={
                                        event =>
                                            setPaymentTerms(
                                                event
                                                    .target
                                                    .value,
                                            )
                                    }
                                    placeholder={text(
                                        'مثال: 30 يوم',
                                        'Example: Net 30',
                                    )}
                                />
                            </label>
                        </div>
                    </FPanel>

                    <FPanel
                        title={text(
                            'بنود الفاتورة',
                            'Invoice lines',
                        )}
                        icon={
                            Package
                        }
                        action={
                            <div className="flex flex-wrap items-center gap-2">
                                {lines.length > 1 && (
                                    <button
                                        type="button"
                                        className={financeButton}
                                        onClick={() =>
                                            setCollapsedLines(
                                                collapsedLines.size >= lines.length
                                                    ? new Set()
                                                    : new Set(lines.map(item => item.client_id)),
                                            )
                                        }
                                    >
                                        <ChevronDown
                                            size={14}
                                            className={collapsedLines.size >= lines.length ? '' : 'rotate-180'}
                                        />
                                        {collapsedLines.size >= lines.length
                                            ? text('توسيع الكل', 'Expand all')
                                            : text('طي الكل', 'Collapse all')}
                                    </button>
                                )}

                                <button
                                    type="button"
                                    className={
                                        financePrimary
                                    }
                                    onClick={() =>
                                        setLines(
                                            current => [
                                                ...current,
                                                emptyLine(
                                                    warehouseId
                                                        ? Number(
                                                            warehouseId,
                                                        )
                                                        : null,
                                                ),
                                            ],
                                        )
                                    }
                                >
                                    <Plus
                                        size={
                                            14
                                        }
                                    />

                                    {text(
                                        'إضافة بند',
                                        'Add line',
                                    )}
                                </button>
                            </div>
                        }
                    >
                        <div className="space-y-4 p-4">
                            {lines.map(
                                (
                                    line,
                                    index,
                                ) => {
                                    const row =
                                        calculated.rows[
                                            index
                                        ];

                                    const priceReference =
                                        priceReferences[
                                            line.client_id
                                        ];

                                    const isCollapsed =
                                        collapsedLines.has(
                                            line.client_id,
                                        );

                                    const productName =
                                        (line.product_id
                                            ? lookups.products.find(
                                                product =>
                                                    product.id ===
                                                    line.product_id,
                                            )?.name
                                            : null)
                                        || line.description
                                        || text(
                                            'بند يدوي / خدمة / مصروف',
                                            'Manual line / service / expense',
                                        );

                                    return (
                                        <article
                                            key={
                                                line.client_id
                                            }
                                            className="overflow-hidden rounded-[20px] border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-[0_10px_30px_rgba(25,74,135,.055)]"
                                        >
                                            <div className="flex items-center justify-between gap-3 border-b border-[var(--ac-line)] bg-gradient-to-l from-[var(--ac-surface-soft)] via-[var(--ac-surface)] to-[var(--ac-surface)] px-4 py-3 sm:px-5">
                                                <div
                                                    className="flex min-w-0 flex-1 cursor-pointer items-center gap-3"
                                                    onClick={() => toggleLine(line.client_id)}
                                                >
                                                    <button
                                                        type="button"
                                                        className="flex size-9 shrink-0 items-center justify-center rounded-[11px] border border-[var(--ac-line)] text-[var(--ac-text-muted)] transition hover:border-[var(--ac-accent)] hover:text-[var(--ac-accent)]"
                                                        aria-expanded={! isCollapsed}
                                                        aria-label={isCollapsed
                                                            ? text('توسيع البند', 'Expand line')
                                                            : text('طي البند', 'Collapse line')}
                                                        onClick={event => {
                                                            event.stopPropagation();
                                                            toggleLine(line.client_id);
                                                        }}
                                                    >
                                                        <ChevronDown
                                                            size={16}
                                                            className={isCollapsed ? '-rotate-90 rtl:rotate-90' : ''}
                                                        />
                                                    </button>

                                                    <span className="flex size-9 shrink-0 items-center justify-center rounded-[12px] bg-[var(--ac-accent-solid)] text-xs font-bold text-white">
                                                        {index + 1}
                                                    </span>

                                                    <div className="min-w-0">
                                                        <p className="truncate text-xs font-bold text-[var(--ac-text)]">
                                                            {isCollapsed
                                                                ? productName
                                                                : text(
                                                                    'بند الفاتورة',
                                                                    'Invoice line',
                                                                )}
                                                        </p>

                                                        {! isCollapsed && (
                                                            <p className="mt-0.5 truncate text-[10px] text-[var(--ac-text-muted)]">
                                                                {productName}
                                                            </p>
                                                        )}
                                                    </div>
                                                </div>

                                                <button
                                                    type="button"
                                                    className="flex size-9 shrink-0 items-center justify-center rounded-[11px] border border-red-100 bg-red-50 text-red-500 transition hover:bg-red-100 disabled:cursor-not-allowed disabled:opacity-30"
                                                    aria-label={text(
                                                        'حذف البند',
                                                        'Delete line',
                                                    )}
                                                    disabled={
                                                        lines.length <=
                                                        1
                                                    }
                                                    onClick={() =>
                                                        setLines(
                                                            current =>
                                                                current.filter(
                                                                    item =>
                                                                        item.client_id !==
                                                                        line.client_id,
                                                                ),
                                                        )
                                                    }
                                                >
                                                    <Trash2 size={15} />
                                                </button>
                                            </div>

                                            {isCollapsed && (
                                                <dl
                                                    className="grid cursor-pointer grid-cols-2 gap-x-4 gap-y-3 px-4 py-3 text-xs sm:grid-cols-4 sm:px-5"
                                                    onClick={() => toggleLine(line.client_id)}
                                                >
                                                    <div>
                                                        <dt className="text-[10px] font-medium text-[var(--ac-text-muted)]">
                                                            {text('الكمية', 'Quantity')}
                                                        </dt>
                                                        <dd className="mt-1 font-bold text-[var(--ac-text)]">
                                                            <bdi>{line.quantity || '0'}</bdi>
                                                            {line.unit ? ' ' + line.unit : ''}
                                                        </dd>
                                                    </div>

                                                    <div>
                                                        <dt className="text-[10px] font-medium text-[var(--ac-text-muted)]">
                                                            {text('سعر الوحدة', 'Unit price')}
                                                        </dt>
                                                        <dd className="mt-1 font-bold text-[var(--ac-text)]">
                                                            <Money value={Number(line.unit_price) || 0} currency={currency} />
                                                        </dd>
                                                    </div>

                                                    <div>
                                                        <dt className="text-[10px] font-medium text-[var(--ac-text-muted)]">
                                                            {text('الخصم', 'Discount')}
                                                        </dt>
                                                        <dd className={[
                                                            'mt-1 font-bold',
                                                            (row?.discount ?? 0) > 0
                                                                ? 'text-amber-500'
                                                                : 'text-[var(--ac-text-muted)]',
                                                        ].join(' ')}>
                                                            {(row?.discount ?? 0) > 0 ? (
                                                                <>
                                                                    <Money value={row?.discount ?? 0} currency={currency} />
                                                                    {line.discount_type === 'percent'
                                                                    && Number(line.discount_percent) > 0
                                                                        ? ' (' + Number(line.discount_percent) + '%)'
                                                                        : ''}
                                                                </>
                                                            ) : (
                                                                text('بدون خصم', 'No discount')
                                                            )}
                                                        </dd>
                                                    </div>

                                                    <div>
                                                        <dt className="text-[10px] font-medium text-[var(--ac-text-muted)]">
                                                            {text('إجمالي البند', 'Line total')}
                                                        </dt>
                                                        <dd className="mt-1 font-bold text-[var(--ac-accent)]">
                                                            <Money value={row?.total ?? 0} currency={currency} />
                                                        </dd>
                                                    </div>
                                                </dl>
                                            )}

                                            {! isCollapsed && (
                                            <div className="space-y-4 p-4 sm:p-5">
                                                <div className="grid gap-4 md:grid-cols-2 2xl:grid-cols-[minmax(280px,2.2fr)_120px_140px_minmax(190px,1fr)]">
                                                    <label className="text-[11px] font-semibold text-[var(--ac-text-soft)]">
                                                        {text(
                                                            'المنتج / الخدمة',
                                                            'Product / service',
                                                        )}

                                                        <div className="mt-2">
                                                            <SearchableSelect
                                                                ar={ar}
                                                                value={
                                                                    line.product_id
                                                                        ? String(line.product_id)
                                                                        : ''
                                                                }
                                                                onChange={
                                                                    value =>
                                                                        selectProduct(
                                                                            line,
                                                                            value,
                                                                        )
                                                                }
                                                                emptyLabel={text(
                                                                    'بند يدوي — خدمة، مصروف أو بند غير مسجل',
                                                                    'Manual line — service, expense or unlisted item',
                                                                )}
                                                                searchPlaceholder={text(
                                                                    'ابحث بالاسم أو الرمز…',
                                                                    'Search by name or SKU…',
                                                                )}
                                                                options={lookups.products
                                                                    .filter(product => product.id === line.product_id || (sales ? product.usage !== 'purchase' : product.usage !== 'sale'))
                                                                    .filter(
                                                                        product =>
                                                                            product.id ===
                                                                                line.product_id
                                                                            || ! lines.some(
                                                                                item =>
                                                                                    item.client_id !==
                                                                                        line.client_id
                                                                                    && item.product_id ===
                                                                                        product.id,
                                                                            ),
                                                                    )
                                                                    .map(
                                                                        product => ({
                                                                            value: String(product.id),
                                                                            label: product.name,
                                                                            hint: [
                                                                                product.sku,
                                                                                product.unit,
                                                                            ]
                                                                                .filter(Boolean)
                                                                                .join(' · ') || undefined,
                                                                        }),
                                                                    )}
                                                            />
                                                        </div>
                                                    </label>

                                                    <label className="text-[11px] font-semibold text-[var(--ac-text-soft)]">
                                                        {text(
                                                            'الكمية *',
                                                            'Quantity *',
                                                        )}

                                                        <input
                                                            type="number"
                                                            min="0.0001"
                                                            step="0.0001"
                                                            className={
                                                                financeInput
                                                                + ' mt-2 text-center font-semibold'
                                                            }
                                                            value={
                                                                line.quantity
                                                            }
                                                            onChange={
                                                                event =>
                                                                    changeLine(
                                                                        line.client_id,
                                                                        {
                                                                            quantity:
                                                                                event.target.value,
                                                                        },
                                                                    )
                                                            }
                                                        />
                                                    </label>

                                                    <label className="text-[11px] font-semibold text-[var(--ac-text-soft)]">
                                                        {text(
                                                            'الوحدة',
                                                            'Unit',
                                                        )}

                                                        <input
                                                            className={
                                                                financeInput
                                                                + ' mt-2'
                                                            }
                                                            value={
                                                                line.unit
                                                            }
                                                            onChange={
                                                                event =>
                                                                    changeLine(
                                                                        line.client_id,
                                                                        {
                                                                            unit:
                                                                                event.target.value,
                                                                        },
                                                                    )
                                                            }
                                                            placeholder={text(
                                                                'قطعة',
                                                                'Unit',
                                                            )}
                                                        />
                                                    </label>

                                                    <label className="text-[11px] font-semibold text-[var(--ac-text-soft)]">
                                                        {text(
                                                            'سعر الوحدة',
                                                            'Unit price',
                                                        )}
                                                        {' ('}
                                                        {currency}
                                                        {') *'}

                                                        <input
                                                            type="number"
                                                            min="0"
                                                            step="0.0001"
                                                            dir="ltr"
                                                            className={
                                                                financeInput
                                                                + ' mt-2 text-start font-bold text-[var(--ac-text)]'
                                                            }
                                                            value={
                                                                line.unit_price
                                                            }
                                                            onChange={
                                                                event =>
                                                                    changeLine(
                                                                        line.client_id,
                                                                        {
                                                                            unit_price:
                                                                                event.target.value,
                                                                        },
                                                                    )
                                                            }
                                                        />
                                                    </label>
                                                </div>

                                                {! line.product_id && (
                                                    <label className="block text-[11px] font-semibold text-[var(--ac-text-soft)]">
                                                        {text(
                                                            'وصف البند اليدوي *',
                                                            'Manual line description *',
                                                        )}

                                                        <input
                                                            className={
                                                                financeInput
                                                                + ' mt-2'
                                                            }
                                                            value={
                                                                line.description
                                                            }
                                                            onChange={
                                                                event =>
                                                                    changeLine(
                                                                        line.client_id,
                                                                        {
                                                                            description:
                                                                                event.target.value,
                                                                        },
                                                                    )
                                                            }
                                                            placeholder={text(
                                                                'اكتب وصفاً واضحاً يظهر في الفاتورة',
                                                                'Write a clear description that will appear on the invoice',
                                                            )}
                                                        />
                                                    </label>
                                                )}

                                                {line.product_id && priceReference && (
                                                    <div
                                                        className={[
                                                            'flex flex-col gap-2 rounded-[13px] border px-3.5 py-3 text-[10px] sm:flex-row sm:items-center sm:justify-between',
                                                            priceReference.source ===
                                                            'party_history'
                                                                ? 'border-blue-100 bg-blue-50/70 text-blue-800'
                                                                : 'border-[var(--ac-line)] bg-[var(--ac-surface-soft)] text-[var(--ac-text-soft)]',
                                                        ].join(' ')}
                                                    >
                                                        <div className="flex items-center gap-2">
                                                            <History
                                                                size={14}
                                                                className="shrink-0"
                                                            />

                                                            <span>
                                                                {priceReference.source ===
                                                                'party_history'
                                                                    ? (
                                                                        sales
                                                                            ? text(
                                                                                'تم استخدام آخر سعر بيع لهذا العميل تلقائياً.',
                                                                                'The last selling price for this customer was applied automatically.',
                                                                            )
                                                                            : text(
                                                                                'تم استخدام آخر سعر شراء من هذا المورد تلقائياً.',
                                                                                'The last purchase price from this supplier was applied automatically.',
                                                                            )
                                                                    )
                                                                    : (
                                                                        selectedParty
                                                                            ? text(
                                                                                'لا يوجد سعر سابق لهذا الطرف؛ تم تطبيق السعر المرجعي للمنتج تلقائياً.',
                                                                                'No prior price exists for this party; the product reference price was applied automatically.',
                                                                            )
                                                                            : (
                                                                                sales
                                                                                    ? text(
                                                                                        'تم تطبيق سعر البيع المحفوظ في بطاقة المنتج تلقائياً.',
                                                                                        'The product catalog selling price was applied automatically.',
                                                                                    )
                                                                                    : (
                                                                                        lookups.products.find((item) => item.id === line.product_id)?.cost_price
                                                                                            ? text(
                                                                                                'تم تطبيق تكلفة الشراء المحفوظة في بطاقة المنتج تلقائياً.',
                                                                                                'The product catalog purchase cost was applied automatically.',
                                                                                            )
                                                                                            : text(
                                                                                                'لا توجد تكلفة شراء محفوظة لهذا المنتج؛ أدخل السعر أو اختر المورد لاستخدام آخر سعر منه.',
                                                                                                'No purchase cost is stored for this product; enter a price or select a supplier to reuse the last supplier price.',
                                                                                            )
                                                                                    )
                                                                            )
                                                                    )}
                                                            </span>
                                                        </div>

                                                        <div className="flex flex-wrap items-center gap-2 font-semibold">
                                                            <Money
                                                                value={
                                                                    priceReference.unit_price
                                                                }
                                                                currency={
                                                                    currency
                                                                }
                                                                compact
                                                            />

                                                            {priceReference.document_number && (
                                                                <span className="text-[var(--ac-text-muted)]">
                                                                    {priceReference.document_number}
                                                                    {priceReference.issue_date
                                                                        ? ' · '
                                                                            + priceReference.issue_date
                                                                        : ''}
                                                                </span>
                                                            )}

                                                            <span className="font-normal text-[var(--ac-text-muted)]">
                                                                {text(
                                                                    'يمكنك تعديل السعر الآن؛ بعد إصدار الفاتورة يصبح هو السعر الأحدث لهذا الطرف.',
                                                                    'You can override it now; once the invoice is issued, it becomes this party’s latest price.',
                                                                )}
                                                            </span>
                                                        </div>
                                                    </div>
                                                )}

                                                {! sales && (
                                                    <label
                                                        className={[
                                                            'flex cursor-pointer items-start gap-3 rounded-[14px] border p-3 transition',
                                                            line.price_status ===
                                                            'estimated'
                                                                ? 'border-amber-400/30 bg-amber-500/10'
                                                                : 'border-[var(--ac-line)] bg-[var(--ac-surface-soft)]',
                                                        ].join(' ')}
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            checked={
                                                                line.price_status ===
                                                                'estimated'
                                                            }
                                                            onChange={
                                                                event =>
                                                                    changeLine(
                                                                        line.client_id,
                                                                        {
                                                                            price_status:
                                                                                event.target.checked
                                                                                    ? 'estimated'
                                                                                    : 'final',
                                                                        },
                                                                    )
                                                            }
                                                            className="mt-0.5"
                                                        />

                                                        <span>
                                                            <strong className="block text-[11px] text-[var(--ac-text)]">
                                                                {text(
                                                                    'السعر غير نهائي بعد',
                                                                    'Price is provisional',
                                                                )}
                                                            </strong>

                                                            <span className="mt-1 block text-[10px] leading-5 text-[var(--ac-text-muted)]">
                                                                {text(
                                                                    'فعّلها إذا سجلت سعر الشراء مؤقتاً وتنتظر السعر النهائي من المورد.',
                                                                    'Enable this when the purchase price is temporary and you are waiting for the supplier’s final price.',
                                                                )}
                                                            </span>
                                                        </span>
                                                    </label>
                                                )}

                                                <div className="grid grid-cols-2 gap-2 2xl:grid-cols-4">
                                                    {[
                                                        [
                                                            text(
                                                                'قبل الخصم',
                                                                'Subtotal',
                                                            ),
                                                            row?.subtotal
                                                            ?? 0,
                                                        ],
                                                        [
                                                            text(
                                                                'الخصم',
                                                                'Discount',
                                                            ),
                                                            row?.discount
                                                            ?? 0,
                                                        ],
                                                        [
                                                            text(
                                                                'الضريبة',
                                                                'Tax',
                                                            ),
                                                            row?.tax
                                                            ?? 0,
                                                        ],
                                                        [
                                                            text(
                                                                'إجمالي البند',
                                                                'Line total',
                                                            ),
                                                            row?.total
                                                            ?? 0,
                                                        ],
                                                    ].map(
                                                        (
                                                            [
                                                                label,
                                                                value,
                                                            ],
                                                            summaryIndex,
                                                        ) => (
                                                            <div
                                                                key={
                                                                    label
                                                                }
                                                                className={[
                                                                    'rounded-[13px] border px-3 py-3',
                                                                    summaryIndex ===
                                                                    3
                                                                        ? 'border-[var(--ac-accent)]/30 bg-[var(--ac-accent-soft)]'
                                                                        : 'border-[var(--ac-line)] bg-[var(--ac-surface-soft)]',
                                                                ].join(' ')}
                                                            >
                                                                <p className="text-[9px] font-semibold text-[var(--ac-text-muted)]">
                                                                    {label}
                                                                </p>

                                                                <strong className="mt-1 block text-xs text-[var(--ac-text)]">
                                                                    <Money
                                                                        value={
                                                                            value
                                                                        }
                                                                        currency={
                                                                            currency
                                                                        }
                                                                        compact
                                                                    />
                                                                </strong>
                                                            </div>
                                                        ),
                                                    )}
                                                </div>

                                                <details className="group rounded-[15px] border border-[var(--ac-line)] bg-[var(--ac-surface-soft)]">
                                                    <summary className="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-[11px] font-bold text-[var(--ac-text-soft)] [&::-webkit-details-marker]:hidden">
                                                        <span>
                                                            {text(
                                                                'الخصم والضريبة والمخزون',
                                                                'Discount, tax & inventory',
                                                            )}
                                                        </span>

                                                        <ChevronDown
                                                            size={15}
                                                            className="transition group-open:rotate-180"
                                                        />
                                                    </summary>

                                                    <div className="grid gap-4 border-t border-[var(--ac-line)] p-4 md:grid-cols-2 2xl:grid-cols-4">
                                                        <div className="rounded-[13px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-3 md:col-span-2 2xl:col-span-1">
                                                            <p className="text-[11px] font-semibold text-[var(--ac-text-soft)]">
                                                                {text(
                                                                    'الخصم (اختياري)',
                                                                    'Discount (optional)',
                                                                )}
                                                            </p>

                                                            <div className="mt-2 grid grid-cols-2 gap-1 rounded-[10px] bg-[var(--ac-surface-soft)] p-1">
                                                                {(
                                                                    [
                                                                        [
                                                                            'percent',
                                                                            text(
                                                                                'نسبة %',
                                                                                'Percent %',
                                                                            ),
                                                                        ],
                                                                        [
                                                                            'fixed',
                                                                            text(
                                                                                'مبلغ ثابت',
                                                                                'Fixed amount',
                                                                            ),
                                                                        ],
                                                                    ] as const
                                                                ).map(
                                                                    ([value, label]) => (
                                                                        <button
                                                                            key={value}
                                                                            type="button"
                                                                            onClick={() =>
                                                                                changeLine(
                                                                                    line.client_id,
                                                                                    {
                                                                                        discount_type:
                                                                                            value,
                                                                                        discount_value:
                                                                                            '0',
                                                                                        discount_percent:
                                                                                            '0',
                                                                                    },
                                                                                )
                                                                            }
                                                                            className={[
                                                                                'rounded-[8px] px-2.5 py-2 text-[10px] font-bold transition',
                                                                                line.discount_type ===
                                                                                value
                                                                                    ? 'bg-[var(--ac-surface)] text-[var(--ac-accent)] shadow-sm'
                                                                                    : 'text-[var(--ac-text-muted)] hover:text-[var(--ac-text-soft)]',
                                                                            ].join(' ')}
                                                                        >
                                                                            {label}
                                                                        </button>
                                                                    ),
                                                                )}
                                                            </div>

                                                            <label className="mt-3 block text-[10px] font-semibold text-[var(--ac-text-muted)]">
                                                                {line.discount_type ===
                                                                'fixed'
                                                                    ? text(
                                                                        'قيمة الخصم',
                                                                        'Discount amount',
                                                                    )
                                                                    : text(
                                                                        'نسبة الخصم',
                                                                        'Discount percent',
                                                                    )}

                                                                <div className="mt-1 flex items-stretch">
                                                                    <input
                                                                        type="number"
                                                                        min="0"
                                                                        max={
                                                                            line.discount_type ===
                                                                            'percent'
                                                                                ? 100
                                                                                : (
                                                                                    row?.subtotal
                                                                                    ?? undefined
                                                                                )
                                                                        }
                                                                        step="0.01"
                                                                        dir="ltr"
                                                                        className={
                                                                            financeInput
                                                                            + ' !mt-0 min-w-0 flex-1 rounded-e-none text-start'
                                                                        }
                                                                        value={
                                                                            line.discount_value
                                                                        }
                                                                        onChange={
                                                                            event =>
                                                                                changeLine(
                                                                                    line.client_id,
                                                                                    {
                                                                                        discount_value:
                                                                                            event.target.value,
                                                                                        discount_percent:
                                                                                            line.discount_type ===
                                                                                            'percent'
                                                                                                ? event.target.value
                                                                                                : '0',
                                                                                    },
                                                                                )
                                                                        }
                                                                    />

                                                                    <span className="flex min-w-14 items-center justify-center rounded-e-[12px] border border-s-0 border-[var(--ac-line)] bg-[var(--ac-bg)] px-3 text-[10px] font-bold text-[var(--ac-text-soft)]">
                                                                        {line.discount_type ===
                                                                        'fixed'
                                                                            ? currency
                                                                            : '%'}
                                                                    </span>
                                                                </div>
                                                            </label>
                                                        </div>

                                                        <label className="text-[11px] font-semibold text-[var(--ac-text-soft)]">
                                                            {text(
                                                                'قاعدة الضريبة (اختياري)',
                                                                'Tax rule (optional)',
                                                            )}

                                                            <Select
                                                                className={
                                                                    financeInput
                                                                    + ' mt-2'
                                                                }
                                                                value={
                                                                    line.tax_rule_id
                                                                    ?? ''
                                                                }
                                                                onChange={
                                                                    event =>
                                                                        selectTaxRule(
                                                                            line,
                                                                            event.target.value,
                                                                        )
                                                                }
                                                            >
                                                                <option value="">
                                                                    {text(
                                                                        'بدون ضريبة',
                                                                        'No tax',
                                                                    )}
                                                                </option>

                                                                {availableTaxRules.map(
                                                                    rule => (
                                                                        <option
                                                                            key={
                                                                                rule.id
                                                                            }
                                                                            value={
                                                                                rule.id
                                                                            }
                                                                        >
                                                                            {rule.name}
                                                                            {' · '}
                                                                            {rule.rate}
                                                                            %
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </Select>
                                                        </label>

                                                        <div className="text-[11px] font-semibold text-[var(--ac-text-soft)]">
                                                            {text(
                                                                'تأثير المخزون',
                                                                'Inventory impact',
                                                            )}

                                                            <label className="mt-2 flex min-h-11 items-center gap-3 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3">
                                                                <input
                                                                    type="checkbox"
                                                                    checked={
                                                                        line.affects_inventory
                                                                    }
                                                                    disabled={
                                                                        ! line.product_id
                                                                    }
                                                                    onChange={
                                                                        event =>
                                                                            changeLine(
                                                                                line.client_id,
                                                                                {
                                                                                    affects_inventory:
                                                                                        event.target.checked,
                                                                                    warehouse_id:
                                                                                        event.target.checked
                                                                                            ? (
                                                                                                line.warehouse_id
                                                                                                ?? defaultWarehouse?.id
                                                                                                ?? null
                                                                                            )
                                                                                            : null,
                                                                                },
                                                                            )
                                                                    }
                                                                />

                                                                <span>
                                                                    {line.affects_inventory
                                                                        ? text(
                                                                            'يؤثر على المخزون',
                                                                            'Affects inventory',
                                                                        )
                                                                        : text(
                                                                            'بدون حركة مخزون',
                                                                            'No stock movement',
                                                                        )}
                                                                </span>
                                                            </label>
                                                        </div>

                                                        {line.affects_inventory ? (
                                                            <label className="text-[11px] font-semibold text-[var(--ac-text-soft)]">
                                                                {text(
                                                                    'المستودع *',
                                                                    'Warehouse *',
                                                                )}

                                                                <Select
                                                                    className={
                                                                        financeInput
                                                                        + ' mt-2'
                                                                    }
                                                                    value={
                                                                        line.warehouse_id
                                                                        ?? ''
                                                                    }
                                                                    onChange={
                                                                        event =>
                                                                            changeLine(
                                                                                line.client_id,
                                                                                {
                                                                                    warehouse_id:
                                                                                        event.target.value
                                                                                            ? Number(
                                                                                                event.target.value,
                                                                                            )
                                                                                            : null,
                                                                                },
                                                                            )
                                                                    }
                                                                >
                                                                    <option value="">
                                                                        {text(
                                                                            'اختر المستودع',
                                                                            'Select warehouse',
                                                                        )}
                                                                    </option>

                                                                    {lookups.warehouses.map(
                                                                        warehouse => (
                                                                            <option
                                                                                key={
                                                                                    warehouse.id
                                                                                }
                                                                                value={
                                                                                    warehouse.id
                                                                                }
                                                                            >
                                                                                {
                                                                                    warehouse.name
                                                                                }
                                                                            </option>
                                                                        ),
                                                                    )}
                                                                </Select>
                                                            </label>
                                                        ) : (
                                                            <div className="rounded-[12px] border border-dashed border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 py-3 text-[10px] leading-5 text-[var(--ac-text-muted)]">
                                                                {text(
                                                                    'المستودع يظهر فقط عندما يكون للبند تأثير على المخزون.',
                                                                    'Warehouse selection appears only when this line affects inventory.',
                                                                )}
                                                            </div>
                                                        )}
                                                    </div>
                                                </details>
                                            </div>
                                            )}
                                        </article>
                                    );
                                },
                            )}

                            <button
                                type="button"
                                className="flex w-full items-center justify-center gap-2 rounded-[14px] border border-dashed border-[var(--ac-accent)]/55 bg-[var(--ac-surface-soft)] px-4 py-3.5 text-xs font-bold text-[var(--ac-accent)] transition hover:border-[var(--ac-accent)] hover:bg-[var(--ac-accent-soft)]"
                                onClick={() =>
                                    setLines(
                                        current => [
                                            ...current,
                                            emptyLine(
                                                warehouseId
                                                    ? Number(
                                                        warehouseId,
                                                    )
                                                    : null,
                                            ),
                                        ],
                                    )
                                }
                            >
                                <Plus size={15} />
                                {text(
                                    'إضافة بند آخر',
                                    'Add another line',
                                )}
                            </button>
                        </div>
                    </FPanel>

                    {warningsDialog && (
                        <ModalPortal>
                            <div className="fixed inset-0 z-[160] flex items-center justify-center bg-black/50 p-4" role="alertdialog" aria-modal="true">
                                <div className="max-h-[88vh] w-full max-w-lg overflow-auto rounded-[22px] border border-amber-300 bg-[var(--ac-surface)] p-5 shadow-2xl">
                                    <div className="flex items-start gap-3">
                                        <AlertTriangle size={22} className="mt-0.5 shrink-0 text-amber-500" />
                                        <div className="min-w-0">
                                            <h3 className="text-base font-bold text-[var(--ac-text)]">
                                                {text('راجع هذه الملاحظات قبل الإصدار', 'Review these points before issuing')}
                                            </h3>
                                            <p className="mt-1 text-xs text-[var(--ac-text-muted)]">
                                                {text('قد تكون صحيحة، لكن لفت النظام انتباهك إليها.', 'They may be correct, but the system noticed them.')}
                                            </p>
                                        </div>
                                    </div>
                                    <ul className="mt-3 space-y-2 text-sm leading-6 text-[var(--ac-text)]">
                                        {reviewWarnings.map((warning, index) => (
                                            <li key={index} className="rounded-[12px] bg-amber-500/10 px-3 py-2">{warning}</li>
                                        ))}
                                    </ul>
                                    <div className="mt-4 flex flex-wrap justify-end gap-2">
                                        <button
                                            type="button"
                                            autoFocus
                                            className="min-h-10 rounded-[12px] border border-[var(--ac-line)] px-4 text-sm font-bold"
                                            onClick={() => setWarningsDialog(null)}
                                        >
                                            {text('رجوع للتعديل', 'Go back and edit')}
                                        </button>
                                        <button
                                            type="button"
                                            className="min-h-10 rounded-[12px] bg-[var(--ac-accent)] px-4 text-sm font-bold text-white"
                                            onClick={() => {
                                                const pending = warningsDialog;

                                                setWarningsDialog(null);
                                                setAcknowledgeWarnings(true);
                                                void save(true, pending.thenPay, true);
                                            }}
                                        >
                                            {text('الأرقام صحيحة، أصدر', 'The numbers are right, issue')}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </ModalPortal>
                    )}

                    <div className="grid items-stretch gap-4 lg:grid-cols-[0.8fr_1fr_1fr]">
                        <FPanel
                            className="h-full"
                            title={text(
                                'الشحن والتكاليف الإضافية',
                                'Shipping & extra costs',
                            )}
                            icon={
                                Truck
                            }
                        >
                            <div className="p-4">
                                <label className="text-xs font-semibold text-[var(--ac-text-soft)]">
                                    {text(
                                        'مصاريف الشحن',
                                        'Shipping amount',
                                    )}

                                    <input
                                        type="number"
                                        min="0"
                                        step="0.0001"
                                        className={
                                            financeInput
                                            + ' mt-2'
                                        }
                                        value={
                                            shippingTotal
                                        }
                                        onChange={
                                            event =>
                                                setShippingTotal(
                                                    event
                                                        .target
                                                        .value,
                                                )
                                        }
                                    />
                                </label>
                            </div>
                        </FPanel>

                        <FPanel
                            className="h-full"
                            title={text(
                                'ملاحظات العميل / المورد',
                                'External notes',
                            )}
                            icon={
                                FileText
                            }
                        >
                            <div className="p-4">
                                <textarea
                                    className={
                                        financeInput
                                        + ' min-h-32 resize-y'
                                    }
                                    value={
                                        notes
                                    }
                                    onChange={
                                        event =>
                                            setNotes(
                                                event
                                                    .target
                                                    .value,
                                            )
                                    }
                                />
                                <MarketplaceInline
                                    slot="form.document.notes"
                                    data={{ total: Math.round(calculated.total * 10000) / 10000, currency, kind }}
                                    onInsert={(inserted, mode) => setNotes(current => mode === 'replace' || current.trim() === '' ? inserted : current.replace(/\s+$/, '') + '\n\n' + inserted)}
                                />
                            </div>
                        </FPanel>

                        <FPanel
                            className="h-full"
                            title={text(
                                'ملاحظات داخلية',
                                'Internal notes',
                            )}
                            icon={
                                FileText
                            }
                        >
                            <div className="p-4">
                                <textarea
                                    className={
                                        financeInput
                                        + ' min-h-32 resize-y'
                                    }
                                    value={
                                        internalNotes
                                    }
                                    onChange={
                                        event =>
                                            setInternalNotes(
                                                event
                                                    .target
                                                    .value,
                                            )
                                    }
                                />
                            </div>
                        </FPanel>
                    </div>
                </div>

                <aside className="space-y-4 xl:sticky xl:top-24 xl:max-h-[calc(100dvh-7rem)] xl:overflow-y-auto xl:pe-1">
                    <FPanel
                        title={
                            sales
                                ? text(
                                    'معلومات العميل',
                                    'Customer',
                                )
                                : text(
                                    'معلومات المورد',
                                    'Supplier',
                                )
                        }
                        icon={
                            Building2
                        }
                    >
                        {selectedParty ? (
                            <div className="space-y-2 p-4 text-xs">
                                <div className="flex items-start gap-3">
                                    <span className="flex size-10 shrink-0 items-center justify-center rounded-[13px] border border-[var(--ac-line)] bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]">
                                        <Building2 size={16} />
                                    </span>
                                    <div className="min-w-0">
                                        <strong className="block truncate text-sm text-[var(--ac-text)]">
                                            {selectedParty.name}
                                        </strong>
                                        <p className="mt-1 text-[10px] text-[var(--ac-text-muted)]">
                                            {sales
                                                ? text('العميل المختار', 'Selected customer')
                                                : text('المورد المختار', 'Selected supplier')}
                                        </p>
                                    </div>
                                </div>

                                <div className="space-y-2 rounded-[13px] border border-[var(--ac-line)] bg-[var(--ac-surface-soft)] p-3">
                                    {selectedParty.email && (
                                        <p className="break-all text-[var(--ac-text-soft)]">
                                            {selectedParty.email}
                                        </p>
                                    )}
                                    {selectedParty.phone && (
                                        <p className="text-[var(--ac-text-soft)]">
                                            {selectedParty.phone}
                                        </p>
                                    )}
                                    {(selectedParty.country_code || selectedParty.region_code) && (
                                        <p className="text-[var(--ac-text-muted)]">
                                            {[selectedParty.country_code, selectedParty.region_code]
                                                .filter(Boolean)
                                                .join(' / ')}
                                        </p>
                                    )}
                                </div>
                            </div>
                        ) : (
                            <div className="p-4">
                                <div className="rounded-[14px] border border-dashed border-[var(--ac-line-strong)] bg-[var(--ac-surface-soft)] px-4 py-6 text-center">
                                    <Building2
                                        size={20}
                                        className="mx-auto text-[var(--ac-text-muted)]"
                                    />
                                    <strong className="mt-2 block text-xs text-[var(--ac-text)]">
                                        {sales
                                            ? text('لم يتم اختيار عميل بعد', 'No customer selected yet')
                                            : text('لم يتم اختيار مورد بعد', 'No supplier selected yet')}
                                    </strong>
                                    <p className="mt-1 text-[10px] leading-5 text-[var(--ac-text-muted)]">
                                        {text(
                                            'اختر الجهة من معلومات الفاتورة لعرض بيانات التواصل هنا.',
                                            'Choose a Party from the invoice information to show its contact details here.',
                                        )}
                                    </p>
                                </div>
                            </div>
                        )}
                    </FPanel>

                    <FPanel
                        title={text(
                            'ملخص الفاتورة',
                            'Invoice summary',
                        )}
                        icon={
                            FileText
                        }
                    >
                        <div className="space-y-3 p-4 text-xs">
                            <div className="flex justify-between gap-4">
                                <span className="text-[var(--ac-text-muted)]">
                                    {text(
                                        'المجموع الفرعي',
                                        'Subtotal',
                                    )}
                                </span>

                                <strong>
                                    <Money
                                        value={
                                            calculated.subtotal
                                        }
                                        currency={
                                            currency
                                        }
                                    />
                                </strong>
                            </div>

                            <div className="flex justify-between gap-4">
                                <span className="text-[var(--ac-text-muted)]">
                                    {text(
                                        'إجمالي الخصم',
                                        'Discount',
                                    )}
                                </span>

                                <strong className="text-red-500">
                                    -
                                    <Money
                                        value={
                                            calculated.discount
                                        }
                                        currency={
                                            currency
                                        }
                                    />
                                </strong>
                            </div>

                            <div className="flex justify-between gap-4">
                                <span className="text-[var(--ac-text-muted)]">
                                    {text(
                                        'الضريبة',
                                        'Tax',
                                    )}
                                </span>

                                <strong>
                                    <Money
                                        value={
                                            calculated.tax
                                        }
                                        currency={
                                            currency
                                        }
                                    />
                                </strong>
                            </div>

                            <div className="flex justify-between gap-4">
                                <span className="text-[var(--ac-text-muted)]">
                                    {text(
                                        'الشحن',
                                        'Shipping',
                                    )}
                                </span>

                                <strong>
                                    <Money
                                        value={
                                            shippingTotal
                                        }
                                        currency={
                                            currency
                                        }
                                    />
                                </strong>
                            </div>

                            <div className="space-y-2 rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-surface-soft)] p-3">
                                <div className="flex items-center justify-between gap-2">
                                    <strong className="text-[11px] text-[var(--ac-text)]">
                                        {text(
                                            'خصم عام على الفاتورة كلها',
                                            'Invoice-wide discount',
                                        )}
                                    </strong>

                                    <div
                                        role="group"
                                        aria-label={text('نوع الخصم', 'Discount type')}
                                        className="inline-flex rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-0.5"
                                    >
                                        {(['percent', 'fixed'] as const).map(option => (
                                            <button
                                                key={option}
                                                type="button"
                                                onClick={() => setDocDiscountType(option)}
                                                className={[
                                                    'h-7 min-w-9 rounded-[8px] px-2 text-[11px] font-bold transition',
                                                    docDiscountType === option
                                                        ? 'bg-[var(--ac-accent-solid)] text-[var(--ac-accent-solid-text)]'
                                                        : 'text-[var(--ac-text-muted)]',
                                                ].join(' ')}
                                            >
                                                {option === 'percent' ? '%' : currency}
                                            </button>
                                        ))}
                                    </div>
                                </div>

                                <input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    aria-label={text('قيمة الخصم العام', 'Invoice discount value')}
                                    className={financeInput}
                                    value={docDiscountValue}
                                    onChange={event => setDocDiscountValue(event.target.value)}
                                />

                                <p className="text-[10px] leading-5 text-[var(--ac-text-muted)]">
                                    {text(
                                        'يُوزَّع تلقائياً على البنود حسب قيمتها، فلا حاجة لإدخال خصم لكل صنف.',
                                        'Spread over the lines by value, so no per-line discount is needed.',
                                    )}
                                </p>
                            </div>

                            <div className="mt-3 border-t border-[var(--ac-line-strong)] pt-4">
                                <div className="flex items-end justify-between gap-4">
                                    <span className="font-bold text-[var(--ac-text)]">
                                        {text(
                                            'الإجمالي الكلي',
                                            'Grand total',
                                        )}
                                    </span>

                                    <strong className="text-xl text-[var(--ac-accent)]">
                                        <Money
                                            value={
                                                calculated.total
                                            }
                                            currency={
                                                currency
                                            }
                                        />
                                    </strong>
                                </div>
                            </div>
                        </div>
                    </FPanel>

                    <FPanel
                        title={sales
                            ? text('قبض مع الفاتورة', 'Receipt with invoice')
                            : text('دفعة مع الفاتورة', 'Payment with invoice')}
                        icon={Banknote}
                    >
                        <div className="space-y-3 p-4 text-xs">
                            <button
                                type="button"
                                role="switch"
                                aria-checked={payOn}
                                onClick={() => setPayOn(value => ! value)}
                                className="flex w-full items-center justify-between gap-3 text-start"
                            >
                                <span>
                                    <strong className="block text-[var(--ac-text)]">
                                        {sales
                                            ? text('تسجيل قبض الآن', 'Record a receipt now')
                                            : text('تسجيل دفعة الآن', 'Record a payment now')}
                                    </strong>
                                    <span className="text-[10px] text-[var(--ac-text-muted)]">
                                        {text(
                                            'اختياري · بتاريخ الفاتورة · يُسجَّل عند الإصدار',
                                            'Optional · dated like the invoice · recorded on issue',
                                        )}
                                    </span>
                                </span>

                                <span
                                    className={[
                                        'relative h-6 w-11 shrink-0 rounded-full transition',
                                        payOn ? 'bg-[var(--ac-accent-solid)]' : 'bg-[var(--ac-line-strong)]',
                                    ].join(' ')}
                                >
                                    <span
                                        className={[
                                            'absolute top-0.5 size-5 rounded-full bg-white shadow transition-all',
                                            payOn ? 'start-[1.375rem]' : 'start-0.5',
                                        ].join(' ')}
                                    />
                                </span>
                            </button>

                            {payOn && (
                                <div className="space-y-3 rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-surface-soft)] p-3">
                                    {! partyId && (
                                        <p className="text-amber-600">
                                            {sales
                                                ? text('اختر العميل أولاً لتسجيل القبض.', 'Choose the customer first.')
                                                : text('اختر المورد أولاً لتسجيل الدفعة.', 'Choose the supplier first.')}
                                        </p>
                                    )}

                                    <p className="text-[10px] text-[var(--ac-text-muted)]">
                                        {text('تاريخ الدفعة: ', 'Payment date: ')}
                                        <strong className="text-[var(--ac-text)]">{selectedIssueDate}</strong>
                                        {text(' (تاريخ الفاتورة)', ' (invoice date)')}
                                    </p>

                                    <div className="flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            onClick={() => setPayMode('invoice')}
                                            className={payMode === 'invoice' ? financePrimary : financeButton}
                                        >
                                            {text('هذه الفاتورة فقط', 'This invoice only')}
                                        </button>

                                        {payment.oldTotal > 0 && (
                                            <button
                                                type="button"
                                                onClick={() => setPayMode('all')}
                                                className={payMode === 'all' ? financePrimary : financeButton}
                                            >
                                                {text('+ المستحق السابق', '+ previous balance')}
                                            </button>
                                        )}
                                    </div>

                                    <label className="block font-semibold text-[var(--ac-text-soft)]">
                                        {sales ? text('المبلغ المقبوض', 'Amount received') : text('المبلغ المدفوع', 'Amount paid')}
                                        <input
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            className={financeInput + ' mt-1'}
                                            value={
                                                payMode === 'custom'
                                                    ? payAmount
                                                    : payment.raw.toFixed(2)
                                            }
                                            onChange={event => {
                                                setPayMode('custom');
                                                setPayAmount(event.target.value);
                                            }}
                                        />
                                    </label>

                                    <div className="overflow-hidden rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)]">
                                        <div className="flex items-center justify-between gap-2 border-b border-[var(--ac-line)] px-3 py-2">
                                            <span className="font-semibold">{text('هذه الفاتورة', 'This invoice')}</span>
                                            <strong><Money value={payment.forInvoice} currency={currency} /></strong>
                                        </div>

                                        {payment.old.length > 1 && (
                                            <label className="flex cursor-pointer items-center gap-2 border-b border-[var(--ac-line)] bg-[var(--ac-surface-soft,transparent)] px-3 py-2 font-semibold">
                                                <input
                                                    type="checkbox"
                                                    checked={payment.old.every(row => ! row.skipped)}
                                                    ref={element => {
                                                        if (element) {
                                                            const skippedCount = payment.old.filter(row => row.skipped).length;

                                                            element.indeterminate = skippedCount > 0 && skippedCount < payment.old.length;
                                                        }
                                                    }}
                                                    onChange={event => {
                                                        const ids = payment.old.map(row => row.invoice.id);

                                                        setSkippedInvoices(current =>
                                                            event.target.checked
                                                                ? current.filter(id => ! ids.includes(id))
                                                                : Array.from(new Set([...current, ...ids])),
                                                        );
                                                    }}
                                                />
                                                {text('تحديد الكل', 'Select all')}
                                            </label>
                                        )}

                                        {payment.old.map(row => (
                                            <label
                                                key={row.invoice.id}
                                                className={[
                                                    'flex items-center justify-between gap-2 border-b border-[var(--ac-line)] px-3 py-2',
                                                    row.skipped ? 'opacity-50' : '',
                                                ].join(' ')}
                                            >
                                                <span className="flex min-w-0 items-center gap-2">
                                                    <input
                                                        type="checkbox"
                                                        checked={! row.skipped}
                                                        onChange={() => {
                                                            setSkippedInvoices(current =>
                                                                current.includes(row.invoice.id)
                                                                    ? current.filter(id => id !== row.invoice.id)
                                                                    : [...current, row.invoice.id],
                                                            );
                                                        }}
                                                    />
                                                    <span className="min-w-0">
                                                        <span className="block truncate font-semibold">{row.invoice.number}</span>
                                                        <span className="text-[10px] text-[var(--ac-text-muted)]">
                                                            {text('رصيد ', 'Balance ')}
                                                            <Money value={Number(row.invoice.balance_due) || 0} currency={currency} />
                                                        </span>
                                                    </span>
                                                </span>

                                                <strong className={row.applied > 0 ? 'text-emerald-600' : 'text-[var(--ac-text-muted)]'}>
                                                    {row.applied > 0
                                                        ? <Money value={row.applied} currency={currency} />
                                                        : '—'}
                                                </strong>
                                            </label>
                                        ))}

                                        {payment.credit > 0.00005 && (
                                            <div className="flex items-center justify-between gap-2 bg-amber-500/10 px-3 py-2 text-amber-700">
                                                <span>
                                                    {sales
                                                        ? text('رصيد دائن للعميل', 'Customer credit')
                                                        : text('رصيد دائن لدى المورد', 'Supplier credit')}
                                                </span>
                                                <strong><Money value={payment.credit} currency={currency} /></strong>
                                            </div>
                                        )}
                                    </div>

                                    <label className="block font-semibold text-[var(--ac-text-soft)]">
                                        {text('طريقة الدفع', 'Method')}
                                        <Select
                                            className={financeInput + ' mt-1'}
                                            value={payMethod}
                                            onChange={event => setPayMethod(event.target.value)}
                                        >
                                            {payMethodChoices.map(([value, label]) => (
                                                <option key={value} value={value}>{label}</option>
                                            ))}
                                            <option value="check">
                                                {sales ? text('شيك', 'Check') : text('شيك (من شيكاتي أو جديد)', 'Check (on hand or new)')}
                                            </option>
                                        </Select>
                                    </label>

                                    {! sales && payMethod === 'check' && (
                                        <label className="block font-semibold text-[var(--ac-text-soft)]">
                                            {text('الشيك', 'Check')}
                                            <Select
                                                className={financeInput + ' mt-1'}
                                                value={endorsedId}
                                                onChange={event => {
                                                    const value = event.target.value;
                                                    const cheque = chequesOnHand.find(item => String(item.id) === value);

                                                    setEndorsedId(value);

                                                    if (cheque) {
                                                        setPayMode('custom');
                                                        setPayAmount(String(Number(cheque.amount)));
                                                    }
                                                }}
                                            >
                                                <option value="">{text('شيك جديد (أكتب بياناته)', 'New check (enter details)')}</option>
                                                {chequesOnHand
                                                    .filter(cheque => (cheque.check_due_date ?? '') >= selectedIssueDate)
                                                    .map(cheque => (
                                                        <option key={cheque.id} value={cheque.id}>
                                                            {(cheque.check_number || cheque.number) + ' — ' + (cheque.party_name ?? '') + ' — ' + text('يستحق ', 'due ') + (cheque.check_due_date ?? '') + ' — ' + Number(cheque.amount).toFixed(2)}
                                                        </option>
                                                    ))}
                                            </Select>
                                            <span className="mt-1 block text-[10px] font-normal text-[var(--ac-text-muted)]">
                                                {text(
                                                    'شيكات استلمتها من زبائن وما زالت عندك، يستحق كل منها بعد تاريخ الفاتورة. يُدفع مبلغ الشيك كاملاً.',
                                                    'Checks received from customers still on hand, due after the invoice date. The full check amount is paid.',
                                                )}
                                            </span>
                                        </label>
                                    )}

                                    {payMethod === 'check' && ! endorsedId && (
                                        <div className="grid grid-cols-2 gap-2">
                                            <label className="block font-semibold text-[var(--ac-text-soft)]">
                                                {text('رقم الشيك', 'Check number')}
                                                <input className={financeInput + ' mt-1'} dir="ltr" value={payCheckNo} onChange={event => setPayCheckNo(event.target.value)} />
                                            </label>
                                            <label className="col-span-2 block font-semibold text-[var(--ac-text-soft)]">
                                                {text('البنك (يميّز شيكين بنفس الرقم من بنكين)', 'Bank (tells apart two checks with the same number)')}
                                                <input className={financeInput + ' mt-1'} value={payCheckBank} onChange={event => setPayCheckBank(event.target.value)} />
                                            </label>
                                            <label className="block font-semibold text-[var(--ac-text-soft)]">
                                                {text('تاريخ الاستحقاق', 'Due date')}
                                                <input type="date" className={financeInput + ' mt-1'} dir="ltr" min="2000-01-01" value={payCheckDue} onChange={event => setPayCheckDue(event.target.value)} />
                                            </label>
                                        </div>
                                    )}

                                    {payExtra.map((part, index) => (
                                        <div key={part.key} className="rounded-[12px] border border-dashed border-[var(--ac-line)] p-2.5">
                                            <div className="mb-2 flex items-center justify-between font-bold text-[var(--ac-text-muted)]">
                                                <span>{text('دفعة إضافية ' + String(index + 2), 'Extra payment ' + String(index + 2))}</span>
                                                <button type="button" aria-label={text('حذف الدفعة', 'Remove payment')} className="p-1 text-red-500" onClick={() => setPayExtra(current => current.filter(other => other.key !== part.key))}>
                                                    <Trash2 size={14} />
                                                </button>
                                            </div>
                                            <div className="grid grid-cols-2 gap-2">
                                                <label className="block font-semibold text-[var(--ac-text-soft)]">
                                                    {text('الطريقة', 'Method')}
                                                    <Select
                                                        className={financeInput + ' mt-1'}
                                                        value={part.method}
                                                        onChange={event => setPayExtra(current => current.map(other => (other.key === part.key ? { ...other, method: event.target.value, endorsedId: '' } : other)))}
                                                    >
                                                        {payMethodChoices.map(([value, label]) => (
                                                            <option key={value} value={value}>{label}</option>
                                                        ))}
                                                        <option value="check">{text('شيك', 'Check')}</option>
                                                    </Select>
                                                </label>
                                                <label className="block font-semibold text-[var(--ac-text-soft)]">
                                                    {text('المبلغ', 'Amount')}
                                                    <input type="number" min="0" step="0.01" className={financeInput + ' mt-1'} value={part.amount} onChange={event => setPayExtra(current => current.map(other => (other.key === part.key ? { ...other, amount: event.target.value } : other)))} />
                                                </label>
                                                {part.method === 'check' && ! sales && (
                                                    <label className="col-span-2 block font-semibold text-[var(--ac-text-soft)]">
                                                        {text('شيك من شيكاتي (تجيير)', 'Check on hand (endorse)')}
                                                        <Select
                                                            className={financeInput + ' mt-1'}
                                                            value={part.endorsedId}
                                                            onChange={event => {
                                                                const cheque = chequesOnHand.find(item => String(item.id) === event.target.value);

                                                                setPayExtra(current => current.map(other => (other.key === part.key
                                                                    ? { ...other, endorsedId: event.target.value, amount: cheque ? String(Number(cheque.amount)) : other.amount }
                                                                    : other)));
                                                            }}
                                                        >
                                                            <option value="">{text('شيك جديد (أكتب بياناته)', 'New check (enter details)')}</option>
                                                            {chequesOnHand
                                                                .filter(cheque => (cheque.check_due_date ?? '') >= selectedIssueDate)
                                                                .filter(cheque => String(cheque.id) !== endorsedId && ! payExtra.some(other => other.key !== part.key && other.endorsedId === String(cheque.id)))
                                                                .map(cheque => (
                                                                    <option key={cheque.id} value={cheque.id}>
                                                                        {(cheque.check_number || cheque.number) + ' — ' + (cheque.party_name ?? '') + ' — ' + text('يستحق ', 'due ') + (cheque.check_due_date ?? '') + ' — ' + Number(cheque.amount).toFixed(2)}
                                                                    </option>
                                                                ))}
                                                        </Select>
                                                    </label>
                                                )}
                                                {part.method === 'check' && ! part.endorsedId && (
                                                    <>
                                                        <label className="block font-semibold text-[var(--ac-text-soft)]">
                                                            {text('رقم الشيك', 'Check number')}
                                                            <input className={financeInput + ' mt-1'} dir="ltr" value={part.checkNo} onChange={event => setPayExtra(current => current.map(other => (other.key === part.key ? { ...other, checkNo: event.target.value } : other)))} />
                                                        </label>
                                                        <label className="col-span-2 block font-semibold text-[var(--ac-text-soft)]">
                                                            {text('البنك', 'Bank')}
                                                            <input className={financeInput + ' mt-1'} value={part.checkBank} onChange={event => setPayExtra(current => current.map(other => (other.key === part.key ? { ...other, checkBank: event.target.value } : other)))} />
                                                        </label>
                                                        <label className="block font-semibold text-[var(--ac-text-soft)]">
                                                            {text('تاريخ الاستحقاق', 'Due date')}
                                                            <input type="date" className={financeInput + ' mt-1'} dir="ltr" min="2000-01-01" value={part.checkDue} onChange={event => setPayExtra(current => current.map(other => (other.key === part.key ? { ...other, checkDue: event.target.value } : other)))} />
                                                        </label>
                                                    </>
                                                )}
                                            </div>
                                        </div>
                                    ))}

                                    <button
                                        type="button"
                                        className={financeButton}
                                        disabled={payExtra.length >= 10}
                                        onClick={() => setPayExtra(current => [...current, { key: Date.now() + current.length, method: 'check', amount: '', endorsedId: '', checkNo: '', checkBank: '', checkDue: '' }])}
                                    >
                                        <Plus size={14} />
                                        {text('دفعة أخرى (نقدي أو شيك)', 'Another payment (cash or check)')}
                                    </button>
                                    {payExtra.length > 0 && (
                                        <p className="text-[11px] text-[var(--ac-text-muted)]">
                                            {text('مجموع الدفعات: ', 'Total payments: ')}<b><Money value={payment.sum} currency={currency} /></b>
                                        </p>
                                    )}

                                    <label className="block font-semibold text-[var(--ac-text-soft)]">
                                        {text('مرجع (اختياري)', 'Reference (optional)')}
                                        <input
                                            className={financeInput + ' mt-1'}
                                            value={payRef}
                                            onChange={event => setPayRef(event.target.value)}
                                        />
                                    </label>

                                    <p className="text-[10px] leading-5 text-[var(--ac-text-muted)]">
                                        {text(
                                            'تُسجَّل الدفعة وتُعتمد تلقائياً عند الضغط على «اعتماد وإصدار». حفظ المسودة لا يسجّل دفعة. للشيكات استخدم «إصدار وتسجيل مقبوض».',
                                            'The payment is recorded and posted when you press Issue. Saving a draft records no payment. For cheques use "Issue and record receipt".',
                                        )}
                                    </p>
                                </div>
                            )}
                        </div>
                    </FPanel>

                    <div className="rounded-[18px] border border-emerald-400/25 bg-emerald-500/10 p-4 text-xs leading-6 text-[var(--ac-text-soft)]">
                        <div className="flex items-center gap-2 font-bold">
                            <Check
                                size={
                                    16
                                }
                            />

                            {text(
                                'حماية من أخطاء الإدخال',
                                'Entry error protection',
                            )}
                        </div>

                        <p className="mt-2">
                            {text(
                                'الفاتورة المصدرة لا يتم تعديلها بصمت. أي خطأ لاحق يُعالج بنسخة تصحيح مرتبطة بالأصل مع سجل تدقيق كامل.',
                                'Issued invoices are never silently rewritten. Later mistakes use a linked correction revision with a complete audit trail.',
                            )}
                        </p>
                    </div>
                </aside>
            </div>
        </div>
    );
}
