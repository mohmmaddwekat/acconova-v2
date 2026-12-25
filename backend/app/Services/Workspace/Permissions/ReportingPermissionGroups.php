<?php

namespace App\Services\Workspace\Permissions;

/**
 * Permission groups for reports and the dashboard.
 */
final class ReportingPermissionGroups
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function groups(): array
    {
        return [
            'reports' => [
                'key' => 'reports',
                'title_ar' => 'التقارير والتحليلات',
                'title_en' => 'Reports & Analytics',
                'description_ar' => 'بناء وتشغيل التقارير، Drill-down، الرسوم، التعليقات، الـSnapshots واللوحات.',
                'description_en' => 'Report builder/studio, drill-down, charts, comments, snapshots and boards.',
                'icon' => 'reports',
                'permissions' => [
                    [
                        'key' => 'reports.view',
                        'label_ar' => 'فتح مركز التقارير',
                        'label_en' => 'Open reports center',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                    ],
                    [
                        'key' => 'reports.cheque_register.view',
                        'label_ar' => 'عرض كشف الشيكات وتصديره',
                        'label_en' => 'View and export the cheque register',
                        'depends' => ['reports.view', 'finance.cash.view'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant'],
                    ],
                    [
                        'key' => 'reports.contracts.view',
                        'label_ar' => 'عرض تقرير العقود والتزاماتها',
                        'label_en' => 'View contracts and obligations report',
                        'depends' => ['reports.view', 'finance.contracts.view'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant'],
                    ],
                    [
                        'key' => 'reports.actual_cash_flow.view',
                        'label_ar' => 'عرض التدفقات النقدية المثبتة',
                        'label_en' => 'View evidenced cash flows',
                        'depends' => ['reports.view', 'finance.cash.view', 'finance.reconciliation.view'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant'],
                    ],
                    [
                        'key' => 'reports.ledger_activity.view',
                        'label_ar' => 'عرض حقوق الملكية وحركة حسابات الأستاذ',
                        'label_en' => 'View equity and ledger account activity',
                        'depends' => ['reports.view', 'finance.cash.view', 'finance.sales.view', 'finance.purchases.view'],
                        'builtin' => ['owner', 'admin', 'manager', 'accountant'],
                    ],
                    [
                        'key' => 'reports.builder.view',
                        'label_ar' => 'عرض التقارير المخصصة',
                        'label_en' => 'View custom reports',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.builder.create',
                        'label_ar' => 'إنشاء تقرير مخصص',
                        'label_en' => 'Create custom reports',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.builder.update',
                        'label_ar' => 'تعديل تقرير مخصص',
                        'label_en' => 'Edit custom reports',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.builder.delete',
                        'label_ar' => 'حذف تقرير مخصص',
                        'label_en' => 'Delete custom reports',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.builder.run',
                        'label_ar' => 'تشغيل Report Builder',
                        'label_en' => 'Run custom reports',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.builder.versions.view',
                        'label_ar' => 'عرض تاريخ نسخ التقرير',
                        'label_en' => 'View report versions',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.builder.versions.restore',
                        'label_ar' => 'استعادة نسخة تقرير',
                        'label_en' => 'Restore report versions',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.studio.view',
                        'label_ar' => 'فتح Report Studio',
                        'label_en' => 'Open Report Studio',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.studio.run',
                        'label_ar' => 'تشغيل تقارير Studio',
                        'label_en' => 'Run Studio reports',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.studio.drill_down',
                        'label_ar' => 'استخدام Drill-Down',
                        'label_en' => 'Use report drill-down',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.studio.visualizations.manage',
                        'label_ar' => 'حفظ الرسوم والتصورات',
                        'label_en' => 'Manage report visualizations',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.studio.configuration.manage',
                        'label_ar' => 'حفظ إعدادات التقرير',
                        'label_en' => 'Manage report configurations',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.studio.natural_language',
                        'label_ar' => 'استخدام البحث باللغة الطبيعية',
                        'label_en' => 'Use natural-language reports',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.studio.snapshots.create',
                        'label_ar' => 'حفظ Report Snapshot',
                        'label_en' => 'Create report snapshots',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.studio.annotations.manage',
                        'label_ar' => 'إدارة ملاحظات التقارير',
                        'label_en' => 'Manage report annotations',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.studio.comments.manage',
                        'label_ar' => 'التعليق والتعاون على التقارير',
                        'label_en' => 'Comment & collaborate on reports',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.studio.approvals.review',
                        'label_ar' => 'اعتماد التقارير',
                        'label_en' => 'Approve/sign-off reports',
                        'legacy' => ['finance.approvals.review'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.studio.targets.manage',
                        'label_ar' => 'إدارة Targets داخل التقارير',
                        'label_en' => 'Manage report targets',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.studio.presets.manage',
                        'label_ar' => 'إدارة فلاتر Presets',
                        'label_en' => 'Manage report presets',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.studio.boards.manage',
                        'label_ar' => 'إدارة Report Boards',
                        'label_en' => 'Manage report boards',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.scheduled.view',
                        'label_ar' => 'عرض التقارير المجدولة',
                        'label_en' => 'View scheduled reports',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['reports.view'],
                    ],
                    [
                        'key' => 'reports.scheduled.create',
                        'label_ar' => 'إنشاء تقرير مجدول',
                        'label_en' => 'Create scheduled reports',
                        'depends' => ['reports.scheduled.view'],
                        'builtin' => ['owner', 'admin', 'manager'],
                    ],
                    [
                        'key' => 'reports.scheduled.update',
                        'label_ar' => 'تعديل تقرير مجدول',
                        'label_en' => 'Edit scheduled reports',
                        'depends' => ['reports.scheduled.view'],
                        'builtin' => ['owner', 'admin', 'manager'],
                    ],
                    [
                        'key' => 'reports.scheduled.run',
                        'label_ar' => 'تشغيل تقرير مجدول يدويًا',
                        'label_en' => 'Run scheduled reports',
                        'depends' => ['reports.scheduled.view'],
                        'builtin' => ['owner', 'admin', 'manager'],
                    ],
                ],
            ],
            'dashboard' => [
                'key' => 'dashboard',
                'title_ar' => 'لوحة التحكم والذكاء',
                'title_en' => 'Dashboard & Intelligence',
                'description_ar' => 'التخصيص والأهداف والنبض التجاري والمتابعات والتحليلات.',
                'description_en' => 'Dashboard customization, targets, business pulse and intelligence.',
                'icon' => 'dashboard',
                'permissions' => [
                    [
                        'key' => 'dashboard.view',
                        'label_ar' => 'عرض لوحة التحكم',
                        'label_en' => 'View dashboard',
                        'builtin' => ['owner', 'admin', 'manager', 'accountant', 'employee'],
                    ],
                    [
                        'key' => 'dashboard.customize',
                        'label_ar' => 'تخصيص Widgets لوحة التحكم',
                        'label_en' => 'Customize dashboard widgets',
                        'depends' => ['dashboard.view'],
                        'builtin' => ['owner', 'admin', 'manager'],
                    ],
                    [
                        'key' => 'dashboard.targets.manage',
                        'label_ar' => 'إدارة أهداف KPI',
                        'label_en' => 'Manage KPI targets',
                        'depends' => ['dashboard.view'],
                        'builtin' => ['owner', 'admin', 'manager'],
                    ],
                    [
                        'key' => 'intelligence.business_pulse.view',
                        'label_ar' => 'عرض Business Pulse',
                        'label_en' => 'View Business Pulse',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['dashboard.view'],
                    ],
                    [
                        'key' => 'intelligence.followups.view',
                        'label_ar' => 'عرض قائمة المتابعات',
                        'label_en' => 'View follow-up queue',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['dashboard.view'],
                    ],
                    [
                        'key' => 'intelligence.cashflow.view',
                        'label_ar' => 'عرض ذكاء التدفق النقدي',
                        'label_en' => 'View cashflow intelligence',
                        'legacy' => ['finance.cash.view'],
                        'depends' => ['dashboard.view'],
                    ],
                    [
                        'key' => 'intelligence.anomalies.view',
                        'label_ar' => 'عرض مركز الشذوذ والتنبيهات',
                        'label_en' => 'View anomaly center',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view', 'finance.cash.view'],
                        'depends' => ['dashboard.view'],
                    ],
                    [
                        'key' => 'intelligence.customers.view',
                        'label_ar' => 'عرض ذكاء العملاء',
                        'label_en' => 'View customer intelligence',
                        'legacy' => ['parties.view'],
                        'depends' => ['dashboard.view'],
                    ],
                ],
            ],
        ];
    }
}
