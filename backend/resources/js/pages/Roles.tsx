import { PasswordInput } from '@/components/ui/PasswordInput';
import {
    ConfirmDialog,
} from '@/components/feedback/ConfirmDialog';
import {
    AppShell,
} from '@/layouts/AppShell';
import {
    ApiError,
    apiRequest,
} from '@/lib/http';
import {
    useLocale,
} from '@/lib/i18n';
import type {
    AppPageProps,
} from '@/types/app';
import {
    Head,
    usePage,
} from '@inertiajs/react';
import {
    BadgeDollarSign,
    Boxes,
    BriefcaseBusiness,
    Check,
    ChevronDown,
    ContactRound,
    Crown,
    Factory,
    KeyRound,
    Package,
    Pencil,
    Search,
    Settings2,
    ShieldCheck,
    Sparkles,
    UserCog,
    Users,
    Wallet,
    X,
} from 'lucide-react';
import {
    Fragment,
    useEffect,
    useMemo,
    useState,
    type FormEvent,
    type ReactNode,
} from 'react';
import { Select } from '@/components/ui/Select';

type RolesView =
    | 'members'
    | 'assignment'
    | 'roles'
    | 'customization';

type Role = {
    id: number;
    name: string;
    base_role: string;
    permissions: string[];
    is_custom: boolean;
};

type Member = {
    id: number;
    user_id: number;
    role: string;
    workspace_role_id: number | null;
    role_name: string | null;
    access_mode: 'full' | 'custom' | 'built_in';
    effective_permissions: string[];
    permission_count: number;
    full_access: boolean;

    user: {
        name: string;
        email: string;
    };
};

type RolePreset = {
    name_ar: string;
    name_en: string;
    description_ar: string;
    description_en: string;
    category: string;
    permissions: string[];
};

type PermissionCatalogEntry = {
    key: string;
    label_ar: string;
    label_en: string;
    legacy?: string[];
    depends?: string[];
    builtin?: string[];
};

type PermissionCatalogGroup = {
    key: string;
    title_ar: string;
    title_en: string;
    description_ar: string;
    description_en: string;
    icon: string;
    permissions: PermissionCatalogEntry[];
};

type RolesResponse = {
    roles: Role[];
    members: Member[];
    presets: Record<string, RolePreset>;
    permission_keys: string[];
    permission_groups: PermissionCatalogGroup[];
    permission_dependencies: Record<string, string[]>;
};

type PermissionGroup = {
    key: string;
    titleAr: string;
    titleEn: string;
    descriptionAr: string;
    descriptionEn: string;
    icon: typeof Package;
    permissions: string[];
};

const taskPermissionLabels: Record<string, [string, string]> = {
    'tasks.create': ['إنشاء مهام', 'Create tasks'],
    'tasks.view_team': ['عرض مهام القسم', 'View department tasks'],
    'tasks.view_all': ['عرض جميع مهام الشركة', 'View all company tasks'],
    'tasks.assign_team': ['إسناد المهام داخل القسم', 'Assign tasks within department'],
    'tasks.assign_all': ['إسناد المهام لأي موظف', 'Assign tasks to any employee'],
    'tasks.update_team': ['تعديل مهام القسم', 'Edit department tasks'],
    'tasks.update_all': ['تعديل جميع المهام', 'Edit all tasks'],
    'tasks.archive': ['أرشفة المهام', 'Archive tasks'],
    'tasks.reports': ['عرض تقارير المهام', 'View task reports'],
    'tasks.projects_manage': ['إنشاء وإدارة المشاريع', 'Create and manage projects'],
};

const teamPermissionLabels: Record<string, [string, string]> = {
    'teams.view': ['عرض صفحة الفرق والهيكل', 'View teams and hierarchy'],
    'teams.create': ['إنشاء فريق رئيسي', 'Create top-level teams'],
    'teams.update': ['تعديل بيانات الفريق', 'Edit team details'],
    'teams.archive': ['أرشفة الفرق', 'Archive teams'],
    'teams.members.manage': ['إضافة ونقل وإزالة الأعضاء', 'Add, move and remove members'],
    'teams.lead.manage': ['تعيين وتغيير قائد الفريق', 'Assign and change team lead'],
    'teams.projects.manage': ['ربط المشاريع بالفرق', 'Link projects to teams'],
    'teams.subteams.create': ['إنشاء فرق فرعية', 'Create sub-teams'],
    'teams.subteams.manage': ['إدارة الفرق الفرعية', 'Manage sub-teams'],
    'teams.move': ['نقل فريق داخل الشجرة', 'Move a team in the hierarchy'],
    'teams.view_workload': ['عرض عبء العمل والتحليلات', 'View team workload analytics'],
};

const fieldClass =
    'w-full rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-bg)] px-3.5 py-3 text-sm text-[var(--ac-text)] outline-none transition placeholder:text-[var(--ac-text-faint)] hover:border-[var(--ac-line-strong)] focus:border-[var(--ac-accent)] focus:bg-[var(--ac-surface)] focus:ring-4 focus:ring-[var(--ac-accent)]/10';

const secondaryButton =
    'inline-flex min-h-10 items-center justify-center gap-2 rounded-[13px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-4 text-sm font-semibold text-[var(--ac-text)] transition hover:border-[var(--ac-line-strong)] hover:bg-[var(--ac-surface-soft)] disabled:cursor-not-allowed disabled:opacity-40';

const primaryButton =
    'inline-flex min-h-10 items-center justify-center gap-2 rounded-[13px] bg-[var(--ac-accent-solid)] px-5 text-sm font-semibold text-[var(--ac-accent-solid-text)] transition hover:bg-[var(--ac-accent-hover)] disabled:cursor-not-allowed disabled:opacity-40';

const groups: PermissionGroup[] = [
    {
        key: 'tasks',
        titleAr: 'إدارة المهام والمشاريع',
        titleEn: 'Tasks & Projects',
        descriptionAr: 'إنشاء المهام ونطاق عرضها وإسنادها وتعديلها والتقارير.',
        descriptionEn: 'Task creation, visibility scope, assignment, editing and reports.',
        icon: Package,
        permissions: Object.keys(taskPermissionLabels),
    },
    {
        key: 'teams',
        titleAr: 'الفرق والهيكل التنظيمي',
        titleEn: 'Teams & Hierarchy',
        descriptionAr: 'صلاحيات مستقلة لإنشاء الفرق والفرق الفرعية والأعضاء والقادة والمشاريع.',
        descriptionEn: 'Granular authority for teams, sub-teams, members, leaders and linked projects.',
        icon: Users,
        permissions: Object.keys(teamPermissionLabels),
    },
    {
        key:
            'products',

        titleAr:
            'المنتجات والخدمات',

        titleEn:
            'Products & Services',

        descriptionAr:
            'المنتجات والخدمات والعمليات المرتبطة بها.',

        descriptionEn:
            'Products, services, and related operations.',

        icon:
            Package,

        permissions: [
            'products.view',
            'products.create',
            'products.update',
            'products.service',
            'products.manage',
            'products.archive',
        ],
    },

    {
        key:
            'parties',

        titleAr:
            'العملاء والموردون',

        titleEn:
            'Customers & Suppliers',

        descriptionAr:
            'إدارة وعرض بيانات العملاء والموردين والعلاقات التجارية.',

        descriptionEn:
            'Customers, suppliers, and business relationships.',

        icon:
            ContactRound,

        permissions: [
            'parties.view',
            'parties.create',
            'parties.update',
            'parties.manage',
            'parties.archive',
        ],
    },

    {
        key:
            'inventory',

        titleAr:
            'المخزون والمستودعات',

        titleEn:
            'Inventory & Warehouses',

        descriptionAr:
            'عرض الأرصدة وإدارة المخزون والمستودعات.',

        descriptionEn:
            'Stock visibility and warehouse management.',

        icon:
            Boxes,

        permissions: [
            'inventory.view',
            'inventory.manage',
        ],
    },

    {
        key:
            'production',

        titleAr:
            'الإنتاج',

        titleEn:
            'Production',

        descriptionAr:
            'عرض وتشغيل وتعديل عمليات الإنتاج.',

        descriptionEn:
            'View and manage production operations.',

        icon:
            Factory,

        permissions: [
            'production.view',
            'production.manage',
        ],
    },

    {
        key:
            'payments',

        titleAr:
            'المصاريف والمدفوعات',

        titleEn:
            'Expenses & Payments',

        descriptionAr:
            'العمليات المالية والمدفوعات والمصاريف.',

        descriptionEn:
            'Financial operations, expenses, and payments.',

        icon:
            Wallet,

        permissions: [
            'payments.view',
            'payments.create',
            'payments.update',
            'payments.record',
            'payments.manage',
        ],
    },

    {
        key:
            'finance',

        titleAr:
            'الفواتير والدفع والتحصيل والضرائب',

        titleEn:
            'Invoices, Cash & Taxes',

        descriptionAr:
            'فواتير البيع والشراء، المقبوضات والمدفوعات، التصحيحات والالتزامات الحكومية.',

        descriptionEn:
            'Sales and purchase invoices, receipts, payments, corrections and government obligations.',

        icon:
            BadgeDollarSign,

        permissions: [
            'finance.sales.view',
            'finance.sales.manage',
            'finance.purchases.view',
            'finance.purchases.manage',
            'finance.cash.view',
            'finance.cash.receive',
            'finance.cash.pay',
            'finance.cash.correct',
            'finance.documents.correct',
            'finance.approvals.review',
            'finance.taxes.view',
            'finance.taxes.manage',
        ],
    },

    {
        key:
            'staff',

        titleAr:
            'الموظفون والموارد البشرية',

        titleEn:
            'Employees & HR',

        descriptionAr:
            'صلاحيات دقيقة على القسم فقط أو على كل موظفي الشركة.',

        descriptionEn:
            'Department-scoped or company-wide employee permissions.',

        icon:
            Users,

        permissions: [
            'staff.team_view',
            'staff.team_manage',
            'staff.team_attendance',
            'staff.team_pay',

            'staff.view',
            'staff.manage',
            'staff.attendance',
            'staff.pay',
            'staff.import',
        ],
    },
];

/**
 * Return a localized label for one permission key.
 */
function permissionLabel(
    permission: string,
    ar: boolean,
    catalogLabels: Record<string, [string, string]> = {},
): string {
    if (catalogLabels[permission]) {
        return catalogLabels[permission][ar ? 0 : 1];
    }
    if (taskPermissionLabels[permission]) {
        return taskPermissionLabels[permission][ar ? 0 : 1];
    }

    if (teamPermissionLabels[permission]) {
        return teamPermissionLabels[permission][ar ? 0 : 1];
    }
    const labels: Record<
        string,
        [string, string]
    > = {
        'products.view': [
            'عرض المنتجات',
            'View products',
        ],

        'products.create': [
            'إضافة منتج',
            'Create products',
        ],

        'products.update': [
            'تعديل المنتجات',
            'Edit products',
        ],

        'products.service': [
            'تسجيل عمليات الخدمة',
            'Record service operations',
        ],

        'products.manage': [
            'إدارة كاملة للمنتجات',
            'Full product management',
        ],

        'products.archive': [
            'أرشفة واستعادة',
            'Archive & restore',
        ],

        'parties.view': [
            'عرض العملاء والموردين',
            'View customers & suppliers',
        ],

        'parties.create': [
            'إضافة عميل أو مورد',
            'Create customer or supplier',
        ],

        'parties.update': [
            'تعديل العملاء والموردين',
            'Edit customers & suppliers',
        ],

        'parties.manage': [
            'إدارة كاملة للعملاء والموردين',
            'Full customer & supplier management',
        ],

        'parties.archive': [
            'أرشفة واستعادة',
            'Archive & restore',
        ],

        'inventory.view': [
            'عرض المخزون',
            'View inventory',
        ],

        'inventory.manage': [
            'إدارة المخزون والمستودعات',
            'Manage inventory',
        ],

        'production.view': [
            'عرض الإنتاج',
            'View production',
        ],

        'production.manage': [
            'تشغيل وإدارة الإنتاج',
            'Manage production',
        ],

        'payments.view': [
            'عرض العمليات المالية',
            'View financial operations',
        ],

        'payments.create': [
            'إضافة عملية مالية',
            'Create financial operation',
        ],

        'payments.update': [
            'تعديل عملية مالية',
            'Edit financial operation',
        ],

        'payments.record': [
            'تسجيل دفعة أو قبض',
            'Record payment',
        ],

        'payments.manage': [
            'إدارة كاملة للعمليات المالية',
            'Full financial operation management',
        ],

        'finance.sales.view': [
            'عرض فواتير البيع',
            'View sales invoices',
        ],

        'finance.sales.manage': [
            'إنشاء وإدارة فواتير البيع',
            'Create & manage sales invoices',
        ],

        'finance.purchases.view': [
            'عرض فواتير الشراء',
            'View purchase invoices',
        ],

        'finance.purchases.manage': [
            'إنشاء وإدارة فواتير الشراء',
            'Create & manage purchase invoices',
        ],

        'finance.cash.view': [
            'عرض المدفوعات والمقبوضات',
            'View payments & receipts',
        ],

        'finance.cash.receive': [
            'تسجيل واعتماد المقبوضات',
            'Record & post receipts',
        ],

        'finance.cash.pay': [
            'تسجيل واعتماد المدفوعات',
            'Record & post payments',
        ],

        'finance.cash.correct': [
            'عكس وتصحيح الحركات النقدية',
            'Reverse & correct cash movements',
        ],

        'finance.documents.correct': [
            'تصحيح الفواتير بعد الإصدار',
            'Correct issued invoices',
        ],

        'finance.approvals.review': [
            'مراجعة واعتماد الموافقات المالية',
            'Review finance approvals',
        ],

        'finance.taxes.view': [
            'عرض الضرائب والمستحقات الحكومية',
            'View taxes & government obligations',
        ],

        'finance.taxes.manage': [
            'إدارة قواعد الضرائب والمستحقات',
            'Manage tax rules & obligations',
        ],

        'staff.team_view': [
            'عرض موظفي قسمي فقط',
            'View my department',
        ],

        'staff.team_manage': [
            'إدارة موظفي قسمي فقط',
            'Manage my department',
        ],

        'staff.team_attendance': [
            'حضور قسمي فقط',
            'Department attendance',
        ],

        'staff.team_pay': [
            'مستحقات قسمي فقط',
            'Department payroll',
        ],

        'staff.view': [
            'عرض جميع الموظفين',
            'View all employees',
        ],

        'staff.manage': [
            'إدارة جميع الموظفين',
            'Manage all employees',
        ],

        'staff.attendance': [
            'حضور كل الشركة',
            'Company attendance',
        ],

        'staff.pay': [
            'مستحقات كل الشركة',
            'Company payroll',
        ],

        'staff.import': [
            'استيراد الموظفين وبياناتهم من Excel/CSV',
            'Import employees and history from Excel/CSV',
        ],
    };

    const label =
        labels[permission];

    if (! label) {
        return permission;
    }

    return ar
        ? label[0]
        : label[1];
}

