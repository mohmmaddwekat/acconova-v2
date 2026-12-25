<?php

namespace App\Services\Workspace\Roles;

/**
 * Role presets for the employee, department head, department manager and general manager.
 */
final class ManagementRolePresets
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function presets(): array
    {
        return [
            'employee' => [
                'name_ar' => 'موظف عادي',
                'name_en' => 'Employee',
                'description_ar' => 'حساب موظف بدون صلاحيات إدارية إضافية.',
                'description_en' => 'Standard employee without extra administrative authority.',
                'category' => 'staff',
                'permissions' => [],
            ],

            'department_head' => [
                'name_ar' => 'رئيس قسم',
                'name_en' => 'Department Head',
                'description_ar' => 'يرى أعضاء قسمه ويسجل حضورهم دون الوصول لبقية الشركة.',
                'description_en' => 'Can view department members and manage their attendance.',
                'category' => 'staff',
                'permissions' => [
                    'staff.team_view',
                    'staff.team_attendance',

                    'teams.view',
                    'teams.view_workload',
                ],
            ],

            'department_manager' => [
                'name_ar' => 'مدير قسم',
                'name_en' => 'Department Manager',
                'description_ar' => 'إدارة أعضاء القسم والحضور والمستحقات الخاصة بفريقه.',
                'description_en' => 'Can manage department employees, attendance, and team payroll.',
                'category' => 'staff',
                'permissions' => [
                    'staff.team_view',
                    'staff.team_manage',
                    'staff.team_attendance',
                    'staff.team_pay',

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
                ],
            ],

            'general_manager' => [
                'name_ar' => 'مدير عام',
                'name_en' => 'General Manager',
                'description_ar' => 'صلاحيات تشغيلية واسعة للشركة بدون امتلاك صلاحيات المالك.',
                'description_en' => 'Broad operational authority without workspace ownership.',
                'category' => 'management',
                'permissions' => [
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

                    'staff.view',
                    'staff.manage',
                    'staff.attendance',
                    'staff.import',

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
                ],
            ],
        ];
    }
}
