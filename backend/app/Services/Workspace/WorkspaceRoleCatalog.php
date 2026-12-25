<?php

namespace App\Services\Workspace;

use App\Services\Workspace\Roles\AccountingSpecialistRolePresets;
use App\Services\Workspace\Roles\CustomerAndWarehouseRolePresets;
use App\Services\Workspace\Roles\FinanceRolePresets;
use App\Services\Workspace\Roles\HrAndOperationsRolePresets;
use App\Services\Workspace\Roles\ManagementRolePresets;
use App\Services\Workspace\Roles\PeopleAndProjectRolePresets;
use App\Services\Workspace\Roles\SalesAndStockRolePresets;

final class WorkspaceRoleCatalog
{
    /**
     * Return practical role templates for common business structures.
     *
     * These are starting points. The owner remains free to customize every
     * resulting custom role before or after assigning it.
     *
     * @return array<string, array{
     *     name_ar: string,
     *     name_en: string,
     *     description_ar: string,
     *     description_en: string,
     *     category: string,
     *     permissions: list<string>
     * }>
     */
    public static function presets(): array
    {
        return array_merge(
            ManagementRolePresets::presets(),
            FinanceRolePresets::presets(),
            SalesAndStockRolePresets::presets(),
            HrAndOperationsRolePresets::presets(),
            AccountingSpecialistRolePresets::presets(),
            CustomerAndWarehouseRolePresets::presets(),
            PeopleAndProjectRolePresets::presets(),
        );
    }

    /**
     * Return the permission matrix represented by one built-in membership role.
     *
     * Custom roles remain the source of truth whenever a membership has a
     * workspace_role_id. These values describe the legacy/system roles still
     * supported by policies and authorization services.
     *
     * @return list<string>
     */
    public static function builtInPermissions(
        string $role,
    ): array {
        if (
            in_array(
                $role,
                [
                    'owner',
                    'admin',
                ],
                true,
            )
        ) {
            return WorkspacePermissions::keys();
        }

        if ($role === 'manager') {
            return self::normalizePermissions([
                'products.view',
                'products.create',
                'products.update',
                'products.service',
                'products.archive',

                'parties.view',
                'parties.create',
                'parties.update',
                'parties.archive',

                'inventory.view',
                'inventory.manage',

                'production.view',
                'production.manage',

                'payments.view',
                'payments.create',
                'payments.update',
                'payments.record',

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

                'tasks.create',
                'tasks.view_team',
                'tasks.view_all',
                'tasks.assign_team',
                'tasks.assign_all',
                'tasks.update_team',
                'tasks.update_all',
                'tasks.archive',
                'tasks.reports',
                'tasks.projects_manage',

                'teams.view',
                'teams.create',
                'teams.update',
                'teams.archive',
                'teams.members.manage',
                'teams.lead.manage',
                'teams.projects.manage',
                'teams.subteams.create',
                'teams.subteams.manage',
                'teams.move',
                'teams.view_workload',
            ]);
        }

        if ($role === 'accountant') {
            return self::normalizePermissions([
                'products.view',
                'products.create',
                'products.update',

                'parties.view',
                'parties.create',
                'parties.update',

                'production.view',

                'payments.view',
                'payments.create',
                'payments.update',
                'payments.record',

                'finance.sales.view',
                'finance.sales.manage',
                'finance.purchases.view',
                'finance.purchases.manage',
                'finance.cash.view',
                'finance.cash.receive',
                'finance.cash.pay',
                'finance.taxes.view',
            ]);
        }

        return [
            'products.view',
            'parties.view',
            'production.view',
        ];
    }

    /**
     * Resolve one role preset.
     *
     * @return array<string, mixed>|null
     */
    public static function preset(
        string $key,
    ): ?array {
        return self::presets()[$key]
            ?? null;
    }

    /**
     * Add required read/scope dependencies to a permission selection.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public static function normalizePermissions(
        array $permissions,
    ): array {
        $normalized =
            array_values(
                array_unique(
                    $permissions,
                ),
            );

        foreach (
            $normalized as $permission
        ) {
            if (
                str_starts_with(
                    $permission,
                    'teams.',
                )
                && $permission !==
                'teams.view'
            ) {
                $normalized[] = 'teams.view';
            }

            if (
                $permission ===
                'teams.subteams.create'
            ) {
                $normalized[] = 'teams.create';
            }
            if (
                str_starts_with(
                    $permission,
                    'products.',
                )
                && $permission !==
                'products.view'
            ) {
                $normalized[] =
                    'products.view';
            }

            if (
                str_starts_with(
                    $permission,
                    'parties.',
                )
                && $permission !==
                'parties.view'
            ) {
                $normalized[] =
                    'parties.view';
            }

            if (
                $permission ===
                'products.service'
            ) {
                $normalized[] =
                    'parties.view';
            }

            if (
                $permission ===
                'inventory.manage'
            ) {
                $normalized[] =
                    'inventory.view';

                $normalized[] =
                    'products.view';
            }

            if (
                $permission ===
                'production.view'
            ) {
                $normalized[] =
                    'inventory.view';

                $normalized[] =
                    'products.view';
            }

            if (
                $permission ===
                'production.manage'
            ) {
                $normalized[] =
                    'production.view';

                $normalized[] =
                    'inventory.view';

                $normalized[] =
                    'products.view';
            }

            if (
                str_starts_with(
                    $permission,
                    'payments.',
                )
                && $permission !==
                'payments.view'
            ) {
                $normalized[] =
                    'payments.view';
            }

            if ($permission === 'finance.sales.manage') {
                $normalized[] = 'finance.sales.view';
                $normalized[] = 'parties.view';
                $normalized[] = 'products.view';
            }

            if ($permission === 'finance.purchases.manage') {
                $normalized[] = 'finance.purchases.view';
                $normalized[] = 'parties.view';
                $normalized[] = 'products.view';
            }

            if (
                in_array(
                    $permission,
                    [
                        'finance.cash.receive',
                        'finance.cash.pay',
                        'finance.cash.correct',
                    ],
                    true,
                )
            ) {
                $normalized[] = 'finance.cash.view';
                $normalized[] = 'parties.view';

                if ($permission === 'finance.cash.receive') {
                    $normalized[] = 'finance.sales.view';
                }

                if ($permission === 'finance.cash.pay') {
                    $normalized[] = 'finance.purchases.view';
                }
            }

            if ($permission === 'finance.documents.correct') {
                $normalized[] = 'finance.sales.view';
                $normalized[] = 'finance.purchases.view';
            }

            if ($permission === 'finance.taxes.manage') {
                $normalized[] = 'finance.taxes.view';
            }

            if (
                in_array(
                    $permission,
                    [
                        'staff.manage',
                        'staff.attendance',
                        'staff.pay',
                    ],
                    true,
                )
            ) {
                $normalized[] =
                    'staff.view';
            }

            if (
                $permission ===
                'staff.import'
            ) {
                $normalized[] =
                    'staff.view';

                $normalized[] =
                    'staff.manage';
            }

            if (
                in_array(
                    $permission,
                    [
                        'staff.team_manage',
                        'staff.team_attendance',
                        'staff.team_pay',
                    ],
                    true,
                )
            ) {
                $normalized[] =
                    'staff.team_view';
            }
        }

        return WorkspaceFeaturePermissions::normalize(
            array_values(
                array_unique(
                    $normalized,
                ),
            ),
        );
    }
}