/**
 * Normalize client-side permission dependencies so the preview matches what
 * the server will persist.
 */
function normalizePermissions(
    input: string[],
    dependencies: Record<string, string[]> = {},
): string[] {
    const permissions =
        new Set(input);

    for (
        const permission of
        Array.from(
            permissions,
        )
    ) {
        const module =
            permission
                .split('.')[0];

        if (
            [
                'products',
                'parties',
                'payments',
            ].includes(
                module,
            )
            && ! permission.endsWith(
                '.view',
            )
        ) {
            permissions.add(
                `${module}.view`,
            );
        }

        if (
            permission ===
            'products.service'
        ) {
            permissions.add(
                'parties.view',
            );
        }

        if (
            permission ===
            'inventory.manage'
        ) {
            permissions.add(
                'inventory.view',
            );

            permissions.add(
                'products.view',
            );
        }

        if (
            permission ===
            'production.view'
        ) {
            permissions.add(
                'inventory.view',
            );

            permissions.add(
                'products.view',
            );
        }

        if (
            permission ===
            'production.manage'
        ) {
            permissions.add(
                'production.view',
            );

            permissions.add(
                'inventory.view',
            );

            permissions.add(
                'products.view',
            );
        }

        if (
            permission ===
            'finance.sales.manage'
        ) {
            permissions.add(
                'finance.sales.view',
            );

            permissions.add(
                'parties.view',
            );

            permissions.add(
                'products.view',
            );
        }

        if (
            permission ===
            'finance.purchases.manage'
        ) {
            permissions.add(
                'finance.purchases.view',
            );

            permissions.add(
                'parties.view',
            );

            permissions.add(
                'products.view',
            );
        }

        if (
            [
                'finance.cash.receive',
                'finance.cash.pay',
                'finance.cash.correct',
            ].includes(
                permission,
            )
        ) {
            permissions.add(
                'finance.cash.view',
            );

            permissions.add(
                'parties.view',
            );

            if (
                permission ===
                'finance.cash.receive'
            ) {
                permissions.add(
                    'finance.sales.view',
                );
            }

            if (
                permission ===
                'finance.cash.pay'
            ) {
                permissions.add(
                    'finance.purchases.view',
                );
            }
        }

        if (
            permission ===
            'finance.documents.correct'
        ) {
            permissions.add(
                'finance.sales.view',
            );

            permissions.add(
                'finance.purchases.view',
            );
        }

        if (
            permission ===
            'finance.taxes.manage'
        ) {
            permissions.add(
                'finance.taxes.view',
            );
        }

        if (
            [
                'staff.manage',
                'staff.attendance',
                'staff.pay',
            ].includes(
                permission,
            )
        ) {
            permissions.add(
                'staff.view',
            );
        }

        if (
            permission ===
            'staff.import'
        ) {
            permissions.add(
                'staff.view',
            );

            permissions.add(
                'staff.manage',
            );
        }

        if (
            [
                'staff.team_manage',
                'staff.team_attendance',
                'staff.team_pay',
            ].includes(
                permission,
            )
        ) {
            permissions.add(
                'staff.team_view',
            );
        }

        if (
            permission.startsWith(
                'teams.',
            )
            && permission !==
                'teams.view'
        ) {
            permissions.add(
                'teams.view',
            );
        }

        if (
            permission ===
            'teams.subteams.create'
        ) {
            permissions.add(
                'teams.create',
            );
        }
    }

    const queue =
        Array.from(
            permissions,
        );

    while (queue.length > 0) {
        const permission =
            queue.shift();

        if (! permission) {
            continue;
        }

        for (
            const dependency of
            dependencies[permission]
            ?? []
        ) {
            if (
                ! permissions.has(
                    dependency,
                )
            ) {
                permissions.add(
                    dependency,
                );
                queue.push(
                    dependency,
                );
            }
        }
    }

    return Array.from(
        permissions,
    );
}

/**
 * Render the active workspace roles page with a clean remount when switching
 * organizations.
 */
export default function RolesPage() {
    const {
        workspace,
    } =
        usePage<AppPageProps>().props;

    return (
        <RoleWorkspace
            key={
                workspace
                    .activeOrganization
                    ?.id
            }
        />
    );
}

/**
 * Roles & permissions without the page chrome, for embedding in Settings.
 */
export function RolesPanel({
    customizationTab,
}: {
    customizationTab?: ReactNode;
}) {
    const {
        workspace,
    } =
        usePage<AppPageProps>().props;

    return (
        <RoleWorkspace
            embedded
            customizationTab={customizationTab}
            key={
                workspace
                    .activeOrganization
                    ?.id
            }
        />
    );
}

/**
 * Render custom roles, employee promotion, and protected Owner information.
 */
