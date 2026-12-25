<?php

namespace App\Services\Workspace\Permissions;

/**
 * Permission groups for commercial operations and business controls.
 */
final class CommercialAndControlsPermissionGroups
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function groups(): array
    {
        return [
            'commercial_operations' => [
                'key' => 'commercial_operations',
                'title_ar' => 'المبيعات والمشتريات التشغيلية',
                'title_en' => 'Commercial Operations',
                'description_ar' => 'العروض والأوامر والمرتجعات والضمانات والدفعات غير المخصصة وAging.',
                'description_en' => 'Quotes, orders, returns, warranties, unallocated cash and aging.',
                'icon' => 'operations',
                'permissions' => [
                    [
                        'key' => 'operations.unallocated.view',
                        'label_ar' => 'عرض الدفعات غير المخصصة',
                        'label_en' => 'View unallocated cash',
                        'legacy' => ['finance.cash.view'],
                    ],
                    [
                        'key' => 'operations.unallocated.allocate',
                        'label_ar' => 'تخصيص دفعة غير مخصصة',
                        'label_en' => 'Allocate unallocated cash',
                        'legacy' => ['finance.cash.receive', 'finance.cash.pay'],
                        'depends' => ['finance.cash.view'],
                    ],
                    [
                        'key' => 'operations.collections.view',
                        'label_ar' => 'عرض متابعة التحصيل',
                        'label_en' => 'View collections',
                        'legacy' => ['finance.sales.view', 'finance.cash.view'],
                    ],
                    [
                        'key' => 'operations.ar_aging.view',
                        'label_ar' => 'عرض أعمار ذمم العملاء',
                        'label_en' => 'View A/R aging',
                        'legacy' => ['finance.sales.view'],
                    ],
                    [
                        'key' => 'operations.ap_aging.view',
                        'label_ar' => 'عرض أعمار ذمم الموردين',
                        'label_en' => 'View A/P aging',
                        'legacy' => ['finance.purchases.view'],
                    ],
                    [
                        'key' => 'operations.promises.view',
                        'label_ar' => 'عرض وعود الدفع',
                        'label_en' => 'View payment promises',
                        'legacy' => ['parties.view'],
                    ],
                    [
                        'key' => 'operations.promises.manage',
                        'label_ar' => 'إدارة وعود الدفع',
                        'label_en' => 'Manage payment promises',
                        'legacy' => ['parties.manage'],
                        'depends' => ['parties.view'],
                    ],
                    [
                        'key' => 'operations.pipeline.view',
                        'label_ar' => 'عرض CRM Pipeline',
                        'label_en' => 'View CRM pipeline',
                        'legacy' => ['parties.view'],
                    ],
                    [
                        'key' => 'operations.pipeline.manage',
                        'label_ar' => 'إدارة CRM Pipeline',
                        'label_en' => 'Manage CRM pipeline',
                        'legacy' => ['parties.manage'],
                        'depends' => ['parties.view'],
                    ],
                    [
                        'key' => 'operations.backorders.view',
                        'label_ar' => 'عرض Backorders',
                        'label_en' => 'View backorders',
                        'legacy' => ['finance.sales.view', 'inventory.view'],
                    ],
                    [
                        'key' => 'operations.returns.view',
                        'label_ar' => 'عرض المرتجعات',
                        'label_en' => 'View returns',
                        'legacy' => ['finance.sales.view', 'finance.purchases.view'],
                    ],
                    [
                        'key' => 'operations.returns.manage',
                        'label_ar' => 'إدارة المرتجعات',
                        'label_en' => 'Manage returns',
                        'legacy' => ['finance.sales.manage', 'finance.purchases.manage'],
                    ],
                    [
                        'key' => 'operations.warranties.view',
                        'label_ar' => 'عرض الضمانات',
                        'label_en' => 'View warranties',
                        'legacy' => ['products.view'],
                    ],
                    [
                        'key' => 'operations.warranties.manage',
                        'label_ar' => 'إدارة الضمانات والمطالبات',
                        'label_en' => 'Manage warranties & claims',
                        'legacy' => ['products.manage'],
                        'depends' => ['products.view'],
                    ],
                    [
                        'key' => 'operations.serials.view',
                        'label_ar' => 'عرض الأرقام التسلسلية',
                        'label_en' => 'View serial numbers',
                        'legacy' => ['inventory.view'],
                    ],
                    [
                        'key' => 'operations.serials.manage',
                        'label_ar' => 'إدارة الأرقام التسلسلية',
                        'label_en' => 'Manage serial numbers',
                        'legacy' => ['inventory.manage'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'operations.batches.view',
                        'label_ar' => 'عرض الدفعات/التشغيلات',
                        'label_en' => 'View batches/lots',
                        'legacy' => ['inventory.view'],
                    ],
                    [
                        'key' => 'operations.batches.manage',
                        'label_ar' => 'إدارة الدفعات/التشغيلات',
                        'label_en' => 'Manage batches/lots',
                        'legacy' => ['inventory.manage'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'operations.quotations.view',
                        'label_ar' => 'عرض عروض الأسعار',
                        'label_en' => 'View quotations',
                        'legacy' => ['finance.sales.view'],
                    ],
                    [
                        'key' => 'operations.quotations.manage',
                        'label_ar' => 'إدارة عروض الأسعار',
                        'label_en' => 'Manage quotations',
                        'legacy' => ['finance.sales.manage'],
                        'depends' => ['finance.sales.view'],
                    ],
                    [
                        'key' => 'operations.quotations.convert',
                        'label_ar' => 'تحويل عرض السعر إلى فاتورة',
                        'label_en' => 'Convert quotations',
                        'legacy' => ['finance.sales.manage'],
                        'depends' => ['finance.sales.view'],
                    ],
                    [
                        'key' => 'operations.proformas.view',
                        'label_ar' => 'عرض Proforma',
                        'label_en' => 'View proformas',
                        'legacy' => ['finance.sales.view'],
                    ],
                    [
                        'key' => 'operations.proformas.manage',
                        'label_ar' => 'إدارة Proforma',
                        'label_en' => 'Manage proformas',
                        'legacy' => ['finance.sales.manage'],
                        'depends' => ['finance.sales.view'],
                    ],
                    [
                        'key' => 'operations.proformas.convert',
                        'label_ar' => 'تحويل Proforma',
                        'label_en' => 'Convert proformas',
                        'legacy' => ['finance.sales.manage'],
                        'depends' => ['finance.sales.view'],
                    ],
                    [
                        'key' => 'operations.sales_orders.view',
                        'label_ar' => 'عرض أوامر البيع',
                        'label_en' => 'View sales orders',
                        'legacy' => ['finance.sales.view'],
                    ],
                    [
                        'key' => 'operations.sales_orders.manage',
                        'label_ar' => 'إدارة أوامر البيع',
                        'label_en' => 'Manage sales orders',
                        'legacy' => ['finance.sales.manage'],
                        'depends' => ['finance.sales.view'],
                    ],
                    [
                        'key' => 'operations.sales_orders.convert',
                        'label_ar' => 'تحويل أمر بيع إلى فاتورة',
                        'label_en' => 'Convert sales orders',
                        'legacy' => ['finance.sales.manage'],
                        'depends' => ['finance.sales.view'],
                    ],
                    [
                        'key' => 'operations.purchase_orders.view',
                        'label_ar' => 'عرض أوامر الشراء',
                        'label_en' => 'View purchase orders',
                        'legacy' => ['finance.purchases.view'],
                    ],
                    [
                        'key' => 'operations.purchase_orders.manage',
                        'label_ar' => 'إدارة أوامر الشراء',
                        'label_en' => 'Manage purchase orders',
                        'legacy' => ['finance.purchases.manage'],
                        'depends' => ['finance.purchases.view'],
                    ],
                    [
                        'key' => 'operations.purchase_orders.convert',
                        'label_ar' => 'تحويل أمر شراء إلى فاتورة',
                        'label_en' => 'Convert purchase orders',
                        'legacy' => ['finance.purchases.manage'],
                        'depends' => ['finance.purchases.view'],
                    ],
                ],
            ],
            'business_controls' => [
                'key' => 'business_controls',
                'title_ar' => 'الضوابط والتكاليف والمصاريف',
                'title_en' => 'Business Controls & Costs',
                'description_ar' => 'الميزانيات والحدود والمصاريف والعهد والتكاليف والعقود وجودة البيانات.',
                'description_en' => 'Budgets, limits, expenses, petty cash, landed costs, contracts and data quality.',
                'icon' => 'controls',
                'permissions' => [
                    [
                        'key' => 'controls.lookups.view',
                        'label_ar' => 'عرض بيانات مساعدة للضوابط',
                        'label_en' => 'View control lookups',
                    ],
                    [
                        'key' => 'controls.expiry_alerts.view',
                        'label_ar' => 'عرض تنبيهات الانتهاء',
                        'label_en' => 'View expiry alerts',
                        'legacy' => ['parties.view', 'products.view'],
                    ],
                    [
                        'key' => 'controls.landed_costs.view',
                        'label_ar' => 'عرض التكاليف المحملة',
                        'label_en' => 'View landed costs',
                        'legacy' => ['finance.purchases.view'],
                    ],
                    [
                        'key' => 'controls.landed_costs.manage',
                        'label_ar' => 'إدارة التكاليف المحملة',
                        'label_en' => 'Manage landed costs',
                        'legacy' => ['finance.purchases.manage'],
                        'depends' => ['finance.purchases.view'],
                    ],
                    [
                        'key' => 'controls.exchange_rates.view',
                        'label_ar' => 'عرض أسعار الصرف',
                        'label_en' => 'View exchange rates',
                        'legacy' => ['finance.cash.view'],
                    ],
                    [
                        'key' => 'controls.budgets.view',
                        'label_ar' => 'عرض الميزانيات',
                        'label_en' => 'View budgets',
                        'legacy' => ['finance.cash.view'],
                    ],
                    [
                        'key' => 'controls.budgets.manage',
                        'label_ar' => 'إدارة الميزانيات',
                        'label_en' => 'Manage budgets',
                        'legacy' => ['finance.cash.correct'],
                        'depends' => ['finance.cash.view'],
                    ],
                    [
                        'key' => 'controls.spending_limits.view',
                        'label_ar' => 'عرض حدود الإنفاق',
                        'label_en' => 'View spending limits',
                    ],
                    [
                        'key' => 'controls.spending_limits.manage',
                        'label_ar' => 'إدارة حدود الإنفاق',
                        'label_en' => 'Manage spending limits',
                        'builtin' => ['owner', 'admin', 'manager'],
                    ],
                    [
                        'key' => 'controls.expense_claims.view',
                        'label_ar' => 'عرض مطالبات المصاريف',
                        'label_en' => 'View expense claims',
                    ],
                    [
                        'key' => 'controls.expense_claims.create',
                        'label_ar' => 'إنشاء مطالبة مصروف',
                        'label_en' => 'Create expense claims',
                    ],
                    [
                        'key' => 'controls.expense_claims.manage',
                        'label_ar' => 'تعديل وإدارة مطالبات المصاريف',
                        'label_en' => 'Edit & manage expense claims',
                        'depends' => ['controls.expense_claims.view'],
                    ],
                    [
                        'key' => 'controls.expense_claims.review',
                        'label_ar' => 'مراجعة مطالبات المصاريف',
                        'label_en' => 'Review expense claims',
                        'legacy' => ['finance.approvals.review'],
                    ],
                    [
                        'key' => 'controls.expense_claims.receipts.manage',
                        'label_ar' => 'إدارة إيصالات المطالبات',
                        'label_en' => 'Manage expense claim receipts',
                        'depends' => ['controls.expense_claims.view'],
                    ],
                    [
                        'key' => 'controls.petty_cash.view',
                        'label_ar' => 'عرض العهدة النقدية',
                        'label_en' => 'View petty cash',
                        'legacy' => ['finance.cash.view'],
                    ],
                    [
                        'key' => 'controls.petty_cash.manage',
                        'label_ar' => 'إدارة صناديق العهدة',
                        'label_en' => 'Manage petty cash funds',
                        'legacy' => ['finance.cash.pay'],
                        'depends' => ['finance.cash.view'],
                    ],
                    [
                        'key' => 'controls.petty_cash.transactions.manage',
                        'label_ar' => 'تسجيل حركات العهدة',
                        'label_en' => 'Record petty cash transactions',
                        'legacy' => ['finance.cash.pay'],
                        'depends' => ['controls.petty_cash.view'],
                    ],
                    [
                        'key' => 'controls.recurring_expenses.view',
                        'label_ar' => 'عرض المصاريف المتكررة',
                        'label_en' => 'View recurring expenses',
                        'legacy' => ['finance.cash.view'],
                    ],
                    [
                        'key' => 'controls.recurring_expenses.manage',
                        'label_ar' => 'إدارة المصاريف المتكررة',
                        'label_en' => 'Manage recurring expenses',
                        'legacy' => ['finance.cash.pay'],
                        'depends' => ['finance.cash.view'],
                    ],
                    [
                        'key' => 'controls.contracts.view',
                        'label_ar' => 'عرض العقود',
                        'label_en' => 'View contracts',
                        'legacy' => ['parties.view'],
                    ],
                    [
                        'key' => 'controls.contracts.manage',
                        'label_ar' => 'إدارة العقود',
                        'label_en' => 'Manage contracts',
                        'legacy' => ['parties.manage'],
                        'depends' => ['parties.view'],
                    ],
                    [
                        'key' => 'controls.document_expiry.view',
                        'label_ar' => 'عرض انتهاء الوثائق',
                        'label_en' => 'View document expiry',
                    ],
                    [
                        'key' => 'controls.document_expiry.manage',
                        'label_ar' => 'إدارة وثائق الانتهاء',
                        'label_en' => 'Manage expiring documents',
                    ],
                    [
                        'key' => 'controls.data_quality.view',
                        'label_ar' => 'عرض مركز جودة البيانات',
                        'label_en' => 'View data quality center',
                    ],
                ],
            ],
        ];
    }
}
