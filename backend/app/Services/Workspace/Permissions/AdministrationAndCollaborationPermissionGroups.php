<?php

namespace App\Services\Workspace\Permissions;

/**
 * Permission groups for audit, staff, collaboration, team space and workspace administration.
 */
final class AdministrationAndCollaborationPermissionGroups
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function groups(): array
    {
        return [
            'audit_admin' => [
                'key' => 'audit_admin',
                'title_ar' => 'التدقيق والاستعادة',
                'title_en' => 'Audit & Recovery',
                'description_ar' => 'مركز التدقيق وسجل العمليات الجماعية والاستعادة وفحوصات النظام.',
                'description_en' => 'Audit center, bulk history, restore center and system checks.',
                'icon' => 'audit',
                'permissions' => [
                    [
                        'key' => 'audit.center.view',
                        'label_ar' => 'عرض مركز التدقيق',
                        'label_en' => 'View audit center',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                    ],
                    [
                        'key' => 'audit.bulk_actions.view',
                        'label_ar' => 'عرض سجل العمليات الجماعية',
                        'label_en' => 'View bulk action history',
                        'builtin' => ['owner', 'admin', 'manager'],
                    ],
                    [
                        'key' => 'audit.restore.view',
                        'label_ar' => 'عرض مركز الاستعادة',
                        'label_en' => 'View restore center',
                        'builtin' => ['owner', 'admin'],
                    ],
                    [
                        'key' => 'audit.restore.execute',
                        'label_ar' => 'تنفيذ الاستعادة',
                        'label_en' => 'Restore archived records',
                        'depends' => ['audit.restore.view'],
                        'builtin' => ['owner', 'admin'],
                    ],
                    [
                        'key' => 'audit.system_checks.view',
                        'label_ar' => 'عرض فحوصات النظام',
                        'label_en' => 'View system checks',
                        'builtin' => ['owner', 'admin'],
                    ],
                ],
            ],
            'staff' => [
                'key' => 'staff',
                'title_ar' => 'الموظفون والموارد البشرية',
                'title_en' => 'Employees & HR',
                'description_ar' => 'الدليل والحضور والمستحقات والاستيراد والدعوات والتصحيحات.',
                'description_en' => 'Directory, attendance, payroll, import, invitations and corrections.',
                'icon' => 'staff',
                'permissions' => [
                    [
                        'key' => 'staff.team_view',
                        'label_ar' => 'عرض موظفي القسم',
                        'label_en' => 'View department staff',
                    ],
                    [
                        'key' => 'staff.team_manage',
                        'label_ar' => 'إدارة موظفي القسم',
                        'label_en' => 'Manage department staff',
                    ],
                    [
                        'key' => 'staff.team_attendance',
                        'label_ar' => 'إدارة حضور القسم',
                        'label_en' => 'Manage department attendance',
                    ],
                    [
                        'key' => 'staff.team_pay',
                        'label_ar' => 'عرض/إدارة مستحقات القسم',
                        'label_en' => 'Department payroll',
                    ],
                    [
                        'key' => 'staff.view',
                        'label_ar' => 'عرض جميع الموظفين',
                        'label_en' => 'View all employees',
                    ],
                    [
                        'key' => 'staff.manage',
                        'label_ar' => 'إدارة جميع الموظفين',
                        'label_en' => 'Manage all employees',
                    ],
                    [
                        'key' => 'staff.attendance',
                        'label_ar' => 'إدارة حضور الشركة',
                        'label_en' => 'Company attendance',
                    ],
                    [
                        'key' => 'staff.pay',
                        'label_ar' => 'إدارة مستحقات الشركة',
                        'label_en' => 'Company payroll',
                    ],
                    [
                        'key' => 'staff.import',
                        'label_ar' => 'استيراد الموظفين',
                        'label_en' => 'Import employees',
                    ],
                    [
                        'key' => 'staff.insights.view',
                        'label_ar' => 'عرض تحليلات الموظفين',
                        'label_en' => 'View staff insights',
                        'legacy' => ['staff.view', 'staff.team_view'],
                    ],
                    [
                        'key' => 'staff.invitations.manage',
                        'label_ar' => 'إرسال وإدارة دعوات الموظفين',
                        'label_en' => 'Manage staff invitations',
                        'legacy' => ['staff.manage', 'staff.team_manage'],
                    ],
                    [
                        'key' => 'staff.corrections.manage',
                        'label_ar' => 'تصحيح سجلات الموظفين',
                        'label_en' => 'Correct staff records',
                        'legacy' => ['staff.manage', 'staff.team_manage'],
                    ],
                    [
                        'key' => 'staff.delete',
                        'label_ar' => 'حذف سجل موظف',
                        'label_en' => 'Delete staff records',
                        'legacy' => ['staff.manage'],
                    ],
                    [
                        'key' => 'staff.workforce.view',
                        'label_ar' => 'عرض تفاصيل Workforce',
                        'label_en' => 'View workforce details',
                        'legacy' => ['staff.view', 'staff.team_view'],
                    ],
                    [
                        'key' => 'staff.workforce.adjustments.manage',
                        'label_ar' => 'إدارة تعديلات واستحقاقات الموظف',
                        'label_en' => 'Manage workforce adjustments',
                        'legacy' => ['staff.pay', 'staff.team_pay'],
                    ],
                ],
            ],
            'collaboration' => [
                'key' => 'collaboration',
                'title_ar' => 'التعاون داخل السجلات',
                'title_en' => 'Record Collaboration',
                'description_ar' => 'التعليقات والوسوم والمرفقات والتذكيرات والعلاقات داخل السجلات.',
                'description_en' => 'Comments, tags, attachments, reminders and record relationships.',
                'icon' => 'collaboration',
                'permissions' => [
                    [
                        'key' => 'collaboration.view',
                        'label_ar' => 'عرض التعاون داخل السجلات',
                        'label_en' => 'View record collaboration',
                    ],
                    [
                        'key' => 'collaboration.tags.manage',
                        'label_ar' => 'إدارة الوسوم',
                        'label_en' => 'Manage record tags',
                        'depends' => ['collaboration.view'],
                    ],
                    [
                        'key' => 'collaboration.comments.manage',
                        'label_ar' => 'إضافة التعليقات والمنشن',
                        'label_en' => 'Add comments & mentions',
                        'depends' => ['collaboration.view'],
                    ],
                    [
                        'key' => 'collaboration.attachments.manage',
                        'label_ar' => 'إدارة المرفقات',
                        'label_en' => 'Manage attachments',
                        'depends' => ['collaboration.view'],
                    ],
                    [
                        'key' => 'collaboration.reminders.manage',
                        'label_ar' => 'إدارة التذكيرات',
                        'label_en' => 'Manage reminders',
                        'depends' => ['collaboration.view'],
                    ],
                    [
                        'key' => 'collaboration.relationships.manage',
                        'label_ar' => 'إدارة علاقات العملاء/الموردين',
                        'label_en' => 'Manage party relationships',
                        'legacy' => ['parties.manage'],
                        'depends' => ['collaboration.view'],
                    ],
                ],
            ],
            'teamspace' => [
                'key' => 'teamspace',
                'title_ar' => 'مساحة الفريق والمراسلة',
                'title_en' => 'Team Space & Messaging',
                'description_ar' => 'المحادثات والرسائل والأعضاء والإعدادات والمكتبة والإشراف.',
                'description_en' => 'Conversations, messages, members, settings, library and moderation.',
                'icon' => 'teamspace',
                'permissions' => [
                    [
                        'key' => 'teamspace.view',
                        'label_ar' => 'فتح مساحة الفريق',
                        'label_en' => 'View Team Space',
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                    [
                        'key' => 'teamspace.people.view',
                        'label_ar' => 'عرض دليل الأشخاص',
                        'label_en' => 'View people directory',
                        'depends' => ['teamspace.view'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                    [
                        'key' => 'teamspace.groups.create',
                        'label_ar' => 'إنشاء محادثة جماعية',
                        'label_en' => 'Create group conversations',
                        'depends' => ['teamspace.view'],
                        'builtin' => ['owner', 'admin', 'manager'],
                    ],
                    [
                        'key' => 'teamspace.messages.view',
                        'label_ar' => 'عرض الرسائل',
                        'label_en' => 'View messages',
                        'depends' => ['teamspace.view'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                    [
                        'key' => 'teamspace.messages.send',
                        'label_ar' => 'إرسال وتعديل الرسائل',
                        'label_en' => 'Send/edit messages',
                        'depends' => ['teamspace.view'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                    [
                        'key' => 'teamspace.members.manage',
                        'label_ar' => 'إدارة أعضاء المحادثة',
                        'label_en' => 'Manage conversation members',
                        'depends' => ['teamspace.view'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                    [
                        'key' => 'teamspace.settings.view',
                        'label_ar' => 'عرض إعدادات المحادثة',
                        'label_en' => 'View conversation settings',
                        'depends' => ['teamspace.view'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                    [
                        'key' => 'teamspace.settings.manage',
                        'label_ar' => 'إدارة إعدادات المحادثة',
                        'label_en' => 'Manage conversation settings',
                        'depends' => ['teamspace.view'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                    [
                        'key' => 'teamspace.admins.manage',
                        'label_ar' => 'إدارة مشرفي المحادثة',
                        'label_en' => 'Manage conversation admins',
                        'depends' => ['teamspace.view'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                    [
                        'key' => 'teamspace.restrictions.manage',
                        'label_ar' => 'إدارة قيود الأعضاء',
                        'label_en' => 'Manage member restrictions',
                        'depends' => ['teamspace.view'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                    [
                        'key' => 'teamspace.library.view',
                        'label_ar' => 'عرض مكتبة المحادثة',
                        'label_en' => 'View conversation library',
                        'depends' => ['teamspace.view'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                ],
            ],
            'workspace' => [
                'key' => 'workspace',
                'title_ar' => 'إعدادات مساحة العمل',
                'title_en' => 'Workspace Administration',
                'description_ar' => 'الأقسام والإعدادات والتخصيص والإشعارات. إدارة الأدوار تبقى للمالك فقط.',
                'description_en' => 'Departments, settings, customization and notifications. Role administration remains Owner-only.',
                'icon' => 'workspace',
                'permissions' => [
                    [
                        'key' => 'departments.view',
                        'label_ar' => 'عرض الأقسام',
                        'label_en' => 'View departments',
                        'builtin' => ['owner', 'admin', 'manager'],
                    ],
                    [
                        'key' => 'departments.manage',
                        'label_ar' => 'إدارة الأقسام',
                        'label_en' => 'Manage departments',
                        'depends' => ['departments.view'],
                        'builtin' => ['owner', 'admin', 'manager'],
                    ],
                    [
                        'key' => 'workspace.settings.view',
                        'label_ar' => 'عرض إعدادات الشركة',
                        'label_en' => 'View workspace settings',
                        'builtin' => ['owner', 'admin'],
                    ],
                    [
                        'key' => 'workspace.settings.manage',
                        'label_ar' => 'تعديل إعدادات الشركة',
                        'label_en' => 'Manage workspace settings',
                        'depends' => ['workspace.settings.view'],
                        'builtin' => ['owner', 'admin'],
                    ],
                    [
                        'key' => 'workspace.logo.manage',
                        'label_ar' => 'تغيير شعار الشركة',
                        'label_en' => 'Manage workspace logo',
                        'depends' => ['workspace.settings.view'],
                        'builtin' => ['owner', 'admin'],
                    ],
                    [
                        'key' => 'workspace.customization.view',
                        'label_ar' => 'عرض التخصيصات',
                        'label_en' => 'View workspace customization',
                        'builtin' => ['owner', 'admin'],
                    ],
                    [
                        'key' => 'workspace.custom_fields.manage',
                        'label_ar' => 'إدارة الحقول المخصصة',
                        'label_en' => 'Manage custom fields',
                        'depends' => ['workspace.customization.view'],
                        'builtin' => ['owner', 'admin'],
                    ],
                    [
                        'key' => 'workspace.custom_statuses.manage',
                        'label_ar' => 'إدارة الحالات المخصصة',
                        'label_en' => 'Manage custom statuses',
                        'depends' => ['workspace.customization.view'],
                        'builtin' => ['owner', 'admin'],
                    ],
                    [
                        'key' => 'workspace.approval_rules.manage',
                        'label_ar' => 'إدارة قواعد الموافقة',
                        'label_en' => 'Manage approval rules',
                        'depends' => ['workspace.customization.view'],
                        'builtin' => ['owner', 'admin'],
                    ],
                    [
                        'key' => 'workspace.record_customization.manage',
                        'label_ar' => 'تعديل تخصيصات السجلات',
                        'label_en' => 'Manage record customization',
                        'depends' => ['workspace.customization.view'],
                    ],
                    [
                        'key' => 'notifications.view',
                        'label_ar' => 'عرض الإشعارات',
                        'label_en' => 'View notifications',
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                    [
                        'key' => 'notifications.rules.manage',
                        'label_ar' => 'إدارة قواعد الإشعارات',
                        'label_en' => 'Manage notification rules',
                        'depends' => ['notifications.view'],
                        'builtin' => ['owner', 'admin', 'manager'],
                    ],
                    [
                        'key' => 'notifications.read.manage',
                        'label_ar' => 'تحديث حالة قراءة الإشعارات',
                        'label_en' => 'Manage notification read state',
                        'legacy' => ['notifications.view'],
                        'depends' => ['notifications.view'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                ],
            ],
        ];
    }
}