function RoleWorkspace({
    embedded = false,
    customizationTab,
}: {
    embedded?: boolean;
    customizationTab?: ReactNode;
}) {
    const locale =
        useLocale();

    const ar =
        locale ===
        'ar';

    const {
        workspace,
    } =
        usePage<AppPageProps>().props;

    const organization =
        workspace
            .activeOrganization;

    const allowed =
        organization?.role ===
        'owner';

    const [
        data,
        setData,
    ] =
        useState<RolesResponse | null>(
            null,
        );

    const permissionIconMap:
        Record<
            string,
            typeof Package
        > = {
            tasks: Package,
            teams: Users,
            products: Package,
            parties: ContactRound,
            inventory: Boxes,
            production: Factory,
            finance: BadgeDollarSign,
            cash: Wallet,
            governance: ShieldCheck,
            reports: BriefcaseBusiness,
            dashboard: Sparkles,
            sparkles: Sparkles,
            operations: BriefcaseBusiness,
            controls: KeyRound,
            audit: ShieldCheck,
            staff: Users,
            collaboration: ContactRound,
            teamspace: Users,
            workspace: KeyRound,
        };

    const permissionGroups =
        useMemo<PermissionGroup[]>(
            () => {
                if (
                    ! data
                        ?.permission_groups
                        ?.length
                ) {
                    return groups;
                }

                return data
                    .permission_groups
                    .map(
                        group => ({
                            key:
                                group.key,
                            titleAr:
                                group.title_ar,
                            titleEn:
                                group.title_en,
                            descriptionAr:
                                group.description_ar,
                            descriptionEn:
                                group.description_en,
                            icon:
                                permissionIconMap[
                                    group.icon
                                ]
                                ?? ShieldCheck,
                            permissions:
                                group
                                    .permissions
                                    .map(
                                        permission =>
                                            permission.key,
                                    ),
                        }),
                    );
            },
            [
                data,
            ],
        );

    const permissionLabels =
        useMemo<
            Record<
                string,
                [string, string]
            >
        >(
            () => {
                const labels:
                    Record<
                        string,
                        [string, string]
                    > = {};

                for (
                    const group of
                    data
                        ?.permission_groups
                    ?? []
                ) {
                    for (
                        const permission of
                        group.permissions
                    ) {
                        labels[
                            permission.key
                        ] = [
                            permission.label_ar,
                            permission.label_en,
                        ];
                    }
                }

                return labels;
            },
            [
                data,
            ],
        );

    const permissionDependencies =
        data
            ?.permission_dependencies
        ?? {};

    const [
        revision,
        setRevision,
    ] =
        useState(
            0,
        );

    const [
        error,
        setError,
    ] =
        useState(
            '',
        );

    const [
        success,
        setSuccess,
    ] =
        useState(
            '',
        );

    const [
        busy,
        setBusy,
    ] =
        useState(
            false,
        );

    const [
        editing,
        setEditing,
    ] =
        useState<Role | null>(
            null,
        );

    const [
        selectedPreset,
        setSelectedPreset,
    ] =
        useState<string | null>(
            null,
        );

    const [
        name,
        setName,
    ] =
        useState(
            '',
        );

    const [
        permissions,
        setPermissions,
    ] =
        useState<string[]>(
            [],
        );

    const [
        presetSearch,
        setPresetSearch,
    ] =
        useState(
            '',
        );

    const [
        showAllPresets,
        setShowAllPresets,
    ] =
        useState(
            false,
        );

    const [
        selectedMemberId,
        setSelectedMemberId,
    ] =
        useState(
            '',
        );

    const [
        selectedRoleId,
        setSelectedRoleId,
    ] =
        useState(
            '',
        );

    const [
        ownerPassword,
        setOwnerPassword,
    ] =
        useState(
            '',
        );

    const [
        promotionConfirmOpen,
        setPromotionConfirmOpen,
    ] =
        useState(
            false,
        );

    const [
        revoking,
        setRevoking,
    ] =
        useState<Member | null>(
            null,
        );

    const [
        workspaceView,
        setWorkspaceView,
    ] =
        useState<RolesView>(
            'members',
        );

    const [
        designerExpandedGroups,
        setDesignerExpandedGroups,
    ] =
        useState<string[]>(
            [
                'finance',
            ],
        );

    const copy =
        ar
            ? {
                  title:
                      'الأدوار والصلاحيات',

                  subtitle:
                      'راجع كل مستخدم وصلاحياته الفعلية، ثم أنشئ أو عدّل الأدوار وعيّنها من نفس المكان.',


                  ownerTitle:
                      'مالك مساحة العمل',

                  ownerDescription:
                      'الـ Owner منفصل عن أدوار الموظفين ويمتلك وصولًا كاملًا دائمًا.',

                  fullAccess:
                      'وصول كامل',

                  cannotAssignOwner:
                      'لا يمكن ترقية أي موظف إلى Owner من نظام الأدوار.',

                  promotionTitle:
                      'ترقية / تغيير دور الموظف',

                  promotionDescription:
                      'اختر الموظف والدور الجديد، راجع الصلاحيات، ثم أدخل كلمة مرور المالك لاعتماد التغيير.',

                  employee:
                      'الموظف',

                  chooseEmployee:
                      'اختر موظفًا',

                  currentRole:
                      'الدور الحالي',

                  newRole:
                      'الدور الجديد',

                  chooseRole:
                      'اختر الدور الجديد',

                  ownerPassword:
                      'كلمة مرور المالك',

                  passwordHint:
                      'نطلب كلمة مرورك لحماية الترقيات الحساسة.',

                  promotionPreview:
                      'الصلاحيات بعد الترقية',

                  noRoleSelected:
                      'اختر دورًا لعرض صلاحياته.',

                  promote:
                      'اعتماد الترقية',

                  confirmPromotion:
                      'تأكيد ترقية الموظف',

                  promotionSuccess:
                      'تم تحديث دور الموظف بنجاح.',

                  presets:
                      'أدوار جاهزة',

                  presetsHint:
                      'ابدأ بقالب وظيفة حقيقي ثم عدّل الصلاحيات حسب شركتك.',

                  searchPreset:
                      'ابحث عن مدير مالي، رئيس قسم، مدير إنتاج…',

                  roleBuilder:
                      'تصميم الدور',

                  createRole:
                      'دور مخصص جديد',

                  editRole:
                      'تعديل الدور',

                  roleName:
                      'اسم الدور',

                  permissionMatrix:
                      'مصفوفة الصلاحيات',

                  permissionMatrixHint:
                      'كل خيار هنا صلاحية حقيقية يتم التحقق منها من السيرفر.',

                  selected:
                      'صلاحية محددة',

                  selectAll:
                      'تحديد المجموعة',

                  clear:
                      'إلغاء المجموعة',

                  save:
                      'حفظ الدور',

                  cancel:
                      'إلغاء',

                  roleLibrary:
                      'الأدوار المخصصة',

                  noRoles:
                      'لا توجد أدوار مخصصة بعد.',

                  members:
                      'أعضاء مساحة العمل',

                  owner:
                      'Owner',

                  revoke:
                      'إلغاء الوصول',

                  revokeHelp:
                      'سيتم إزالة هذا العضو من مساحة العمل.',

                  permissions:
                      'صلاحيات',

                  departmentScope:
                      'القسم المُدار فقط',

                  allCompany:
                      'كل الشركة',

                  totalTemplates:
                      'قوالب جاهزة',

                  customRoles:
                      'أدوار مخصصة',

                  assignedMembers:
                      'أعضاء بأدوار مخصصة',

                  realPermissions:
                      'صلاحيات فعلية',

                  startCustom:
                      'دور فارغ',

                  failed:
                      'حدث خطأ. يرجى المحاولة مرة أخرى.',

                  ownerOnly:
                      'هذه الصفحة متاحة لمالك مساحة العمل فقط.',
              }
            : {
                  title:
                      'Roles & Permissions',

                  subtitle:
                      'Review every member and their effective access, then create, edit and assign roles from one place.',


                  ownerTitle:
                      'Workspace Owner',

                  ownerDescription:
                      'Owner is separate from employee roles and always retains full access.',

                  fullAccess:
                      'Full access',

                  cannotAssignOwner:
                      'Employees cannot be promoted to Owner through the role system.',

                  promotionTitle:
                      'Promote / Change employee role',

                  promotionDescription:
                      'Choose an employee and a new role, review permissions, then enter the Owner password.',

                  employee:
                      'Employee',

                  chooseEmployee:
                      'Choose employee',

                  currentRole:
                      'Current role',

                  newRole:
                      'New role',

                  chooseRole:
                      'Choose new role',

                  ownerPassword:
                      'Owner password',

                  passwordHint:
                      'Your password is required to protect sensitive role promotions.',

                  promotionPreview:
                      'Permissions after promotion',

                  noRoleSelected:
                      'Choose a role to preview its permissions.',

                  promote:
                      'Confirm promotion',

                  confirmPromotion:
                      'Confirm employee promotion',

                  promotionSuccess:
                      'Employee role updated successfully.',

                  presets:
                      'Role templates',

                  presetsHint:
                      'Start with a practical business role and customize it.',

                  searchPreset:
                      'Search Finance Manager, Department Head…',

                  roleBuilder:
                      'Role designer',

                  createRole:
                      'New custom role',

                  editRole:
                      'Edit role',

                  roleName:
                      'Role name',

                  permissionMatrix:
                      'Permission matrix',

                  permissionMatrixHint:
                      'Every option below is enforced by the server.',

                  selected:
                      'permissions selected',

                  selectAll:
                      'Select group',

                  clear:
                      'Clear group',

                  save:
                      'Save role',

                  cancel:
                      'Cancel',

                  roleLibrary:
                      'Custom roles',

                  noRoles:
                      'No custom roles yet.',

                  members:
                      'Workspace members',

                  owner:
                      'Owner',

                  revoke:
                      'Revoke access',

                  revokeHelp:
                      'This member will be removed from the workspace.',

                  permissions:
                      'permissions',

                  departmentScope:
                      'Managed department only',

                  allCompany:
                      'Entire company',

                  totalTemplates:
                      'Role templates',

                  customRoles:
                      'Custom roles',

                  assignedMembers:
                      'Members with custom roles',

                  realPermissions:
                      'Real permissions',

                  startCustom:
                      'Blank role',

                  failed:
                      'Something went wrong. Please try again.',

                  ownerOnly:
                      'Only the workspace Owner can manage roles.',
              };

    /**
     * Load all role-management metadata.
     */
    useEffect(
        () => {
            if (! allowed) {
                return;
            }

            const controller =
                new AbortController();

            apiRequest<RolesResponse>(
                '/api/workspace-roles',
                {
                    signal:
                        controller.signal,
                },
            )
                .then(
                    setData,
                )
                .catch(
                    failure => {
                        if (
                            controller
                                .signal
                                .aborted
                        ) {
                            return;
                        }

                        setError(
                            failure instanceof
                                ApiError
                                ? failure.message
                                : copy.failed,
                        );
                    },
                );

            return () =>
                controller.abort();
        },
        [
            allowed,
            revision,
            copy.failed,
        ],
    );

    const presets =
        useMemo(
            () =>
                Object.entries(
                    data?.presets
                    ?? {},
                ).filter(
                    ([
                        ,
                        preset,
                    ]) => {
                        const query =
                            presetSearch
                                .trim()
                                .toLowerCase();

                        if (! query) {
                            return true;
                        }

                        return [
                            preset.name_ar,
                            preset.name_en,
                            preset.description_ar,
                            preset.description_en,
                        ]
                            .join(' ')
                            .toLowerCase()
                            .includes(
                                query,
                            );
                    },
                ),
            [
                data,
                presetSearch,
            ],
        );

    const visiblePresets =
        presetSearch.trim()
        || showAllPresets
            ? presets
            : presets.slice(
                0,
                6,
            );

    const ownerMember =
        data?.members.find(
            member =>
                member.role ===
                'owner',
        )
        ?? null;

    const assignableMembers =
        data?.members.filter(
            member =>
                member.role !==
                'owner',
        )
        ?? [];

    const selectedMember =
        assignableMembers.find(
            member =>
                member.id ===
                Number(
                    selectedMemberId,
                ),
        )
        ?? null;

    const selectedRole =
        data?.roles.find(
            role =>
                role.id ===
                Number(
                    selectedRoleId,
                ),
        )
        ?? null;

    const currentSelectedRole =
        selectedMember
            ? data?.roles.find(
                  role =>
                      role.id ===
                      selectedMember
                          .workspace_role_id,
              )
              ?? null
            : null;

    const assignedCustomCount =
        data?.members.filter(
            member =>
                member.workspace_role_id
                !== null,
        ).length
        ?? 0;

    const canPromote =
        Boolean(
            selectedMember
            && selectedRole
            && ownerPassword.trim(),
        );

    /**
     * Return a readable role label for one member.
     */
    function memberRoleLabel(
        member:
            Member | null,
    ): string {
        if (! member) {
            return '—';
        }

        if (
            member.role ===
            'owner'
        ) {
            return copy.owner;
        }

        const customRole =
            data?.roles.find(
                role =>
                    role.id ===
                    member.workspace_role_id,
            );

        if (customRole) {
            return customRole.name;
        }

        const builtin:
            Record<
                string,
                string
            > = ar
                ? {
                      admin:
                          'مدير نظام',

                      manager:
                          'مدير',

                      accountant:
                          'محاسب',

                      employee:
                          'موظف',
                  }
                : {
                      admin:
                          'Admin',

                      manager:
                          'Manager',

                      accountant:
                          'Accountant',

                      employee:
                          'Employee',
                  };

        return builtin[
            member.role
        ]
        ?? member.role;
    }

    /**
     * Reset custom role designer.
     */
    function resetDesigner(): void {
        setEditing(
            null,
        );

        setSelectedPreset(
            null,
        );

        setName(
            '',
        );

        setPermissions(
            [],
        );
    }

    /**
     * Apply a business role preset to the custom role designer.
     */
    function applyPreset(
        key: string,
        preset: RolePreset,
    ): void {
        setEditing(
            null,
        );

        setSelectedPreset(
            key,
        );

        setName(
            ar
                ? preset.name_ar
                : preset.name_en,
        );

        setPermissions(
            normalizePermissions(
                preset.permissions,
                permissionDependencies,
            ),
        );

        window.scrollTo({
            top:
                document.body.scrollHeight > 500
                    ? 400
                    : 0,

            behavior:
                'smooth',
        });
    }

    /**
     * Load one persisted custom role into the designer.
     */
    function editRole(
        role: Role,
    ): void {
        setEditing(
            role,
        );

        setSelectedPreset(
            null,
        );

        setName(
            role.name,
        );

        setPermissions(
            normalizePermissions(
                role.permissions,
                permissionDependencies,
            ),
        );
    }

    /**
     * Toggle one permission while preserving dependent permissions.
     */
    function togglePermission(
        permission: string,
    ): void {
        setPermissions(
            current => {
                if (
                    current.includes(
                        permission,
                    )
                ) {
                    let next =
                        current.filter(
                            item =>
                                item !==
                                permission,
                        );

                    if (
                        permission ===
                        'staff.team_view'
                    ) {
                        next =
                            next.filter(
                                item =>
                                    ! [
                                        'staff.team_manage',
                                        'staff.team_attendance',
                                        'staff.team_pay',
                                    ].includes(
                                        item,
                                    ),
                            );
                    }

                    if (
                        permission ===
                        'staff.view'
                    ) {
                        next =
                            next.filter(
                                item =>
                                    ! [
                                        'staff.manage',
                                        'staff.attendance',
                                        'staff.pay',
                                    ].includes(
                                        item,
                                    ),
                            );
                    }

                    if (
                        permission.endsWith(
                            '.view',
                        )
                        && ! permission.startsWith(
                            'staff.',
                        )
                        && ! permission.startsWith(
                            'finance.',
                        )
                    ) {
                        const module =
                            permission
                                .split('.')[0];

                        next =
                            next.filter(
                                item =>
                                    ! item.startsWith(
                                        `${module}.`,
                                    ),
                            );
                    }

                    if (
                        permission ===
                        'finance.sales.view'
                    ) {
                        next =
                            next.filter(
                                item =>
                                    ! [
                                        'finance.sales.manage',
                                        'finance.cash.receive',
                                        'finance.documents.correct',
                                    ].includes(
                                        item,
                                    ),
                            );
                    }

                    if (
                        permission ===
                        'finance.purchases.view'
                    ) {
                        next =
                            next.filter(
                                item =>
                                    ! [
                                        'finance.purchases.manage',
                                        'finance.cash.pay',
                                        'finance.documents.correct',
                                    ].includes(
                                        item,
                                    ),
                            );
                    }

                    if (
                        permission ===
                        'finance.cash.view'
                    ) {
                        next =
                            next.filter(
                                item =>
                                    ! [
                                        'finance.cash.receive',
                                        'finance.cash.pay',
                                        'finance.cash.correct',
                                    ].includes(
                                        item,
                                    ),
                            );
                    }

                    if (
                        permission ===
                        'finance.taxes.view'
                    ) {
                        next =
                            next.filter(
                                item =>
                                    item !==
                                    'finance.taxes.manage',
                            );
                    }

                    return normalizePermissions(
                        next,
                        permissionDependencies,
                    );
                }

                return normalizePermissions(
                    [
                        ...current,
                        permission,
                    ],
                    permissionDependencies,
                );
            },
        );
    }

    /**
     * Toggle all permissions belonging to one module.
     */
    function toggleGroup(
        group:
            PermissionGroup,
    ): void {
        const allSelected =
            group.permissions.every(
                permission =>
                    permissions.includes(
                        permission,
                    ),
            );

        if (allSelected) {
            setPermissions(
                current =>
                    normalizePermissions(
                        current.filter(
                            permission =>
                                ! group.permissions.includes(
                                    permission,
                                ),
                        ),
                        permissionDependencies,
                    ),
            );

            return;
        }

        setPermissions(
            current =>
                normalizePermissions(
                    [
                        ...current,
                        ...group.permissions,
                    ],
                    permissionDependencies,
                ),
        );
    }

    /**
     * Persist one custom role.
     */
    async function saveRole(
        event:
            FormEvent<HTMLFormElement>,
    ): Promise<void> {
        event.preventDefault();

        if (busy) {
            return;
        }

        setBusy(
            true,
        );

        setError(
            '',
        );

        setSuccess(
            '',
        );

        try {
            await apiRequest(
                editing
                    ? `/api/workspace-roles/${editing.id}`
                    : '/api/workspace-roles',
                {
                    method:
                        editing
                            ? 'PATCH'
                            : 'POST',

                    body:
                        JSON.stringify({
                            name:
                                name.trim(),

                            base_role:
                                'employee',

                            is_custom:
                                true,

                            preset_key:
                                selectedPreset,

                            permissions:
                                normalizePermissions(
                                    permissions,
                                    permissionDependencies,
                                ),
                        }),
                },
            );

            resetDesigner();

            setRevision(
                value =>
                    value
                    + 1,
            );

            setSuccess(
                ar
                    ? 'تم حفظ الدور بنجاح.'
                    : 'Role saved successfully.',
            );
        } catch (failure) {
            setError(
                failure instanceof
                    ApiError
                    ? [
                          failure.message,
                          ...Object.values(
                              failure.errors,
                          ).flat(),
                      ]
                          .filter(
                              Boolean,
                          )
                          .join(' ')
                    : copy.failed,
            );
        } finally {
            setBusy(
                false,
            );
        }
    }

    /**
     * Promote or change one employee role after verifying the current Owner
     * password on the server.
     */
    async function promoteMember(): Promise<void> {
        if (
            ! selectedMember
            || ! selectedRole
            || ! ownerPassword
            || busy
        ) {
            return;
        }

        setBusy(
            true,
        );

        setError(
            '',
        );

        setSuccess(
            '',
        );

        try {
            await apiRequest(
                '/api/workspace-roles/assign',
                {
                    method:
                        'POST',

                    body:
                        JSON.stringify({
                            email:
                                selectedMember
                                    .user
                                    .email,

                            confirmed_user_id:
                                selectedMember
                                    .user_id,

                            workspace_role_id:
                                selectedRole
                                    .id,

                            current_password:
                                ownerPassword,
                        }),
                },
            );

            setPromotionConfirmOpen(
                false,
            );

            setOwnerPassword(
                '',
            );

            setSelectedMemberId(
                '',
            );

            setSelectedRoleId(
                '',
            );

            setRevision(
                value =>
                    value
                    + 1,
            );

            setSuccess(
                copy.promotionSuccess,
            );
        } catch (failure) {
            setPromotionConfirmOpen(
                false,
            );

            setError(
                failure instanceof
                    ApiError
                    ? [
                          failure.message,
                          ...Object.values(
                              failure.errors,
                          ).flat(),
                      ]
                          .filter(
                              Boolean,
                          )
                          .join(' ')
                    : copy.failed,
            );
        } finally {
            setBusy(
                false,
            );
        }
    }

    /**
     * Remove one normal member from the active workspace.
     */
    async function revokeMember(): Promise<void> {
        if (
            ! revoking
            || busy
            || ! organization?.id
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
            await apiRequest(
                `/api/organizations/${organization.id}/memberships/${revoking.id}`,
                {
                    method:
                        'DELETE',
                },
            );

            setRevoking(
                null,
            );

            setRevision(
                value =>
                    value
                    + 1,
            );
        } catch (failure) {
            setError(
                failure instanceof
                    ApiError
                    ? failure.message
                    : copy.failed,
            );
        } finally {
            setBusy(
                false,
            );
        }
    }

    const Shell = embedded ? Fragment : AppShell;

    return (
        <Shell>
            {! embedded && (
                <Head
                    title={
                        copy.title
                    }
                />
            )}

            <main className={embedded ? 'w-full space-y-4' : 'mx-auto w-full max-w-[1640px] space-y-4 px-3 py-4 sm:px-5 lg:px-7'}>
                {! embedded && <header className="rounded-[20px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-5 py-4 sm:px-6">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <div className="flex items-center gap-3">
                            <span className="flex size-10 shrink-0 items-center justify-center rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-bg)] text-[var(--ac-accent)]">
                                <ShieldCheck size={18} />
                            </span>

                            <div>
                                <h1 className="text-xl font-bold tracking-[-0.03em] text-[var(--ac-text)] sm:text-2xl">
                                    {copy.title}
                                </h1>

                                <p className="mt-1 max-w-3xl text-[10px] leading-5 text-[var(--ac-text-muted)] sm:text-xs">
                                    {copy.subtitle}
                                </p>
                            </div>
                        </div>
                    </div>
                </header>}

                {! allowed ? (
                    <div className="rounded-[22px] border border-amber-500/20 bg-amber-500/10 p-5 text-sm text-[var(--ac-text-soft)]">
                        {
                            copy.ownerOnly
                        }
                    </div>
                ) : (
                    <>
                        {error && (
                            <div className="flex items-center justify-between gap-4 rounded-[16px] border border-red-500/20 bg-red-500/10 p-4 text-sm text-red-500">
                                <span>
                                    {
                                        error
                                    }
                                </span>

                                <button
                                    type="button"
                                    onClick={() =>
                                        setError(
                                            '',
                                        )
                                    }
                                >
                                    <X
                                        size={
                                            15
                                        }
                                    />
                                </button>
                            </div>
                        )}

                        {success && (
                            <div className="flex items-center gap-2 rounded-[16px] border border-emerald-500/20 bg-emerald-500/10 p-4 text-sm text-emerald-500">
                                <Check
                                    size={
                                        15
                                    }
                                />

                                {
                                    success
                                }
                            </div>
                        )}

                        <div className={workspaceView === 'customization' ? 'hidden' : 'grid gap-3 sm:grid-cols-2 xl:grid-cols-4'}>
                            <SummaryCard
                                icon={
                                    Sparkles
                                }
                                label={
                                    copy.totalTemplates
                                }
                                value={String(
                                    Object.keys(
                                        data?.presets
                                        ?? {},
                                    ).length,
                                )}
                            />

                            <SummaryCard
                                icon={
                                    ShieldCheck
                                }
                                label={
                                    copy.customRoles
                                }
                                value={String(
                                    data?.roles.length
                                    ?? 0,
                                )}
                            />

                            <SummaryCard
                                icon={
                                    UserCog
                                }
                                label={
                                    copy.assignedMembers
                                }
                                value={String(
                                    assignedCustomCount,
                                )}
                            />

                            <SummaryCard
                                icon={
                                    Crown
                                }
                                label={
                                    copy.realPermissions
                                }
                                value={String(
                                    data?.permission_keys
                                        .length
                                    ?? 0,
                                )}
                            />
                        </div>

                        <nav
                            aria-label={ar ? 'أقسام الصلاحيات' : 'Permission sections'}
                            className="flex flex-wrap gap-1 rounded-[15px] border border-[var(--ac-line)] bg-[var(--ac-bg)] p-1.5"
                        >
                            {([
                                [
                                    'members',
                                    Users,
                                    ar
                                        ? 'الأعضاء والصلاحيات'
                                        : 'Members & access',
                                ],
                                [
                                    'assignment',
                                    UserCog,
                                    ar
                                        ? 'تعيين الأدوار'
                                        : 'Assign roles',
                                ],
                                [
                                    'roles',
                                    ShieldCheck,
                                    ar
                                        ? 'تصميم الأدوار'
                                        : 'Role designer',
                                ],
                                ...(customizationTab
                                    ? [[
                                        'customization',
                                        Settings2,
                                        ar
                                            ? 'تخصيص النظام'
                                            : 'Customization',
                                    ] as const]
                                    : []),
                            ] as const).map(
                                ([
                                    view,
                                    Icon,
                                    label,
                                ]) => (
                                    <button
                                        key={view}
                                        type="button"
                                        onClick={() =>
                                            setWorkspaceView(
                                                view,
                                            )
                                        }
                                        className={[
                                            'inline-flex min-h-10 flex-1 items-center justify-center gap-2 rounded-[11px] px-4 text-[10px] font-bold transition sm:flex-none',
                                            workspaceView ===
                                            view
                                                ? 'bg-[var(--ac-surface)] text-[var(--ac-text)] shadow-[var(--ac-shadow-soft)]'
                                                : 'text-[var(--ac-text-muted)] hover:bg-[var(--ac-surface-soft)] hover:text-[var(--ac-text)]',
                                        ].join(
                                            ' ',
                                        )}
                                    >
                                        <Icon size={13} />
                                        {label}
                                    </button>
                                ),
                            )}
                        </nav>

                        {workspaceView === 'customization' && customizationTab}

                        {workspaceView === 'members' && (
                        <MemberAccessMatrix
                            members={data?.members ?? []}
                            roles={data?.roles ?? []}
                            permissionKeys={data?.permission_keys ?? []}
                            permissionGroups={permissionGroups}
                            permissionLabels={permissionLabels}
                            ar={ar}
                            busy={busy}
                            onEditRole={role => {
                                setWorkspaceView(
                                    'roles',
                                );
                                editRole(
                                    role,
                                );

                                window.requestAnimationFrame(() => {
                                    document
                                        .getElementById('role-designer')
                                        ?.scrollIntoView({
                                            behavior: 'smooth',
                                            block: 'start',
                                        });
                                });
                            }}
                            onAssign={member => {
                                setWorkspaceView(
                                    'assignment',
                                );
                                setSelectedMemberId(
                                    String(member.id),
                                );

                                window.requestAnimationFrame(() => {
                                    document
                                        .getElementById('role-assignment')
                                        ?.scrollIntoView({
                                            behavior: 'smooth',
                                            block: 'start',
                                        });
                                });
                            }}
                            onRevoke={member =>
                                setRevoking(member)
                            }
                        />
                        )}

                        <div
                            className={
                                workspaceView === 'assignment'
                                    ? 'grid gap-5 xl:grid-cols-[320px_minmax(0,1fr)]'
                                    : 'hidden'
                            }
                        >
                            <section className="rounded-[24px] border border-amber-500/20 bg-[var(--ac-surface)] p-5 shadow-[var(--ac-shadow-soft)]">
                                <div className="flex items-center gap-3">
                                    <span className="flex size-12 items-center justify-center rounded-[15px] bg-amber-500/10 text-amber-500">
                                        <Crown
                                            size={
                                                20
                                            }
                                        />
                                    </span>

                                    <div>
                                        <h2 className="font-semibold">
                                            {
                                                copy.ownerTitle
                                            }
                                        </h2>

                                        <p className="mt-1 text-[10px] text-[var(--ac-text-muted)]">
                                            {
                                                copy.ownerDescription
                                            }
                                        </p>
                                    </div>
                                </div>

                                <div className="mt-5 flex items-center gap-3 rounded-[17px] bg-[var(--ac-surface-soft)] p-4">
                                    <span className="flex size-12 shrink-0 items-center justify-center rounded-full bg-[var(--ac-surface)] text-base font-bold">
                                        {ownerMember
                                            ?.user
                                            .name
                                            .charAt(
                                                0,
                                            )
                                            .toUpperCase()
                                            ?? 'O'}
                                    </span>

                                    <div className="min-w-0">
                                        <strong className="block truncate text-sm">
                                            {ownerMember
                                                ?.user
                                                .name
                                            ?? '—'}
                                        </strong>

                                        <p className="mt-1 truncate text-[10px] text-[var(--ac-text-muted)]">
                                            {ownerMember
                                                ?.user
                                                .email
                                            ?? '—'}
                                        </p>

                                        <span className="mt-2 inline-flex items-center gap-1 rounded-full border border-amber-500/20 bg-amber-500/10 px-2.5 py-1 text-[9px] font-bold text-amber-500">
                                            <Crown
                                                size={
                                                    10
                                                }
                                            />

                                            {
                                                copy.fullAccess
                                            }
                                        </span>
                                    </div>
                                </div>

                                <div className="mt-4 rounded-[15px] border border-amber-500/20 bg-amber-500/10 p-4 text-[10px] leading-5 text-[var(--ac-text-soft)]">
                                    {
                                        copy.cannotAssignOwner
                                    }
                                </div>
                            </section>

                            <section id="role-assignment" className="scroll-mt-24 rounded-[24px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5 shadow-[var(--ac-shadow-soft)] sm:p-6">
                                <div className="flex items-start gap-3">
                                    <span className="flex size-11 shrink-0 items-center justify-center rounded-[14px] bg-[var(--ac-accent-soft)] text-[var(--ac-accent-strong)]">
                                        <UserCog
                                            size={
                                                19
                                            }
                                        />
                                    </span>

                                    <div>
                                        <h2 className="text-lg font-semibold">
                                            {
                                                copy.promotionTitle
                                            }
                                        </h2>

                                        <p className="mt-1 text-xs leading-5 text-[var(--ac-text-muted)]">
                                            {
                                                copy.promotionDescription
                                            }
                                        </p>
                                    </div>
                                </div>

                                <div className="mt-6 grid gap-4 md:grid-cols-2">
                                    <label className="text-xs font-semibold">
                                        {
                                            copy.employee
                                        }

                                        <Select
                                            value={
                                                selectedMemberId
                                            }
                                            onChange={event => {
                                                setSelectedMemberId(
                                                    event
                                                        .target
                                                        .value,
                                                );

                                                setSelectedRoleId(
                                                    '',
                                                );
                                            }}
                                            className={`${fieldClass} mt-2`}
                                        >
                                            <option value="">
                                                {
                                                    copy.chooseEmployee
                                                }
                                            </option>

                                            {assignableMembers.map(
                                                member => (
                                                    <option
                                                        key={
                                                            member.id
                                                        }
                                                        value={
                                                            member.id
                                                        }
                                                    >
                                                        {
                                                            member.user.name
                                                        }
                                                        {' — '}
                                                        {
                                                            member.user.email
                                                        }
                                                    </option>
                                                ),
                                            )}
                                        </Select>
                                    </label>

                                    <div>
                                        <p className="text-xs font-semibold">
                                            {
                                                copy.currentRole
                                            }
                                        </p>

                                        <div className="mt-2 flex min-h-[46px] items-center rounded-[14px] border border-[var(--ac-line)] bg-[var(--ac-surface-soft)] px-4 text-sm font-semibold">
                                            {
                                                memberRoleLabel(
                                                    selectedMember,
                                                )
                                            }
                                        </div>
                                    </div>

                                    <label className="text-xs font-semibold">
                                        {
                                            copy.newRole
                                        }

                                        <Select
                                            value={
                                                selectedRoleId
                                            }
                                            onChange={event =>
                                                setSelectedRoleId(
                                                    event
                                                        .target
                                                        .value,
                                                )
                                            }
                                            disabled={
                                                ! selectedMember
                                            }
                                            className={`${fieldClass} mt-2`}
                                        >
                                            <option value="">
                                                {
                                                    copy.chooseRole
                                                }
                                            </option>

                                            {data?.roles.map(
                                                role => (
                                                    <option
                                                        key={
                                                            role.id
                                                        }
                                                        value={
                                                            role.id
                                                        }
                                                    >
                                                        {
                                                            role.name
                                                        }
                                                    </option>
                                                ),
                                            )}
                                        </Select>
                                    </label>

                                    <label className="text-xs font-semibold">
                                        {
                                            copy.ownerPassword
                                        }

                                        <div className="relative mt-2">
                                            <KeyRound
                                                size={
                                                    15
                                                }
                                                className="absolute start-3.5 top-1/2 -translate-y-1/2 text-[var(--ac-text-muted)]"
                                            />

                                            <PasswordInput
                                                autoComplete="current-password"
                                                value={
                                                    ownerPassword
                                                }
                                                onChange={event =>
                                                    setOwnerPassword(
                                                        event
                                                            .target
                                                            .value,
                                                    )
                                                }
                                                className={`${fieldClass} ps-10`}
                                            />
                                        </div>

                                        <span className="mt-1.5 block text-[9px] font-normal text-[var(--ac-text-muted)]">
                                            {
                                                copy.passwordHint
                                            }
                                        </span>
                                    </label>
                                </div>

                                <div className="mt-5 rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface-soft)] p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div>
                                            <p className="text-xs font-semibold">
                                                {
                                                    copy.promotionPreview
                                                }
                                            </p>

                                            {selectedMember && (
                                                <p className="mt-1 text-[9px] text-[var(--ac-text-muted)]">
                                                    {
                                                        selectedMember.user.name
                                                    }
                                                    {' · '}
                                                    {
                                                        memberRoleLabel(
                                                            selectedMember,
                                                        )
                                                    }
                                                    {' → '}
                                                    {
                                                        selectedRole?.name
                                                        ?? '—'
                                                    }
                                                </p>
                                            )}
                                        </div>

                                        {selectedRole && (
                                            <span className="rounded-full bg-[var(--ac-surface)] px-3 py-1.5 text-[9px] font-bold text-[var(--ac-accent)]">
                                                {
                                                    selectedRole.permissions
                                                        .length
                                                }
                                                {' '}
                                                {
                                                    copy.permissions
                                                }
                                            </span>
                                        )}
                                    </div>

                                    {selectedRole ? (
                                        <div className="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                            {permissionGroups.map(
                                                group => {
                                                    const granted =
                                                        group.permissions.filter(
                                                            permission =>
                                                                selectedRole.permissions.includes(
                                                                    permission,
                                                                ),
                                                        );

                                                    if (
                                                        granted.length ===
                                                        0
                                                    ) {
                                                        return null;
                                                    }

                                                    const Icon =
                                                        group.icon;

                                                    return (
                                                        <div
                                                            key={group.key}
                                                            className="flex items-center gap-2.5 rounded-[11px] border border-[var(--ac-line)] bg-[var(--ac-bg)] px-3 py-2.5"
                                                        >
                                                            <span className="flex size-8 shrink-0 items-center justify-center rounded-[9px] bg-[var(--ac-surface-soft)] text-[var(--ac-accent)]">
                                                                <Icon size={13} />
                                                            </span>

                                                            <span className="min-w-0 flex-1">
                                                                <strong className="block truncate text-[9px] text-[var(--ac-text)]">
                                                                    {ar
                                                                        ? group.titleAr
                                                                        : group.titleEn}
                                                                </strong>

                                                                <span className="mt-0.5 block text-[8px] text-[var(--ac-text-muted)]">
                                                                    {granted.length}
                                                                    {' / '}
                                                                    {group.permissions.length}
                                                                </span>
                                                            </span>

                                                            <Check
                                                                size={12}
                                                                className="shrink-0 text-emerald-500"
                                                            />
                                                        </div>
                                                    );
                                                },
                                            )}
                                        </div>
                                    ) : (
                                        <p className="mt-4 text-xs text-[var(--ac-text-muted)]">
                                            {
                                                copy.noRoleSelected
                                            }
                                        </p>
                                    )}
                                </div>

                                <div className="mt-5 flex justify-end">
                                    <button
                                        type="button"
                                        disabled={
                                            ! canPromote
                                            || busy
                                            || (
                                                currentSelectedRole?.id
                                                === selectedRole?.id
                                            )
                                        }
                                        onClick={() =>
                                            setPromotionConfirmOpen(
                                                true,
                                            )
                                        }
                                        className={
                                            primaryButton
                                        }
                                    >
                                        <ShieldCheck
                                            size={
                                                15
                                            }
                                        />

                                        {
                                            copy.promote
                                        }
                                    </button>
                                </div>
                            </section>
                        </div>

                        <section
                            className={
                                workspaceView === 'roles'
                                    ? 'rounded-[20px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5'
                                    : 'hidden'
                            }
                        >
                            <div className="flex flex-wrap items-end justify-between gap-4">
                                <div>
                                    <h2 className="text-lg font-semibold">
                                        {
                                            copy.presets
                                        }
                                    </h2>

                                    <p className="mt-1 text-xs text-[var(--ac-text-muted)]">
                                        {
                                            copy.presetsHint
                                        }
                                    </p>
                                </div>

                                <div className="relative w-full max-w-sm">
                                    <Search
                                        size={
                                            15
                                        }
                                        className="absolute start-3.5 top-1/2 -translate-y-1/2 text-[var(--ac-text-muted)]"
                                    />

                                    <input
                                        value={
                                            presetSearch
                                        }
                                        onChange={event =>
                                            setPresetSearch(
                                                event
                                                    .target
                                                    .value,
                                            )
                                        }
                                        placeholder={
                                            copy.searchPreset
                                        }
                                        className={`${fieldClass} ps-10`}
                                    />
                                </div>
                            </div>

                            <div className="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                                {visiblePresets.map(
                                    ([
                                        key,
                                        preset,
                                    ]) => (
                                        <button
                                            type="button"
                                            key={
                                                key
                                            }
                                            onClick={() =>
                                                applyPreset(
                                                    key,
                                                    preset,
                                                )
                                            }
                                            className={[
                                                'group rounded-[18px] border p-4 text-start transition',
                                                selectedPreset ===
                                                key
                                                    ? 'border-[var(--ac-accent)] bg-[var(--ac-accent-soft)]'
                                                    : 'border-[var(--ac-line)] bg-[var(--ac-bg)] hover:border-[var(--ac-line-strong)] hover:bg-[var(--ac-surface-soft)] hover:text-[var(--ac-text)]',
                                            ].join(
                                                ' ',
                                            )}
                                        >
                                            <div className="flex items-start justify-between gap-3">
                                                <RoleCategoryIcon
                                                    category={
                                                        preset.category
                                                    }
                                                />

                                                <span className="rounded-full bg-[var(--ac-surface)] px-2 py-1 text-[8px] font-bold text-[var(--ac-text-muted)]">
                                                    {
                                                        preset.permissions.length
                                                    }
                                                    {' '}
                                                    {
                                                        copy.permissions
                                                    }
                                                </span>
                                            </div>

                                            <strong className="mt-4 block text-sm">
                                                {ar
                                                    ? preset.name_ar
                                                    : preset.name_en}
                                            </strong>

                                            <p className="mt-2 line-clamp-3 text-[10px] leading-5 text-[var(--ac-text-muted)]">
                                                {ar
                                                    ? preset.description_ar
                                                    : preset.description_en}
                                            </p>
                                        </button>
                                    ),
                                )}

                                <button
                                    type="button"
                                    onClick={
                                        resetDesigner
                                    }
                                    className="flex min-h-[150px] flex-col items-center justify-center rounded-[18px] border border-dashed border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 text-center text-[var(--ac-text)] transition hover:border-[var(--ac-accent)] hover:bg-[var(--ac-accent-soft)]"
                                >
                                    <div className="flex size-11 items-center justify-center rounded-[14px] bg-[var(--ac-accent-soft)]">
                                        <UserCog
                                            size={
                                                18
                                            }
                                        />
                                    </div>

                                    <strong className="mt-3 text-xs">
                                        {
                                            copy.startCustom
                                        }
                                    </strong>
                                </button>
                            </div>

                            {! presetSearch.trim()
                                && presets.length > 6 && (
                                <div className="mt-3 flex justify-center">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setShowAllPresets(
                                                current =>
                                                    ! current,
                                            )
                                        }
                                        className="inline-flex min-h-9 items-center gap-2 rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-bg)] px-3 text-[9px] font-semibold text-[var(--ac-text-soft)] transition hover:border-[var(--ac-line-strong)] hover:text-[var(--ac-text)]"
                                    >
                                        <ChevronDown
                                            size={12}
                                            className={[
                                                'transition-transform',
                                                showAllPresets
                                                    ? 'rotate-180'
                                                    : '',
                                            ].join(' ')}
                                        />
                                        {showAllPresets
                                            ? (
                                                ar
                                                    ? 'عرض أقل'
                                                    : 'Show less'
                                            )
                                            : (
                                                ar
                                                    ? 'عرض كل القوالب'
                                                    : 'Show all templates'
                                            )}
                                        <span className="text-[var(--ac-text-muted)]">
                                            ({presets.length})
                                        </span>
                                    </button>
                                </div>
                            )}
                        </section>

                        <div
                            className={
                                workspaceView === 'roles'
                                    ? 'grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_300px]'
                                    : 'hidden'
                            }
                        >
                            <form
                                id="role-designer"
                                onSubmit={event =>
                                    void saveRole(
                                        event,
                                    )
                                }
                                className="rounded-[24px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5 shadow-[var(--ac-shadow-soft)] sm:p-6"
                            >
                                <fieldset
                                    disabled={
                                        busy
                                    }
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div>
                                            <p className="text-[10px] font-bold uppercase tracking-[0.12em] text-[var(--ac-text-muted)]">
                                                {
                                                    copy.roleBuilder
                                                }
                                            </p>

                                            <h2 className="mt-1 text-lg font-semibold">
                                                {editing
                                                    ? copy.editRole
                                                    : copy.createRole}
                                            </h2>
                                        </div>

                                        <span className="rounded-full bg-[var(--ac-accent-soft)] px-3 py-2 text-[10px] font-semibold text-[var(--ac-accent-strong)]">
                                            {
                                                permissions.length
                                            }
                                            {' '}
                                            {
                                                copy.selected
                                            }
                                        </span>
                                    </div>

                                    <label className="mt-5 block text-xs font-semibold">
                                        {
                                            copy.roleName
                                        }

                                        <input
                                            required
                                            maxLength={
                                                100
                                            }
                                            value={
                                                name
                                            }
                                            onChange={event =>
                                                setName(
                                                    event
                                                        .target
                                                        .value,
                                                )
                                            }
                                            className={`${fieldClass} mt-2`}
                                        />
                                    </label>

                                    <div className="mt-7">
                                        <h3 className="font-semibold">
                                            {
                                                copy.permissionMatrix
                                            }
                                        </h3>

                                        <p className="mt-1 text-xs text-[var(--ac-text-muted)]">
                                            {
                                                copy.permissionMatrixHint
                                            }
                                        </p>
                                    </div>

                                    <div className="mt-4 space-y-3">
                                        {permissionGroups.map(
                                            group => {
                                                const Icon =
                                                    group.icon;

                                                const allSelected =
                                                    group.permissions.every(
                                                        permission =>
                                                            permissions.includes(
                                                                permission,
                                                            ),
                                                    );

                                                const designerExpanded =
                                                    designerExpandedGroups.includes(
                                                        group.key,
                                                    );

                                                return (
                                                    <section
                                                        key={
                                                            group.key
                                                        }
                                                        className="rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-bg)] p-3.5"
                                                    >
                                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                                            <div className="flex items-start gap-3">
                                                                <span className="flex size-10 items-center justify-center rounded-[13px] bg-[var(--ac-surface)] text-[var(--ac-accent-strong)]">
                                                                    <Icon
                                                                        size={
                                                                            17
                                                                        }
                                                                    />
                                                                </span>

                                                                <div>
                                                                    <h4 className="text-sm font-semibold">
                                                                        {ar
                                                                            ? group.titleAr
                                                                            : group.titleEn}
                                                                    </h4>

                                                                    <p className="mt-1 text-[10px] text-[var(--ac-text-muted)]">
                                                                        {ar
                                                                            ? group.descriptionAr
                                                                            : group.descriptionEn}
                                                                    </p>
                                                                </div>
                                                            </div>

                                                            <div className="flex items-center gap-2">
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        setDesignerExpandedGroups(
                                                                            current =>
                                                                                current.includes(
                                                                                    group.key,
                                                                                )
                                                                                    ? current.filter(
                                                                                        key =>
                                                                                            key !==
                                                                                            group.key,
                                                                                    )
                                                                                    : [
                                                                                        ...current,
                                                                                        group.key,
                                                                                    ],
                                                                        )
                                                                    }
                                                                    className="flex size-9 items-center justify-center rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-surface)] text-[var(--ac-text-muted)] transition hover:border-[var(--ac-line-strong)] hover:text-[var(--ac-text)]"
                                                                    aria-label={
                                                                        ar
                                                                            ? 'فتح أو إغلاق المجموعة'
                                                                            : 'Toggle group'
                                                                    }
                                                                    aria-expanded={
                                                                        designerExpanded
                                                                    }
                                                                >
                                                                    <ChevronDown
                                                                        size={13}
                                                                        className={[
                                                                            'transition-transform',
                                                                            designerExpanded
                                                                                ? 'rotate-180'
                                                                                : '',
                                                                        ].join(' ')}
                                                                    />
                                                                </button>

                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        toggleGroup(
                                                                            group,
                                                                        )
                                                                    }
                                                                    className="rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 py-2 text-[9px] font-semibold text-[var(--ac-text-soft)] transition hover:border-[var(--ac-line-strong)] hover:text-[var(--ac-text)]"
                                                                >
                                                                    {allSelected
                                                                        ? copy.clear
                                                                        : copy.selectAll}
                                                                </button>
                                                            </div>
                                                        </div>

                                                        {designerExpanded
                                                            && group.key ===
                                                            'teams' && (
                                                            <div className="mt-4 grid gap-2 sm:grid-cols-3">
                                                                <div className="rounded-[13px] border border-dashed border-[var(--ac-line)] bg-[var(--ac-surface)] p-3 text-[9px] text-[var(--ac-text-muted)]">
                                                                    <strong className="block text-[var(--ac-text)]">
                                                                        {ar ? 'نطاق القسم' : 'Department scope'}
                                                                    </strong>
                                                                    {ar
                                                                        ? 'مدير القسم يدير الفرق الموجودة داخل قسمه فقط.'
                                                                        : 'Department managers act only on teams inside their department.'}
                                                                </div>

                                                                <div className="rounded-[13px] border border-dashed border-[var(--ac-line)] bg-[var(--ac-surface)] p-3 text-[9px] text-[var(--ac-text-muted)]">
                                                                    <strong className="block text-[var(--ac-text)]">
                                                                        {ar ? 'نطاق قائد الفريق' : 'Team lead scope'}
                                                                    </strong>
                                                                    {ar
                                                                        ? 'قائد الفريق يرى فريقه والفرق المتفرعة تحته ضمن الصلاحيات الممنوحة.'
                                                                        : 'A team lead is scoped to their team and descendant teams.'}
                                                                </div>

                                                                <div className="rounded-[13px] border border-dashed border-[var(--ac-line)] bg-[var(--ac-surface)] p-3 text-[9px] text-[var(--ac-text-muted)]">
                                                                    <strong className="block text-[var(--ac-text)]">
                                                                        {ar ? 'الشركة كاملة' : 'Company-wide'}
                                                                    </strong>
                                                                    {ar
                                                                        ? 'المالك والإدارة العليا يمكنهم العمل على كامل شجرة الفرق.'
                                                                        : 'Owner and company-wide authority can manage the full team tree.'}
                                                                </div>
                                                            </div>
                                                        )}

                                                        {designerExpanded
                                                            && group.key ===
                                                            'staff' && (
                                                            <div className="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                                                <div className="rounded-[13px] border border-dashed border-[var(--ac-line)] bg-[var(--ac-surface)] p-3 text-[9px] text-[var(--ac-text-muted)]">
                                                                    <strong className="block text-[var(--ac-text)]">
                                                                        {ar ? 'النظرة العامة والدليل' : 'Overview & directory'}
                                                                    </strong>
                                                                    {ar
                                                                        ? 'staff.team_view يعرض موظفي القسم فقط، وstaff.view يعرض كل موظفي الشركة.'
                                                                        : 'staff.team_view is department-scoped; staff.view covers the full company.'}
                                                                </div>

                                                                <div className="rounded-[13px] border border-dashed border-[var(--ac-line)] bg-[var(--ac-surface)] p-3 text-[9px] text-[var(--ac-text-muted)]">
                                                                    <strong className="block text-[var(--ac-text)]">
                                                                        {ar ? 'صفحة الحضور' : 'Attendance page'}
                                                                    </strong>
                                                                    {ar
                                                                        ? 'تحتاج staff.team_attendance للقسم أو staff.attendance لكل الشركة.'
                                                                        : 'Requires staff.team_attendance for a department or staff.attendance company-wide.'}
                                                                </div>

                                                                <div className="rounded-[13px] border border-dashed border-[var(--ac-line)] bg-[var(--ac-surface)] p-3 text-[9px] text-[var(--ac-text-muted)]">
                                                                    <strong className="block text-[var(--ac-text)]">
                                                                        {ar ? 'الرواتب والمستحقات' : 'Payroll & balances'}
                                                                    </strong>
                                                                    {ar
                                                                        ? 'الأرقام المالية تظهر فقط مع staff.team_pay أو staff.pay.'
                                                                        : 'Financial employee totals require staff.team_pay or staff.pay.'}
                                                                </div>

                                                                <div className="rounded-[13px] border border-dashed border-[var(--ac-line)] bg-[var(--ac-surface)] p-3 text-[9px] text-[var(--ac-text-muted)]">
                                                                    <strong className="block text-[var(--ac-text)]">
                                                                        {ar ? 'إدارة الملفات' : 'Profile management'}
                                                                    </strong>
                                                                    {ar
                                                                        ? 'التعديل والإضافة يحتاجان staff.team_manage أو staff.manage حسب النطاق.'
                                                                        : 'Creating and editing profiles requires staff.team_manage or staff.manage for the relevant scope.'}
                                                                </div>
                                                            </div>
                                                        )}

                                                        <div
                                                            className={
                                                                designerExpanded
                                                                    ? 'mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3'
                                                                    : 'hidden'
                                                            }
                                                        >
                                                            {group.permissions.map(
                                                                permission => {
                                                                    const checked =
                                                                        permissions.includes(
                                                                            permission,
                                                                        );

                                                                    const departmentScoped =
                                                                        permission.startsWith(
                                                                            'staff.team_',
                                                                        );

                                                                    return (
                                                                        <button
                                                                            type="button"
                                                                            key={
                                                                                permission
                                                                            }
                                                                            aria-pressed={
                                                                                checked
                                                                            }
                                                                            onClick={() =>
                                                                                togglePermission(
                                                                                    permission,
                                                                                )
                                                                            }
                                                                            className={[
                                                                                'flex min-h-12 items-center gap-3 rounded-[13px] border px-3 py-2.5 text-start text-[10px] transition',
                                                                                checked
                                                                                    ? 'border-[var(--ac-accent)] bg-[var(--ac-accent-soft)] font-semibold text-[var(--ac-accent)] shadow-sm'
                                                                                    : 'border-[var(--ac-line)] bg-[var(--ac-surface)]/60 text-[var(--ac-text-soft)] hover:border-[var(--ac-line-strong)] hover:bg-[var(--ac-surface-soft)] hover:text-[var(--ac-text)]',
                                                                            ].join(
                                                                                ' ',
                                                                            )}
                                                                        >
                                                                            <span
                                                                                className={[
                                                                                    'flex size-5 shrink-0 items-center justify-center rounded-[6px] border',
                                                                                    checked
                                                                                        ? 'border-[var(--ac-accent)] bg-[var(--ac-accent-strong)] text-white'
                                                                                        : 'border-[var(--ac-line)]',
                                                                                ].join(
                                                                                    ' ',
                                                                                )}
                                                                            >
                                                                                {checked && (
                                                                                    <Check
                                                                                        size={
                                                                                            12
                                                                                        }
                                                                                    />
                                                                                )}
                                                                            </span>

                                                                            <span className="min-w-0 flex-1">
                                                                                {
                                                                                    permissionLabel(
                                                                                        permission,
                                                                                        ar,
                                                                                        permissionLabels,
                                                                                    )
                                                                                }

                                                                                {departmentScoped && (
                                                                                    <small className="mt-0.5 block text-[8px] font-normal text-[var(--ac-text-muted)]">
                                                                                        {
                                                                                            copy.departmentScope
                                                                                        }
                                                                                    </small>
                                                                                )}
                                                                            </span>
                                                                        </button>
                                                                    );
                                                                },
                                                            )}
                                                        </div>
                                                    </section>
                                                );
                                            },
                                        )}
                                    </div>

                                    <div className="mt-6 flex flex-wrap justify-end gap-2 border-t border-[var(--ac-line)] pt-5">
                                        {editing && (
                                            <button
                                                type="button"
                                                onClick={
                                                    resetDesigner
                                                }
                                                className={
                                                    secondaryButton
                                                }
                                            >
                                                {
                                                    copy.cancel
                                                }
                                            </button>
                                        )}

                                        <button
                                            type="submit"
                                            disabled={
                                                ! name.trim()
                                            }
                                            className={
                                                primaryButton
                                            }
                                        >
                                            <Check
                                                size={
                                                    14
                                                }
                                            />

                                            {
                                                copy.save
                                            }
                                        </button>
                                    </div>
                                </fieldset>
                            </form>

                            <aside className="space-y-4 xl:sticky xl:top-24 xl:self-start">
                                <section className="rounded-[24px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-5 shadow-[var(--ac-shadow-soft)]">
                                    <h2 className="font-semibold">
                                        {
                                            copy.roleLibrary
                                        }
                                    </h2>

                                    <div className="mt-4 space-y-2">
                                        {data?.roles.length ? (
                                            data.roles.map(
                                                role => (
                                                    <button
                                                        type="button"
                                                        key={
                                                            role.id
                                                        }
                                                        onClick={() =>
                                                            editRole(
                                                                role,
                                                            )
                                                        }
                                                        className={[
                                                            'w-full rounded-[16px] border p-4 text-start transition',
                                                            editing?.id ===
                                                            role.id
                                                                ? 'border-[var(--ac-accent)] bg-[var(--ac-accent-soft)]'
                                                                : 'border-[var(--ac-line)] hover:bg-[var(--ac-surface-soft)]',
                                                        ].join(
                                                            ' ',
                                                        )}
                                                    >
                                                        <div className="flex items-center justify-between gap-3">
                                                            <strong className="truncate text-xs">
                                                                {
                                                                    role.name
                                                                }
                                                            </strong>

                                                            <Pencil
                                                                size={
                                                                    13
                                                                }
                                                            />
                                                        </div>

                                                        <div className="mt-2 text-[9px] text-[var(--ac-text-muted)]">
                                                            {
                                                                role.permissions.length
                                                            }
                                                            {' '}
                                                            {
                                                                copy.permissions
                                                            }
                                                        </div>
                                                    </button>
                                                ),
                                            )
                                        ) : (
                                            <p className="rounded-[14px] bg-[var(--ac-surface-soft)] p-4 text-xs text-[var(--ac-text-muted)]">
                                                {
                                                    copy.noRoles
                                                }
                                            </p>
                                        )}
                                    </div>
                                </section>
                            </aside>
                        </div>

                        
                    </>
                )}
            </main>

            <ConfirmDialog
                open={
                    promotionConfirmOpen
                }
                title={
                    copy.confirmPromotion
                }
                description={
                    selectedMember
                    && selectedRole
                        ? `${selectedMember.user.name}: ${memberRoleLabel(selectedMember)} → ${selectedRole.name}`
                        : ''
                }
                confirmLabel={
                    copy.promote
                }
                tone="positive"
                busy={
                    busy
                }
                onCancel={() =>
                    setPromotionConfirmOpen(
                        false,
                    )
                }
                onConfirm={() =>
                    void promoteMember()
                }
            />

            <ConfirmDialog
                open={
                    Boolean(
                        revoking,
                    )
                }
                title={
                    copy.revoke
                }
                description={`${revoking?.user.name ?? ''} — ${copy.revokeHelp}`}
                confirmLabel={
                    copy.revoke
                }
                tone="danger"
                busy={
                    busy
                }
                onCancel={() =>
                    setRevoking(
                        null,
                    )
                }
                onConfirm={() =>
                    void revokeMember()
                }
            />
        </Shell>
    );
}

