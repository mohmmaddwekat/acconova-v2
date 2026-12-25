<?php

namespace App\Services\Workspace\Roles;

/**
 * Role presets for HR, operations, branch management and the executive viewer.
 */
final class HrAndOperationsRolePresets
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function presets(): array
    {
        return [
            'hr_officer' => [
                'name_ar' => 'مسؤول موارد بشرية',
                'name_en' => 'HR Officer',
                'description_ar' => 'إدارة ملفات الموظفين والحضور دون المستحقات المالية.',
                'description_en' => 'Employee and attendance management without payroll.',
                'category' => 'staff',
                'permissions' => [
                    'staff.view',
                    'staff.manage',
                    'staff.attendance',
                    'staff.import',
                ],
            ],

            'hr_manager' => [
                'name_ar' => 'مدير موارد بشرية',
                'name_en' => 'HR Manager',
                'description_ar' => 'إدارة كاملة للموظفين والحضور والمستحقات.',
                'description_en' => 'Full employee, attendance, and payroll administration.',
                'category' => 'staff',
                'permissions' => [
                    'staff.view',
                    'staff.manage',
                    'staff.attendance',
                    'staff.pay',
                    'staff.import',
                ],
            ],

            'operations_manager' => [
                'name_ar' => 'مدير عمليات',
                'name_en' => 'Operations Manager',
                'description_ar' => 'يشرف على التشغيل اليومي والمخزون والإنتاج والفرق دون صلاحيات المالك.',
                'description_en' => 'Runs day-to-day operations across inventory, production, teams, and workflows.',
                'category' => 'management',
                'permissions' => [
                    'products.view',
                    'parties.view',
                    'inventory.view',
                    'inventory.manage',
                    'production.view',
                    'production.manage',
                    'tasks.create',
                    'tasks.view_all',
                    'tasks.assign_all',
                    'tasks.update_all',
                    'tasks.reports',
                    'tasks.projects_manage',
                    'teams.view',
                    'teams.members.manage',
                    'teams.view_workload',
                    'dashboard.view',
                    'intelligence.business_pulse.view',
                    'audit.bulk_actions.view',
                ],
            ],

            'executive_viewer' => [
                'name_ar' => 'إدارة تنفيذية - عرض فقط',
                'name_en' => 'Executive Viewer',
                'description_ar' => 'لوحات وتقارير ومؤشرات الشركة للمتابعة الإدارية دون تعديل العمليات.',
                'description_en' => 'Executive dashboards, reports, and company KPIs without operational editing.',
                'category' => 'management',
                'permissions' => [
                    'dashboard.view',
                    'reports.view',
                    'reports.studio.view',
                    'reports.studio.run',
                    'reports.studio.drill_down',
                    'intelligence.business_pulse.view',
                    'intelligence.cashflow.view',
                    'intelligence.anomalies.view',
                    'intelligence.customers.view',
                    'finance.sales.view',
                    'finance.purchases.view',
                    'finance.cash.view',
                    'finance.taxes.view',
                    'inventory.view',
                    'staff.view',
                    'tasks.reports',
                ],
            ],

            'branch_manager' => [
                'name_ar' => 'مدير فرع',
                'name_en' => 'Branch Manager',
                'description_ar' => 'دور تشغيلي واسع مناسب لمدير فرع أو وحدة أعمال.',
                'description_en' => 'Broad operational access suitable for a branch or business-unit manager.',
                'category' => 'management',
                'permissions' => [
                    'products.view',
                    'products.create',
                    'products.update',
                    'parties.view',
                    'parties.create',
                    'parties.update',
                    'inventory.view',
                    'inventory.manage',
                    'finance.sales.view',
                    'finance.sales.manage',
                    'finance.cash.view',
                    'finance.cash.receive',
                    'finance.cash.pay',
                    'staff.team_view',
                    'staff.team_manage',
                    'staff.team_attendance',
                    'tasks.create',
                    'tasks.view_team',
                    'tasks.assign_team',
                    'tasks.update_team',
                    'tasks.reports',
                    'teams.view',
                    'teams.view_workload',
                    'dashboard.view',
                ],
            ],
        ];
    }
}
