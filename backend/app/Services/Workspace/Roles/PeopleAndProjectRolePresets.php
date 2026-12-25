<?php

namespace App\Services\Workspace\Roles;

/**
 * Role presets for payroll, attendance, team, project, analysis, compliance, document and workspace administration roles.
 */
final class PeopleAndProjectRolePresets
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function presets(): array
    {
        return [
            'payroll_officer' => [
                'name_ar' => 'مسؤول رواتب',
                'name_en' => 'Payroll Officer',
                'description_ar' => 'متابعة مستحقات ورواتب الموظفين والتعديلات المتعلقة بها.',
                'description_en' => 'Manages employee payroll, entitlements, and payroll adjustments.',
                'category' => 'staff',
                'permissions' => [
                    'staff.view',
                    'staff.pay',
                    'staff.workforce.view',
                    'staff.workforce.adjustments.manage',
                ],
            ],

            'attendance_officer' => [
                'name_ar' => 'مسؤول دوام',
                'name_en' => 'Attendance Officer',
                'description_ar' => 'متابعة وإدارة حضور ودوام الموظفين دون الوصول للرواتب.',
                'description_en' => 'Manages employee attendance without payroll authority.',
                'category' => 'staff',
                'permissions' => [
                    'staff.view',
                    'staff.attendance',
                    'staff.workforce.view',
                ],
            ],

            'hr_assistant' => [
                'name_ar' => 'مساعد موارد بشرية',
                'name_en' => 'HR Assistant',
                'description_ar' => 'ملفات الموظفين والدعوات والاستيراد والمتابعة الأساسية.',
                'description_en' => 'Supports employee records, invitations, imports, and routine HR work.',
                'category' => 'staff',
                'permissions' => [
                    'staff.view',
                    'staff.manage',
                    'staff.import',
                    'staff.invitations.manage',
                    'staff.workforce.view',
                ],
            ],

            'team_leader' => [
                'name_ar' => 'قائد فريق',
                'name_en' => 'Team Leader',
                'description_ar' => 'إدارة مهام وأعضاء فريقه ومتابعة عبء العمل.',
                'description_en' => 'Manages team tasks, members, assignment, and workload.',
                'category' => 'staff',
                'permissions' => [
                    'staff.team_view',
                    'tasks.create',
                    'tasks.view_team',
                    'tasks.assign_team',
                    'tasks.update_team',
                    'tasks.reports',
                    'teams.view',
                    'teams.members.manage',
                    'teams.view_workload',
                ],
            ],

            'project_manager' => [
                'name_ar' => 'مدير مشاريع',
                'name_en' => 'Project Manager',
                'description_ar' => 'إدارة المشاريع والمهام والفرق والتقارير المرتبطة بها.',
                'description_en' => 'Manages projects, tasks, assignments, teams, and project reporting.',
                'category' => 'management',
                'permissions' => [
                    'tasks.create',
                    'tasks.view_all',
                    'tasks.assign_all',
                    'tasks.update_all',
                    'tasks.archive',
                    'tasks.reports',
                    'tasks.projects_manage',
                    'teams.view',
                    'teams.projects.manage',
                    'teams.view_workload',
                    'staff.view',
                ],
            ],

            'project_coordinator' => [
                'name_ar' => 'منسق مشاريع',
                'name_en' => 'Project Coordinator',
                'description_ar' => 'إنشاء ومتابعة المهام والمشاريع داخل الفريق.',
                'description_en' => 'Coordinates project tasks, assignments, and team progress.',
                'category' => 'management',
                'permissions' => [
                    'tasks.create',
                    'tasks.view_team',
                    'tasks.assign_team',
                    'tasks.update_team',
                    'tasks.reports',
                    'teams.view',
                    'teams.view_workload',
                ],
            ],

            'task_contributor' => [
                'name_ar' => 'عضو فريق مهام',
                'name_en' => 'Task Contributor',
                'description_ar' => 'موظف يعمل على المهام المسندة إليه ويشارك في مساحة الفريق.',
                'description_en' => 'Works on assigned tasks and collaborates with the team.',
                'category' => 'staff',
                'permissions' => [
                    'tasks.create',
                    'teamspace.view',
                    'teamspace.people.view',
                    'teamspace.messages.view',
                    'teamspace.messages.send',
                    'collaboration.view',
                    'collaboration.comments.manage',
                    'collaboration.attachments.manage',
                ],
            ],

            'business_analyst' => [
                'name_ar' => 'محلل أعمال',
                'name_en' => 'Business Analyst',
                'description_ar' => 'تقارير وتحليلات وذكاء أعمال مع وصول قراءة للبيانات التشغيلية.',
                'description_en' => 'Business intelligence and reporting with read access to operational data.',
                'category' => 'management',
                'permissions' => [
                    'products.view',
                    'parties.view',
                    'inventory.view',
                    'finance.sales.view',
                    'finance.purchases.view',
                    'finance.cash.view',
                    'reports.view',
                    'reports.builder.view',
                    'reports.builder.create',
                    'reports.builder.update',
                    'reports.builder.run',
                    'reports.studio.view',
                    'reports.studio.run',
                    'reports.studio.drill_down',
                    'reports.studio.visualizations.manage',
                    'reports.studio.configuration.manage',
                    'intelligence.business_pulse.view',
                    'intelligence.customers.view',
                    'inventory.intelligence.view',
                    'dashboard.view',
                ],
            ],

            'report_analyst' => [
                'name_ar' => 'محلل تقارير',
                'name_en' => 'Reporting Analyst',
                'description_ar' => 'بناء وتشغيل وحفظ تقارير ولوحات وتقارير مجدولة.',
                'description_en' => 'Builds, runs, visualizes, and schedules business reports.',
                'category' => 'management',
                'permissions' => [
                    'finance.sales.view',
                    'finance.purchases.view',
                    'finance.cash.view',
                    'reports.view',
                    'reports.builder.view',
                    'reports.builder.create',
                    'reports.builder.update',
                    'reports.builder.run',
                    'reports.builder.versions.view',
                    'reports.studio.view',
                    'reports.studio.run',
                    'reports.studio.drill_down',
                    'reports.studio.visualizations.manage',
                    'reports.studio.configuration.manage',
                    'reports.studio.snapshots.create',
                    'reports.studio.annotations.manage',
                    'reports.studio.comments.manage',
                    'reports.studio.presets.manage',
                    'reports.studio.boards.manage',
                    'reports.scheduled.view',
                ],
            ],

            'compliance_officer' => [
                'name_ar' => 'مسؤول امتثال',
                'name_en' => 'Compliance Officer',
                'description_ar' => 'الضرائب والموافقات والتدقيق والعقود وانتهاء الوثائق.',
                'description_en' => 'Tax, approvals, audit, contracts, and document-expiry compliance.',
                'category' => 'management',
                'permissions' => [
                    'finance.taxes.view',
                    'finance.approvals.view',
                    'audit.center.view',
                    'controls.contracts.view',
                    'controls.document_expiry.view',
                    'controls.expiry_alerts.view',
                    'controls.data_quality.view',
                    'reports.view',
                    'reports.studio.view',
                    'reports.studio.run',
                ],
            ],

            'expense_reviewer' => [
                'name_ar' => 'مراجع مصاريف',
                'name_en' => 'Expense Reviewer',
                'description_ar' => 'مراجعة مطالبات المصاريف والإيصالات وحدود الإنفاق.',
                'description_en' => 'Reviews expense claims, receipts, and spending controls.',
                'category' => 'finance',
                'permissions' => [
                    'controls.expense_claims.view',
                    'controls.expense_claims.review',
                    'controls.expense_claims.receipts.manage',
                    'controls.spending_limits.view',
                    'finance.approvals.view',
                ],
            ],

            'document_controller' => [
                'name_ar' => 'مسؤول وثائق',
                'name_en' => 'Document Controller',
                'description_ar' => 'متابعة المرفقات والعقود والوثائق المنتهية والتذكيرات.',
                'description_en' => 'Controls attachments, contracts, expiring documents, and reminders.',
                'category' => 'staff',
                'permissions' => [
                    'parties.view',
                    'controls.contracts.view',
                    'controls.document_expiry.view',
                    'controls.document_expiry.manage',
                    'collaboration.view',
                    'collaboration.attachments.manage',
                    'collaboration.reminders.manage',
                    'notifications.view',
                ],
            ],

            'data_entry' => [
                'name_ar' => 'مدخل بيانات',
                'name_en' => 'Data Entry Clerk',
                'description_ar' => 'إضافة وتحديث البيانات الأساسية دون صلاحيات حذف أو اعتماد حساسة.',
                'description_en' => 'Creates and updates routine master data without sensitive delete or approval authority.',
                'category' => 'staff',
                'permissions' => [
                    'products.view',
                    'products.create',
                    'products.update',
                    'parties.view',
                    'parties.create',
                    'parties.update',
                    'collaboration.view',
                    'collaboration.comments.manage',
                    'workspace.record_customization.manage',
                ],
            ],

            'workspace_admin' => [
                'name_ar' => 'مسؤول إعدادات النظام',
                'name_en' => 'Workspace Administrator',
                'description_ar' => 'إدارة إعدادات الشركة والتخصيصات والإشعارات دون امتلاك صلاحية المالك.',
                'description_en' => 'Manages workspace settings, customization, and notification rules without ownership.',
                'category' => 'management',
                'permissions' => [
                    'workspace.settings.view',
                    'workspace.settings.manage',
                    'workspace.logo.manage',
                    'workspace.customization.view',
                    'workspace.custom_fields.manage',
                    'workspace.custom_statuses.manage',
                    'workspace.approval_rules.manage',
                    'workspace.record_customization.manage',
                    'notifications.view',
                    'notifications.rules.manage',
                    'audit.system_checks.view',
                ],
            ],

            'communications_admin' => [
                'name_ar' => 'مسؤول تواصل داخلي',
                'name_en' => 'Internal Communications Admin',
                'description_ar' => 'إدارة مساحة الفريق والمجموعات والمحادثات والإشعارات.',
                'description_en' => 'Administers Team Space groups, members, settings, and notifications.',
                'category' => 'staff',
                'permissions' => [
                    'teamspace.view',
                    'teamspace.people.view',
                    'teamspace.groups.create',
                    'teamspace.messages.view',
                    'teamspace.messages.send',
                    'teamspace.members.manage',
                    'teamspace.settings.view',
                    'teamspace.settings.manage',
                    'teamspace.admins.manage',
                    'teamspace.restrictions.manage',
                    'teamspace.library.view',
                    'notifications.view',
                    'notifications.rules.manage',
                ],
            ],

            'readonly_employee' => [
                'name_ar' => 'موظف عرض فقط',
                'name_en' => 'Read-only Employee',
                'description_ar' => 'عرض البيانات الأساسية بدون إنشاء أو تعديل.',
                'description_en' => 'Read-only access to common workspace data.',
                'category' => 'staff',
                'permissions' => [
                    'products.view',
                    'parties.view',
                    'inventory.view',
                    'production.view',
                    'teamspace.view',
                    'teamspace.people.view',
                    'teamspace.messages.view',
                    'notifications.view',
                    'dashboard.view',
                ],
            ],
        ];
    }
}