const sensitivePermissions = new Set([
    'finance.cash.pay',
    'finance.cash.correct',
    'finance.documents.correct',
    'finance.approvals.review',
    'finance.taxes.manage',
    'staff.manage',
    'staff.pay',
    'staff.import',
    'staff.team_pay',
]);

/**
 * Classify a permission as view (1), edit (2) or manage (3) so each module can
 * be summarised as one access level.
 */
function permissionLevel(
    permission: string,
): 1 | 2 | 3 {
    const action =
        permission.split('.').pop()
        ?? '';

    if (/^view|_view$/.test(action)) {
        return 1;
    }

    if (/manage|archive|pay|import|correct|review|_all$/.test(action)) {
        return 3;
    }

    return 2;
}

/**
 * Render the members table with a side panel showing one member's effective
 * access.
 */
function MemberAccessMatrix({
    members,
    roles,
    permissionKeys,
    permissionGroups,
    permissionLabels,
    ar,
    busy,
    onEditRole,
    onAssign,
    onRevoke,
}: {
    members: Member[];
    roles: Role[];
    permissionKeys: string[];
    permissionGroups: PermissionGroup[];
    permissionLabels: Record<string, [string, string]>;
    ar: boolean;
    busy: boolean;
    onEditRole: (role: Role) => void;
    onAssign: (member: Member) => void;
    onRevoke: (member: Member) => void;
}) {
    const ownerMember =
        members.find(
            member =>
                member.role === 'owner',
        )
        ?? null;

    const employees =
        useMemo(
            () =>
                members.filter(
                    member =>
                        member.role !== 'owner',
                ),
            [members],
        );

    const [query, setQuery] =
        useState('');

    const [roleFilter, setRoleFilter] =
        useState('all');

    const [selectedId, setSelectedId] =
        useState<number | null>(
            employees[0]?.id
            ?? null,
        );

    const [expandedGroups, setExpandedGroups] =
        useState<string[]>([]);

    const [showAllGroups, setShowAllGroups] =
        useState(false);

    useEffect(() => {
        if (
            selectedId !== null
            && ! employees.some(
                member =>
                    member.id === selectedId,
            )
        ) {
            setSelectedId(
                employees[0]?.id
                ?? null,
            );
        }
    }, [
        employees,
        selectedId,
    ]);

    const roleLabel = (
        member: Member,
    ): string =>
        member.role_name
        ?? (
            member.role === 'admin'
                ? (
                    ar
                        ? 'مدير النظام'
                        : 'Administrator'
                )
                : (
                    (ar
                        ? {
                            manager: 'مدير',
                            accountant: 'محاسب',
                            employee: 'موظف',
                        }
                        : {
                            manager: 'Manager',
                            accountant: 'Accountant',
                            employee: 'Employee',
                        }
                    )[member.role as 'manager' | 'accountant' | 'employee']
                    ?? member.role
                )
        );

    const accessLabel = (
        member: Member,
    ): string => {
        if (member.access_mode === 'full') {
            return ar
                ? 'وصول كامل للنظام'
                : 'Full system access';
        }

        if (member.access_mode === 'custom') {
            return ar
                ? 'صلاحيات من دور مخصص'
                : 'Custom role permissions';
        }

        return ar
            ? 'صلاحيات موروثة من الدور النظامي'
            : 'Built-in role permissions';
    };

    const roleKey = (
        member: Member,
    ): string =>
        member.workspace_role_id
            ? `role-${member.workspace_role_id}`
            : `builtin-${member.role}`;

    const filterOptions =
        useMemo(
            () => {
                const options =
                    new Map<
                        string,
                        {
                            label: string;
                            count: number;
                        }
                    >();

                for (const member of employees) {
                    const key =
                        roleKey(member);

                    const current =
                        options.get(key);

                    options.set(
                        key,
                        {
                            label:
                                roleLabel(member),
                            count:
                                (current?.count ?? 0)
                                + 1,
                        },
                    );
                }

                return Array.from(
                    options.entries(),
                );
            },
            // eslint-disable-next-line react-hooks/exhaustive-deps
            [employees, ar],
        );

    const filtered =
        useMemo(
            () => {
                const needle =
                    query
                        .trim()
                        .toLowerCase();

                return employees.filter(
                    member =>
                        (
                            roleFilter === 'all'
                            || roleKey(member) === roleFilter
                        )
                        && (
                            ! needle
                            || member.user.name
                                .toLowerCase()
                                .includes(needle)
                            || member.user.email
                                .toLowerCase()
                                .includes(needle)
                            || roleLabel(member)
                                .toLowerCase()
                                .includes(needle)
                        ),
                );
            },
            // eslint-disable-next-line react-hooks/exhaustive-deps
            [employees, query, roleFilter, ar],
        );

    const selected =
        employees.find(
            member =>
                member.id === selectedId,
        )
        ?? null;

    const selectedRole =
        selected?.workspace_role_id
            ? roles.find(
                role =>
                    role.id
                    === selected.workspace_role_id,
            )
            : null;

    const totalPermissions =
        permissionKeys.length;

    const moduleLevel = (
        member: Member,
        group: PermissionGroup,
    ): number =>
        group.permissions.reduce(
            (level, permission) =>
                member.effective_permissions.includes(
                    permission,
                )
                    ? Math.max(
                        level,
                        permissionLevel(
                            permission,
                        ),
                    )
                    : level,
            0,
        );

    const sensitiveCount = (
        member: Member,
    ): number =>
        member.effective_permissions.filter(
            permission =>
                sensitivePermissions.has(
                    permission,
                ),
        ).length;

    const levelLabels =
        ar
            ? ['بدون', 'عرض', 'تعديل', 'إدارة']
            : ['None', 'View', 'Edit', 'Manage'];

    const stripHeights = [4, 9, 15, 22];

    const stripShade = [
        'var(--ac-line)',
        'color-mix(in srgb, var(--ac-accent) 40%, var(--ac-surface))',
        'color-mix(in srgb, var(--ac-accent) 72%, var(--ac-surface))',
        'var(--ac-accent)',
    ];

    const pillClass =
        'inline-flex items-center rounded-full border border-[var(--ac-line)] bg-[var(--ac-bg)] px-3 py-1 text-[11px] font-bold text-[var(--ac-text-soft)]';

    const panelButton =
        'inline-flex min-h-9 items-center justify-center gap-2 rounded-[11px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-xs font-semibold text-[var(--ac-text)] transition hover:border-[var(--ac-line-strong)] hover:bg-[var(--ac-surface-soft)]';

    return (
        <section className="rounded-[20px] border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 sm:p-5">
            <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div className="flex items-start gap-3">
                    <span className="flex size-11 shrink-0 items-center justify-center rounded-[14px] bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]">
                        <Users size={19} />
                    </span>

                    <div>
                        <h2 className="text-lg font-bold text-[var(--ac-text)]">
                            {ar
                                ? 'الأعضاء والصلاحيات الفعلية'
                                : 'Members & effective access'}
                        </h2>

                        <p className="mt-1 max-w-3xl text-[12.5px] leading-5 text-[var(--ac-text-muted)]">
                            {ar
                                ? 'شوف مين يملك ايش بنظرة واحدة. افتح العضو لتفحص كل وحدة وتغيّر دوره.'
                                : 'See who holds what at a glance. Open a member to inspect each module and change their role.'}
                        </p>
                    </div>
                </div>

                <div className="flex flex-wrap gap-2">
                    <span className={pillClass}>
                        {members.length}{' '}
                        {ar ? 'عضو' : 'members'}
                    </span>

                    <span className={pillClass}>
                        {totalPermissions}{' '}
                        {ar
                            ? 'صلاحية مسجلة'
                            : 'registered permissions'}
                    </span>
                </div>
            </div>

            {ownerMember && (
                <div className="mt-4 flex flex-wrap items-center gap-3.5 rounded-[16px] border border-amber-500/30 bg-amber-500/10 px-4 py-3">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-[var(--ac-surface)] text-amber-500">
                        <Crown size={18} />
                    </span>

                    <div className="min-w-[220px] flex-1">
                        <strong className="block text-[13.5px] text-[var(--ac-text)]">
                            {ownerMember.user.name}
                            {' · '}
                            {ar
                                ? 'مالك مساحة العمل'
                                : 'Workspace Owner'}
                        </strong>

                        <span className="block text-xs text-[var(--ac-text-soft)]">
                            {ar
                                ? 'منفصل عن أدوار الموظفين ويملك وصولًا كاملًا دائمًا.'
                                : 'Separate from employee roles and always keeps full access.'}
                        </span>
                    </div>

                    <span className="inline-flex items-center gap-1.5 rounded-full border border-amber-500/30 bg-[var(--ac-surface)] px-3 py-1 text-[11px] font-bold text-amber-500">
                        <Crown size={11} />
                        {ar
                            ? 'وصول كامل'
                            : 'Full access'}
                    </span>
                </div>
            )}

            <div className="mt-4 flex flex-wrap items-center gap-2.5">
                <div className="relative min-w-[240px] max-w-sm flex-1">
                    <Search
                        size={14}
                        className="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-[var(--ac-text-muted)]"
                    />

                    <input
                        className={fieldClass + ' ps-9'}
                        value={query}
                        onChange={event =>
                            setQuery(
                                event.target.value,
                            )
                        }
                        placeholder={
                            ar
                                ? 'ابحث بالاسم أو البريد أو الدور...'
                                : 'Search name, email or role...'
                        }
                    />
                </div>

                <div className="flex flex-wrap gap-1.5">
                    {[
                        [
                            'all',
                            {
                                label:
                                    ar
                                        ? 'الكل'
                                        : 'All',
                                count:
                                    employees.length,
                            },
                        ] as const,
                        ...filterOptions,
                    ].map(
                        ([key, option]) => (
                            <button
                                key={key}
                                type="button"
                                aria-pressed={
                                    roleFilter === key
                                }
                                onClick={() =>
                                    setRoleFilter(
                                        key,
                                    )
                                }
                                className={[
                                    'rounded-full border px-3 py-1.5 text-xs font-semibold transition',
                                    roleFilter === key
                                        ? 'border-[var(--ac-text)] bg-[var(--ac-text)] text-[var(--ac-bg)]'
                                        : 'border-[var(--ac-line)] bg-[var(--ac-surface)] text-[var(--ac-text-soft)] hover:border-[var(--ac-line-strong)]',
                                ].join(' ')}
                            >
                                {option.label}

                                <span className="ms-1.5 opacity-65">
                                    {option.count}
                                </span>
                            </button>
                        ),
                    )}
                </div>
            </div>

            <div
                className={[
                    'mt-4 grid items-start gap-4',
                    selected
                        ? 'xl:grid-cols-[minmax(0,1fr)_420px]'
                        : '',
                ].join(' ')}
            >
                <div className="min-w-0">
                    <div className="overflow-auto rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface)]">
                        <table className="w-full min-w-[560px] border-collapse">
                            <thead>
                                <tr>
                                    {[
                                        ar ? 'العضو' : 'Member',
                                        ar ? 'الدور' : 'Role',
                                        ar
                                            ? 'الوصول حسب الوحدة'
                                            : 'Access by module',
                                        ar
                                            ? 'الصلاحيات'
                                            : 'Permissions',
                                    ].map(
                                        heading => (
                                            <th
                                                key={heading}
                                                className="whitespace-nowrap border-b border-[var(--ac-line)] bg-[var(--ac-surface-soft)] px-3.5 py-3 text-start text-[11px] font-semibold uppercase tracking-[0.07em] text-[var(--ac-text-muted)]"
                                            >
                                                {heading}
                                            </th>
                                        ),
                                    )}
                                </tr>
                            </thead>

                            <tbody>
                                {filtered.map(
                                    member => {
                                        const active =
                                            selected?.id
                                            === member.id;

                                        const sensitive =
                                            sensitiveCount(
                                                member,
                                            );

                                        return (
                                            <tr
                                                key={member.id}
                                                tabIndex={0}
                                                aria-selected={
                                                    active
                                                }
                                                onClick={() => {
                                                    setSelectedId(
                                                        member.id,
                                                    );
                                                    setExpandedGroups(
                                                        [],
                                                    );
                                                }}
                                                onKeyDown={event => {
                                                    if (
                                                        event.key === 'Enter'
                                                        || event.key === ' '
                                                    ) {
                                                        event.preventDefault();
                                                        setSelectedId(
                                                            member.id,
                                                        );
                                                        setExpandedGroups(
                                                            [],
                                                        );
                                                    }
                                                }}
                                                className={[
                                                    'cursor-pointer border-b border-[var(--ac-line)] last:border-b-0',
                                                    active
                                                        ? 'bg-[var(--ac-accent-soft)] shadow-[inset_3px_0_0_var(--ac-accent)] rtl:shadow-[inset_-3px_0_0_var(--ac-accent)]'
                                                        : 'hover:bg-[var(--ac-surface-soft)]',
                                                ].join(' ')}
                                            >
                                                <td className="px-3.5 py-3">
                                                    <div className="flex min-w-0 items-center gap-2.5">
                                                        <span className="flex size-[34px] shrink-0 items-center justify-center rounded-full bg-[var(--ac-surface-soft)] text-xs font-bold text-[var(--ac-accent)]">
                                                            {member.user.name
                                                                .charAt(0)
                                                                .toUpperCase()}
                                                        </span>

                                                        <div className="min-w-0 leading-tight">
                                                            <strong className="block truncate text-[13px] text-[var(--ac-text)]">
                                                                {member.user.name}
                                                            </strong>

                                                            <span className="block truncate text-[11.5px] text-[var(--ac-text-muted)]">
                                                                {member.user.email}
                                                            </span>
                                                        </div>
                                                    </div>
                                                </td>

                                                <td className="px-3.5 py-3">
                                                    <strong className="block text-[12.5px] text-[var(--ac-text)]">
                                                        {roleLabel(member)}
                                                    </strong>

                                                    <span className="block text-[11px] text-[var(--ac-text-muted)]">
                                                        {accessLabel(member)}
                                                    </span>
                                                </td>

                                                <td className="px-3.5 py-3">
                                                    <span
                                                        className="inline-flex h-[22px] items-end gap-[3px]"
                                                        aria-label={
                                                            ar
                                                                ? 'الوصول حسب الوحدة'
                                                                : 'Access by module'
                                                        }
                                                    >
                                                        {permissionGroups.map(
                                                            group => {
                                                                const level =
                                                                    moduleLevel(
                                                                        member,
                                                                        group,
                                                                    );

                                                                return (
                                                                    <i
                                                                        key={group.key}
                                                                        title={
                                                                            (ar
                                                                                ? group.titleAr
                                                                                : group.titleEn)
                                                                            + ' — '
                                                                            + levelLabels[level]
                                                                        }
                                                                        className="block w-2 rounded-[2px]"
                                                                        style={{
                                                                            height: stripHeights[level],
                                                                            background: stripShade[level],
                                                                        }}
                                                                    />
                                                                );
                                                            },
                                                        )}
                                                    </span>
                                                </td>

                                                <td className="whitespace-nowrap px-3.5 py-3 text-[13px] tabular-nums">
                                                    <strong className="text-[var(--ac-text)]">
                                                        {member.full_access
                                                            ? (ar ? 'كامل' : 'Full')
                                                            : member.permission_count}
                                                    </strong>

                                                    <span className="text-[var(--ac-text-muted)]">
                                                        {' / '}
                                                        {totalPermissions}
                                                    </span>

                                                    {sensitive > 0 && (
                                                        <span
                                                            title={
                                                                ar
                                                                    ? 'صلاحيات حساسة ممنوحة'
                                                                    : 'Sensitive permissions granted'
                                                            }
                                                            className="ms-1.5 inline-flex rounded-full bg-amber-500/15 px-2 py-0.5 text-[11px] font-bold text-amber-500"
                                                        >
                                                            {sensitive}{' '}
                                                            {ar
                                                                ? 'حساسة'
                                                                : 'sensitive'}
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    },
                                )}

                                {filtered.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={4}
                                            className="px-4 py-8 text-center text-xs text-[var(--ac-text-muted)]"
                                        >
                                            {ar
                                                ? 'لا يوجد عضو مطابق للبحث.'
                                                : 'No member matches your search.'}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    <div className="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-[11.5px] text-[var(--ac-text-muted)]">
                        <span>
                            {ar
                                ? 'عمود لكل وحدة. مرّر الماوس على العمود لمعرفة اسم الوحدة.'
                                : 'One bar per module. Hover a bar to see the module name.'}
                        </span>

                        <span className="inline-flex items-center gap-1.5">
                            <span className="inline-flex h-4 items-end gap-[3px]">
                                {stripShade.map(
                                    (shade, level) => (
                                        <i
                                            key={level}
                                            className="block w-1.5 rounded-[2px]"
                                            style={{
                                                height: Math.max(
                                                    3,
                                                    stripHeights[level] * 0.72,
                                                ),
                                                background: shade,
                                            }}
                                        />
                                    ),
                                )}
                            </span>

                            {levelLabels.join(' · ')}
                        </span>
                    </div>

                    {selected?.access_mode === 'built_in' && (
                        <div className="mt-4 rounded-[15px] border border-[var(--ac-line)] bg-[var(--ac-surface-soft)] p-4 text-xs leading-5 text-[var(--ac-text-muted)] xl:hidden">
                            {ar
                                ? 'هذا العضو يستخدم دورًا نظاميًا قديمًا (Manager / Accountant / Employee). لتخصيصه بدقة، عيّن له دورًا مخصصًا.'
                                : 'This member uses a built-in legacy role (Manager / Accountant / Employee). Assign a custom role for precise control.'}
                        </div>
                    )}
                </div>

                {selected && (
                    <aside className="overflow-hidden rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] xl:sticky xl:top-24">
                        <div className="flex flex-col gap-3 border-b border-[var(--ac-line)] bg-[var(--ac-bg)] p-4">
                            <div className="flex items-center gap-3">
                                <span className="flex size-[42px] shrink-0 items-center justify-center rounded-full bg-[var(--ac-surface-soft)] text-sm font-bold text-[var(--ac-accent)]">
                                    {selected.user.name
                                        .charAt(0)
                                        .toUpperCase()}
                                </span>

                                <div className="min-w-0">
                                    <h3 className="truncate text-[15px] font-bold text-[var(--ac-text)]">
                                        {selected.user.name}
                                    </h3>

                                    <p className="truncate text-xs text-[var(--ac-text-muted)]">
                                        {selected.user.email}
                                    </p>
                                </div>

                                <button
                                    type="button"
                                    aria-label={
                                        ar ? 'إغلاق' : 'Close'
                                    }
                                    onClick={() =>
                                        setSelectedId(
                                            null,
                                        )
                                    }
                                    className="ms-auto flex size-[30px] items-center justify-center rounded-[9px] text-[var(--ac-text-muted)] transition hover:bg-[var(--ac-surface-soft)]"
                                >
                                    <X size={14} />
                                </button>
                            </div>

                            <div className="flex flex-wrap gap-1.5">
                                <span className={pillClass}>
                                    {roleLabel(selected)}
                                </span>

                                <span
                                    className={[
                                        pillClass,
                                        selected.access_mode === 'custom'
                                            ? '!border-[var(--ac-accent)]/25 !bg-[var(--ac-accent-soft)] !text-[var(--ac-accent)]'
                                            : '',
                                    ].join(' ')}
                                >
                                    {accessLabel(selected)}
                                </span>
                            </div>

                            <div className="flex flex-wrap gap-2">
                                {selectedRole && (
                                    <button
                                        type="button"
                                        className={panelButton}
                                        onClick={() =>
                                            onEditRole(
                                                selectedRole,
                                            )
                                        }
                                    >
                                        <Pencil size={13} />
                                        {ar
                                            ? 'تعديل الدور'
                                            : 'Edit role'}
                                    </button>
                                )}

                                <button
                                    type="button"
                                    className="inline-flex min-h-9 items-center justify-center gap-2 rounded-[11px] bg-[var(--ac-accent-solid)] px-3 text-xs font-semibold text-[var(--ac-accent-solid-text)] transition hover:bg-[var(--ac-accent-hover)]"
                                    onClick={() =>
                                        onAssign(
                                            selected,
                                        )
                                    }
                                >
                                    <UserCog size={13} />
                                    {ar
                                        ? 'تغيير الدور'
                                        : 'Change role'}
                                </button>

                                <button
                                    type="button"
                                    disabled={busy}
                                    className="inline-flex min-h-9 items-center justify-center rounded-[11px] border border-red-500/30 px-3 text-[11px] font-semibold text-red-500 transition hover:bg-red-500/10 disabled:opacity-40"
                                    onClick={() =>
                                        onRevoke(
                                            selected,
                                        )
                                    }
                                >
                                    {ar
                                        ? 'إلغاء الوصول'
                                        : 'Revoke'}
                                </button>
                            </div>
                        </div>

                        <div className="flex max-h-[640px] flex-col gap-1.5 overflow-auto p-3">
                            {permissionGroups.filter(
                                group => group.permissions.some(
                                    permission => permissionKeys.includes(permission),
                                ),
                            ).slice(0, showAllGroups ? undefined : 5).map(
                                group => {
                                    const available =
                                        group.permissions.filter(
                                            permission =>
                                                permissionKeys.includes(
                                                    permission,
                                                ),
                                        );

                                    if (
                                        available.length === 0
                                    ) {
                                        return null;
                                    }

                                    const granted =
                                        available.filter(
                                            permission =>
                                                selected.effective_permissions.includes(
                                                    permission,
                                                ),
                                        );

                                    const Icon =
                                        group.icon;

                                    const expanded =
                                        expandedGroups.includes(
                                            group.key,
                                        );

                                    const percent =
                                        Math.round(
                                            (granted.length / available.length)
                                            * 100,
                                        );

                                    return (
                                        <section
                                            key={group.key}
                                            className={[
                                                'shrink-0 overflow-hidden rounded-[14px] border bg-[var(--ac-bg)] transition',
                                                expanded
                                                    ? 'border-[var(--ac-line-strong)]'
                                                    : 'border-[var(--ac-line)] hover:border-[var(--ac-line-strong)]',
                                            ].join(' ')}
                                        >
                                            <button
                                                type="button"
                                                aria-expanded={expanded}
                                                onClick={() =>
                                                    setExpandedGroups(
                                                        current =>
                                                            current.includes(
                                                                group.key,
                                                            )
                                                                ? current.filter(
                                                                    key =>
                                                                        key !== group.key,
                                                                )
                                                                : [
                                                                    ...current,
                                                                    group.key,
                                                                ],
                                                    )
                                                }
                                                className="flex w-full items-center gap-3 px-3 py-2.5 text-start"
                                            >
                                                <span
                                                    className={[
                                                        'flex size-9 shrink-0 items-center justify-center rounded-[11px]',
                                                        granted.length
                                                            ? 'bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]'
                                                            : 'bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]',
                                                    ].join(' ')}
                                                >
                                                    <Icon size={15} />
                                                </span>

                                                <span className="min-w-0 flex-1">
                                                    <span className="flex flex-wrap items-center gap-2">
                                                        <strong className="text-[13px] font-bold text-[var(--ac-text)]">
                                                            {ar
                                                                ? group.titleAr
                                                                : group.titleEn}
                                                        </strong>

                                                        <span className="text-[11.5px] font-semibold tabular-nums text-[var(--ac-text-muted)]">
                                                            {granted.length}
                                                            {' / '}
                                                            {available.length}
                                                        </span>
                                                    </span>

                                                    <span className="mt-2 block h-1.5 overflow-hidden rounded-full bg-[var(--ac-surface-soft)]">
                                                        <span
                                                            className="block h-full rounded-full bg-[var(--ac-accent)] transition-all"
                                                            style={{
                                                                width: `${percent}%`,
                                                            }}
                                                        />
                                                    </span>
                                                </span>

                                                {granted.length === available.length ? (
                                                    <span className="rounded-full border border-emerald-500/25 bg-emerald-500/10 px-2 py-0.5 text-[10.5px] font-bold text-emerald-500">
                                                        {ar ? 'كامل' : 'Full'}
                                                    </span>
                                                ) : granted.length === 0 ? (
                                                    <span className="rounded-full border border-[var(--ac-line)] px-2 py-0.5 text-[10.5px] font-bold text-[var(--ac-text-muted)]">
                                                        {ar ? 'بدون وصول' : 'No access'}
                                                    </span>
                                                ) : (
                                                    <span className="rounded-full border border-amber-500/25 bg-amber-500/10 px-2 py-0.5 text-[10.5px] font-bold text-amber-500">
                                                        {ar ? 'جزئي' : 'Partial'}
                                                    </span>
                                                )}

                                                <ChevronDown
                                                    size={14}
                                                    className={[
                                                        'shrink-0 text-[var(--ac-text-muted)] transition-transform',
                                                        expanded
                                                            ? 'rotate-180'
                                                            : '',
                                                    ].join(' ')}
                                                />
                                            </button>

                                            {expanded && (
                                                <div className="grid gap-2 border-t border-[var(--ac-line)] p-3">
                                                    {available.map(
                                                        permission => {
                                                            const checked =
                                                                selected.effective_permissions.includes(
                                                                    permission,
                                                                );

                                                            return (
                                                                <div
                                                                    key={permission}
                                                                    title={permission}
                                                                    className={[
                                                                        'flex min-h-[34px] items-center gap-2 rounded-[10px] border px-3 py-1.5 text-xs font-medium',
                                                                        checked
                                                                            ? 'border-[var(--ac-accent)]/25 bg-[var(--ac-accent-soft)] text-[var(--ac-text)]'
                                                                            : 'border-[var(--ac-line)] bg-[var(--ac-surface)] text-[var(--ac-text-muted)]',
                                                                    ].join(' ')}
                                                                >
                                                                    <span
                                                                        className={[
                                                                            'flex size-5 shrink-0 items-center justify-center rounded-full border',
                                                                            checked
                                                                                ? 'border-[var(--ac-accent)]/30 text-[var(--ac-accent)]'
                                                                                : 'border-[var(--ac-line)]',
                                                                        ].join(' ')}
                                                                    >
                                                                        {checked ? (
                                                                            <Check size={10} />
                                                                        ) : (
                                                                            <X size={9} />
                                                                        )}
                                                                    </span>

                                                                    <span className="flex-1">
                                                                        {permissionLabel(
                                                                            permission,
                                                                            ar,
                                                                            permissionLabels,
                                                                        )}
                                                                    </span>

                                                                    {sensitivePermissions.has(
                                                                        permission,
                                                                    ) && (
                                                                        <span className="rounded-full bg-amber-500/15 px-2 py-0.5 text-[11px] font-bold text-amber-500">
                                                                            {ar
                                                                                ? 'حساسة'
                                                                                : 'Sensitive'}
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                            )}
                                        </section>
                                    );
                                },
                            )}

                            {(() => {
                                const total = permissionGroups.filter(
                                    group => group.permissions.some(
                                        permission => permissionKeys.includes(permission),
                                    ),
                                ).length;

                                if (total <= 5) {
                                    return null;
                                }

                                return (
                                    <button
                                        type="button"
                                        onClick={() => setShowAllGroups(current => ! current)}
                                        className="mt-1 flex h-10 shrink-0 items-center justify-center gap-2 rounded-[12px] border border-dashed border-[var(--ac-line-strong)] text-xs font-semibold text-[var(--ac-accent)] transition hover:bg-[var(--ac-accent-soft)]"
                                    >
                                        {showAllGroups
                                            ? (ar ? 'عرض أقل' : 'Show less')
                                            : (ar ? 'عرض باقي الوحدات (' + (total - 5) + ')' : 'Show remaining modules (' + (total - 5) + ')')}
                                        <ChevronDown
                                            size={14}
                                            className={showAllGroups ? 'rotate-180' : ''}
                                        />
                                    </button>
                                );
                            })()}

                            {selected.access_mode === 'built_in' && (
                                <div className="mt-2 hidden rounded-[15px] border border-[var(--ac-line)] bg-[var(--ac-surface-soft)] p-4 text-xs leading-5 text-[var(--ac-text-muted)] xl:block">
                                    {ar
                                        ? 'هذا العضو يستخدم دورًا نظاميًا قديمًا (Manager / Accountant / Employee). لتخصيصه بدقة، عيّن له دورًا مخصصًا.'
                                        : 'This member uses a built-in legacy role (Manager / Accountant / Employee). Assign a custom role for precise control.'}
                                </div>
                            )}
                        </div>
                    </aside>
                )}
            </div>
        </section>
    );
}

/**
 * Render one compact summary card.
 */
function SummaryCard({
    icon:
        Icon,
    label,
    value,
}: {
    icon:
        typeof ShieldCheck;
    label: string;
    value: string;
}) {
    return (
        <div className="rounded-[15px] border border-[var(--ac-line)] bg-[var(--ac-bg)] px-3.5 py-3">
            <div className="flex items-center gap-3">
                <span className="flex size-9 shrink-0 items-center justify-center rounded-[11px] bg-[var(--ac-surface-soft)] text-[var(--ac-accent)]">
                    <Icon size={15} />
                </span>

                <div className="min-w-0">
                    <strong className="block text-lg font-bold tracking-[-0.03em] text-[var(--ac-text)]">
                        {value}
                    </strong>

                    <p className="truncate text-[9px] font-medium text-[var(--ac-text-muted)]">
                        {label}
                    </p>
                </div>
            </div>
        </div>
    );
}

/**
 * Render an icon representing one role-template business category.
 */
function RoleCategoryIcon({
    category,
}: {
    category: string;
}) {
    const Icon =
        category ===
        'finance'
            ? BadgeDollarSign
            : category ===
                'inventory'
              ? Boxes
              : category ===
                  'production'
                ? Factory
                : category ===
                    'sales'
                  ? ContactRound
                  : category ===
                      'management'
                    ? BriefcaseBusiness
                    : Users;

    return (
        <span className="flex size-10 items-center justify-center rounded-[13px] bg-[var(--ac-surface)] text-[var(--ac-accent-strong)] shadow-sm">
            <Icon
                size={
                    17
                }
            />
        </span>
    );
}
