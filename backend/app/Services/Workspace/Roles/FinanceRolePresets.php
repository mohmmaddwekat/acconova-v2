<?php

namespace App\Services\Workspace\Roles;

/**
 * Role presets for accounting and finance roles.
 */
final class FinanceRolePresets
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function presets(): array
    {
        return [
            'accountant' => [
                'name_ar' => 'محاسب',
                'name_en' => 'Accountant',
                'description_ar' => 'عمليات المصاريف والمدفوعات اليومية مع عرض بيانات التشغيل.',
                'description_en' => 'Daily financial operations with operational read access.',
                'category' => 'finance',
                'permissions' => [
                    'products.view',
                    'parties.view',
                    'inventory.view',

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
                ],
            ],

            'finance_manager' => [
                'name_ar' => 'مدير مالي',
                'name_en' => 'Finance Manager',
                'description_ar' => 'صلاحيات مالية كاملة مع الوصول لمستحقات الموظفين.',
                'description_en' => 'Full financial operations including employee payroll.',
                'category' => 'finance',
                'permissions' => [
                    'products.view',
                    'parties.view',
                    'inventory.view',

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
                    'staff.pay',
                ],
            ],
        ];
    }
}
