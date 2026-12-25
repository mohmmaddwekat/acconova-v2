<?php

namespace App\Services\Workspace\Permissions;

/**
 * Permission groups for the AI assistant, tasks, teams and products.
 */
final class AssistantAndWorkPermissionGroups
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function groups(): array
    {
        return [
            'ai' => [
                'key' => 'ai',
                'title_ar' => 'الذكاء الاصطناعي',
                'title_en' => 'AI Assistant',
                'description_ar' => 'مساعد AccoNova، المحادثات، الذاكرة، الملفات وإدارة الوصول للذكاء الاصطناعي.',
                'description_en' => 'AccoNova assistant, conversations, memory, files and AI access administration.',
                'icon' => 'sparkles',
                'permissions' => [
                    [
                        'key' => 'ai.assistant.use',
                        'label_ar' => 'استخدام مساعد AccoNova AI',
                        'label_en' => 'Use AccoNova AI assistant',
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                    [
                        'key' => 'ai.conversations.manage',
                        'label_ar' => 'إدارة محادثات الذكاء الاصطناعي الشخصية',
                        'label_en' => 'Manage personal AI conversations',
                        'depends' => ['ai.assistant.use'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                    [
                        'key' => 'ai.files.use',
                        'label_ar' => 'استخدام الملفات مع الذكاء الاصطناعي',
                        'label_en' => 'Use files with AI',
                        'depends' => ['ai.assistant.use'],
                    ],
                    [
                        'key' => 'ai.business_data.use',
                        'label_ar' => 'السماح للذكاء الاصطناعي بقراءة بيانات العمل المصرح بها',
                        'label_en' => 'Allow AI to read permitted business data',
                        'depends' => ['ai.assistant.use'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                    [
                        'key' => 'ai.business_advisor.history',
                        'label_ar' => 'حفظ ومراجعة سجل مستشار الأعمال الشخصي',
                        'label_en' => 'Save and review personal Business Advisor history',
                        'depends' => ['ai.assistant.use', 'ai.business_data.use'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant'],
                    ],
                    [
                        'key' => 'ai.business_data.write',
                        'label_ar' => 'السماح للذكاء الاصطناعي بكتابة بيانات العمل المصرح بها',
                        'label_en' => 'Allow AI to write permitted business data',
                        'depends' => ['ai.business_data.use'],
                    ],
                    [
                        'key' => 'ai.admin.configure',
                        'label_ar' => 'إدارة إعدادات ومزود الذكاء الاصطناعي',
                        'label_en' => 'Configure AI provider and settings',
                        'depends' => ['ai.assistant.use'],
                        'builtin' => ['owner', 'admin'],
                    ],
                ],
            ],
            'tasks' => [
                'key' => 'tasks',
                'title_ar' => 'إدارة المهام والمشاريع',
                'title_en' => 'Tasks & Projects',
                'description_ar' => 'إنشاء المهام ونطاق عرضها وإسنادها وتعديلها والمشاريع والتقارير.',
                'description_en' => 'Task creation, visibility, assignment, editing, projects and reports.',
                'icon' => 'tasks',
                'permissions' => [
                    [
                        'key' => 'tasks.create',
                        'label_ar' => 'إنشاء مهام',
                        'label_en' => 'Create tasks',
                    ],
                    [
                        'key' => 'tasks.view_team',
                        'label_ar' => 'عرض مهام القسم',
                        'label_en' => 'View department tasks',
                    ],
                    [
                        'key' => 'tasks.view_all',
                        'label_ar' => 'عرض جميع مهام الشركة',
                        'label_en' => 'View all company tasks',
                    ],
                    [
                        'key' => 'tasks.assign_team',
                        'label_ar' => 'إسناد المهام داخل القسم',
                        'label_en' => 'Assign tasks within department',
                    ],
                    [
                        'key' => 'tasks.assign_all',
                        'label_ar' => 'إسناد المهام لأي موظف',
                        'label_en' => 'Assign tasks to any employee',
                    ],
                    [
                        'key' => 'tasks.update_team',
                        'label_ar' => 'تعديل مهام القسم',
                        'label_en' => 'Edit department tasks',
                    ],
                    [
                        'key' => 'tasks.update_all',
                        'label_ar' => 'تعديل جميع المهام',
                        'label_en' => 'Edit all tasks',
                    ],
                    [
                        'key' => 'tasks.archive',
                        'label_ar' => 'أرشفة المهام',
                        'label_en' => 'Archive tasks',
                    ],
                    [
                        'key' => 'tasks.reports',
                        'label_ar' => 'عرض تقارير المهام',
                        'label_en' => 'View task reports',
                    ],
                    [
                        'key' => 'tasks.projects_manage',
                        'label_ar' => 'إنشاء وإدارة المشاريع',
                        'label_en' => 'Create and manage projects',
                    ],
                ],
            ],
            'teams' => [
                'key' => 'teams',
                'title_ar' => 'الفرق والهيكل التنظيمي',
                'title_en' => 'Teams & Hierarchy',
                'description_ar' => 'الفرق والفرق الفرعية والأعضاء والقادة والمشاريع وعبء العمل.',
                'description_en' => 'Teams, sub-teams, members, leaders, projects and workload.',
                'icon' => 'teams',
                'permissions' => [
                    [
                        'key' => 'teams.view',
                        'label_ar' => 'عرض الفرق والهيكل',
                        'label_en' => 'View teams and hierarchy',
                    ],
                    [
                        'key' => 'teams.create',
                        'label_ar' => 'إنشاء فريق رئيسي',
                        'label_en' => 'Create top-level teams',
                    ],
                    [
                        'key' => 'teams.update',
                        'label_ar' => 'تعديل بيانات الفريق',
                        'label_en' => 'Edit team details',
                    ],
                    [
                        'key' => 'teams.archive',
                        'label_ar' => 'أرشفة الفرق',
                        'label_en' => 'Archive teams',
                    ],
                    [
                        'key' => 'teams.members.manage',
                        'label_ar' => 'إدارة أعضاء الفرق',
                        'label_en' => 'Manage team members',
                    ],
                    [
                        'key' => 'teams.lead.manage',
                        'label_ar' => 'إدارة قائد الفريق',
                        'label_en' => 'Manage team lead',
                    ],
                    [
                        'key' => 'teams.projects.manage',
                        'label_ar' => 'ربط المشاريع بالفرق',
                        'label_en' => 'Link projects to teams',
                    ],
                    [
                        'key' => 'teams.subteams.create',
                        'label_ar' => 'إنشاء فرق فرعية',
                        'label_en' => 'Create sub-teams',
                    ],
                    [
                        'key' => 'teams.subteams.manage',
                        'label_ar' => 'إدارة الفرق الفرعية',
                        'label_en' => 'Manage sub-teams',
                    ],
                    [
                        'key' => 'teams.move',
                        'label_ar' => 'نقل فريق داخل الشجرة',
                        'label_en' => 'Move teams in hierarchy',
                    ],
                    [
                        'key' => 'teams.view_workload',
                        'label_ar' => 'عرض عبء العمل',
                        'label_en' => 'View team workload',
                    ],
                ],
            ],
            'products' => [
                'key' => 'products',
                'title_ar' => 'المنتجات والخدمات',
                'title_en' => 'Products & Services',
                'description_ar' => 'الكتالوج والخدمات والاستيراد والتصدير والتحليلات والوصفات.',
                'description_en' => 'Catalog, services, import/export, insights and recipes.',
                'icon' => 'products',
                'permissions' => [
                    [
                        'key' => 'products.view',
                        'label_ar' => 'عرض المنتجات',
                        'label_en' => 'View products',
                    ],
                    [
                        'key' => 'products.create',
                        'label_ar' => 'إضافة منتج',
                        'label_en' => 'Create products',
                    ],
                    [
                        'key' => 'products.update',
                        'label_ar' => 'تعديل المنتجات',
                        'label_en' => 'Edit products',
                    ],
                    [
                        'key' => 'products.service',
                        'label_ar' => 'تسجيل عمليات الخدمة',
                        'label_en' => 'Record service operations',
                    ],
                    [
                        'key' => 'products.manage',
                        'label_ar' => 'إدارة كاملة للمنتجات',
                        'label_en' => 'Full product management',
                    ],
                    [
                        'key' => 'products.archive',
                        'label_ar' => 'أرشفة واستعادة المنتجات',
                        'label_en' => 'Archive & restore products',
                    ],
                    [
                        'key' => 'products.insights.view',
                        'label_ar' => 'عرض Product 360 والتحليلات',
                        'label_en' => 'View Product 360 & insights',
                        'legacy' => ['products.view'],
                        'depends' => ['products.view'],
                    ],
                    [
                        'key' => 'products.import.preview',
                        'label_ar' => 'معاينة استيراد المنتجات',
                        'label_en' => 'Preview product import',
                        'legacy' => ['products.create'],
                        'depends' => ['products.view'],
                    ],
                    [
                        'key' => 'products.import.commit',
                        'label_ar' => 'تنفيذ استيراد المنتجات',
                        'label_en' => 'Commit product import',
                        'legacy' => ['products.create'],
                        'depends' => ['products.create'],
                    ],
                    [
                        'key' => 'products.export',
                        'label_ar' => 'تصدير المنتجات',
                        'label_en' => 'Export products',
                        'legacy' => ['products.view'],
                        'depends' => ['products.view'],
                    ],
                    [
                        'key' => 'products.bulk.edit',
                        'label_ar' => 'تعديل المنتجات بالجملة',
                        'label_en' => 'Bulk edit products',
                        'legacy' => ['products.update'],
                        'depends' => ['products.update'],
                    ],
                    [
                        'key' => 'products.bulk.actions',
                        'label_ar' => 'عمليات المنتجات الجماعية',
                        'label_en' => 'Bulk product actions',
                        'legacy' => ['products.manage'],
                        'depends' => ['products.view'],
                    ],
                    [
                        'key' => 'products.delete_permanent',
                        'label_ar' => 'حذف منتج نهائيًا',
                        'label_en' => 'Permanently delete products',
                        'legacy' => ['products.archive'],
                        'depends' => ['products.archive'],
                        'builtin' => ['owner', 'admin'],
                    ],
                    [
                        'key' => 'products.production_recipe.view',
                        'label_ar' => 'عرض وصفة الإنتاج',
                        'label_en' => 'View production recipe',
                        'legacy' => ['products.view'],
                        'depends' => ['products.view'],
                    ],
                    [
                        'key' => 'products.production_recipe.manage',
                        'label_ar' => 'إدارة وصفة الإنتاج',
                        'label_en' => 'Manage production recipe',
                        'legacy' => ['products.update'],
                        'depends' => ['products.update'],
                    ],
                    [
                        'key' => 'products.production_history.view',
                        'label_ar' => 'عرض تاريخ الإنتاج للمنتج',
                        'label_en' => 'View product production history',
                        'legacy' => ['products.view'],
                        'depends' => ['products.view'],
                    ],
                    [
                        'key' => 'products.service_operations.view',
                        'label_ar' => 'عرض عمليات الخدمة',
                        'label_en' => 'View service operations',
                        'legacy' => ['products.view'],
                        'depends' => ['products.view'],
                    ],
                ],
            ],
        ];
    }
}
