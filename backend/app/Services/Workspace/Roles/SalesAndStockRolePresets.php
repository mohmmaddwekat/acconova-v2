<?php

namespace App\Services\Workspace\Roles;

/**
 * Role presets for sales, inventory and production roles.
 */
final class SalesAndStockRolePresets
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function presets(): array
    {
        return [
            'sales_rep' => [
                'name_ar' => 'مندوب مبيعات',
                'name_en' => 'Sales Representative',
                'description_ar' => 'إدارة العملاء وتنفيذ خدمات البيع مع عرض المنتجات.',
                'description_en' => 'Customer operations and service execution with product visibility.',
                'category' => 'sales',
                'permissions' => [
                    'products.view',
                    'products.service',

                    'parties.view',
                    'parties.create',
                    'parties.update',

                    'finance.sales.view',
                    'finance.sales.manage',
                    'finance.cash.view',
                    'finance.cash.receive',
                ],
            ],

            'sales_manager' => [
                'name_ar' => 'مدير مبيعات',
                'name_en' => 'Sales Manager',
                'description_ar' => 'إدارة العملاء والخدمات ومتابعة فريق المبيعات.',
                'description_en' => 'Manages parties, services, and the sales department.',
                'category' => 'sales',
                'permissions' => [
                    'products.view',
                    'products.create',
                    'products.update',
                    'products.service',

                    'parties.view',
                    'parties.create',
                    'parties.update',

                    'finance.sales.view',
                    'finance.sales.manage',
                    'finance.cash.view',
                    'finance.cash.receive',
                    'finance.documents.correct',

                    'staff.team_view',
                    'staff.team_manage',
                    'staff.team_attendance',

                    'teams.view',
                    'teams.create',
                    'teams.update',
                    'teams.members.manage',
                    'teams.lead.manage',
                    'teams.projects.manage',
                    'teams.subteams.create',
                    'teams.subteams.manage',
                    'teams.move',
                    'teams.view_workload',
                ],
            ],

            'inventory_clerk' => [
                'name_ar' => 'مسؤول مخزون',
                'name_en' => 'Inventory Clerk',
                'description_ar' => 'عرض المنتجات والمخزون دون صلاحية تغيير الأرصدة.',
                'description_en' => 'Read-only product and inventory access.',
                'category' => 'inventory',
                'permissions' => [
                    'products.view',
                    'inventory.view',
                ],
            ],

            'inventory_manager' => [
                'name_ar' => 'مدير مخزون',
                'name_en' => 'Inventory Manager',
                'description_ar' => 'إدارة المخزون والمستودعات وحركات المخزون.',
                'description_en' => 'Manages stock, warehouses, and inventory operations.',
                'category' => 'inventory',
                'permissions' => [
                    'products.view',
                    'inventory.view',
                    'inventory.manage',
                ],
            ],

            'production_supervisor' => [
                'name_ar' => 'مشرف إنتاج',
                'name_en' => 'Production Supervisor',
                'description_ar' => 'تشغيل الإنتاج مع عرض المخزون والمواد الخام.',
                'description_en' => 'Runs production with inventory visibility.',
                'category' => 'production',
                'permissions' => [
                    'products.view',
                    'inventory.view',
                    'production.view',
                    'production.manage',
                ],
            ],

            'production_manager' => [
                'name_ar' => 'مدير إنتاج',
                'name_en' => 'Production Manager',
                'description_ar' => 'إدارة الإنتاج والمخزون ومتابعة فريق قسم الإنتاج.',
                'description_en' => 'Manages production, inventory, and the production team.',
                'category' => 'production',
                'permissions' => [
                    'products.view',
                    'products.update',

                    'inventory.view',
                    'inventory.manage',

                    'production.view',
                    'production.manage',

                    'staff.team_view',
                    'staff.team_manage',
                    'staff.team_attendance',

                    'teams.view',
                    'teams.create',
                    'teams.update',
                    'teams.members.manage',
                    'teams.lead.manage',
                    'teams.projects.manage',
                    'teams.subteams.create',
                    'teams.subteams.manage',
                    'teams.move',
                    'teams.view_workload',
                ],
            ],
        ];
    }
}
