<?php

namespace App\Services\Workspace\Permissions;

/**
 * Permission groups for parties, inventory and production.
 */
final class PartiesStockAndProductionPermissionGroups
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function groups(): array
    {
        return [
            'parties' => [
                'key' => 'parties',
                'title_ar' => 'العملاء والموردون',
                'title_en' => 'Customers & Suppliers',
                'description_ar' => 'العلاقات والحسابات والأرصدة والاستيراد والتصدير والتسعير والتحليلات.',
                'description_en' => 'Relationships, accounts, balances, import/export, pricing and insights.',
                'icon' => 'parties',
                'permissions' => [
                    [
                        'key' => 'parties.view',
                        'label_ar' => 'عرض العملاء والموردين',
                        'label_en' => 'View customers & suppliers',
                    ],
                    [
                        'key' => 'parties.create',
                        'label_ar' => 'إضافة عميل أو مورد',
                        'label_en' => 'Create customer or supplier',
                    ],
                    [
                        'key' => 'parties.update',
                        'label_ar' => 'تعديل العملاء والموردين',
                        'label_en' => 'Edit customers & suppliers',
                    ],
                    [
                        'key' => 'parties.manage',
                        'label_ar' => 'إدارة كاملة للعملاء والموردين',
                        'label_en' => 'Full party management',
                    ],
                    [
                        'key' => 'parties.archive',
                        'label_ar' => 'أرشفة واستعادة الجهات',
                        'label_en' => 'Archive & restore parties',
                    ],
                    [
                        'key' => 'parties.account.view',
                        'label_ar' => 'عرض حساب وكشف الجهة',
                        'label_en' => 'View party account & statement',
                        'legacy' => ['parties.view'],
                        'depends' => ['parties.view'],
                    ],
                    [
                        'key' => 'parties.account.opening_balance.manage',
                        'label_ar' => 'إدارة الرصيد المدور',
                        'label_en' => 'Manage carried/opening balance',
                        'legacy' => ['parties.manage'],
                        'depends' => ['parties.view'],
                    ],
                    [
                        'key' => 'parties.insights.view',
                        'label_ar' => 'عرض Customer/Party 360',
                        'label_en' => 'View Party 360',
                        'legacy' => ['parties.view'],
                        'depends' => ['parties.view'],
                    ],
                    [
                        'key' => 'parties.notes.update',
                        'label_ar' => 'تعديل ملاحظات الجهة',
                        'label_en' => 'Edit party notes',
                        'legacy' => ['parties.update'],
                        'depends' => ['parties.view'],
                    ],
                    [
                        'key' => 'parties.import.preview',
                        'label_ar' => 'معاينة استيراد الجهات',
                        'label_en' => 'Preview party import',
                        'legacy' => ['parties.create'],
                        'depends' => ['parties.view'],
                    ],
                    [
                        'key' => 'parties.import.commit',
                        'label_ar' => 'تنفيذ استيراد الجهات',
                        'label_en' => 'Commit party import',
                        'legacy' => ['parties.create'],
                        'depends' => ['parties.create'],
                    ],
                    [
                        'key' => 'parties.export',
                        'label_ar' => 'تصدير العملاء والموردين',
                        'label_en' => 'Export parties',
                        'legacy' => ['parties.view'],
                        'depends' => ['parties.view'],
                    ],
                    [
                        'key' => 'parties.bulk.edit',
                        'label_ar' => 'تعديل الجهات بالجملة',
                        'label_en' => 'Bulk edit parties',
                        'legacy' => ['parties.update'],
                        'depends' => ['parties.update'],
                    ],
                    [
                        'key' => 'parties.bulk.actions',
                        'label_ar' => 'عمليات الجهات الجماعية',
                        'label_en' => 'Bulk party actions',
                        'legacy' => ['parties.manage'],
                        'depends' => ['parties.view'],
                    ],
                    [
                        'key' => 'parties.delete_permanent',
                        'label_ar' => 'حذف جهة نهائيًا',
                        'label_en' => 'Permanently delete parties',
                        'legacy' => ['parties.archive'],
                        'depends' => ['parties.archive'],
                        'builtin' => ['owner', 'admin'],
                    ],
                    [
                        'key' => 'parties.pricing.view',
                        'label_ar' => 'عرض أسعار العميل الخاصة',
                        'label_en' => 'View party-specific prices',
                        'legacy' => ['parties.view'],
                        'depends' => ['parties.view'],
                    ],
                    [
                        'key' => 'parties.pricing.manage',
                        'label_ar' => 'إدارة أسعار العميل الخاصة',
                        'label_en' => 'Manage party-specific prices',
                        'legacy' => ['parties.manage'],
                        'depends' => ['parties.view'],
                    ],
                ],
            ],
            'inventory' => [
                'key' => 'inventory',
                'title_ar' => 'المخزون والمستودعات',
                'title_en' => 'Inventory & Warehouses',
                'description_ar' => 'الأرصدة والذكاء والتحويلات والتسويات والمستودعات.',
                'description_en' => 'Stock, intelligence, transfers, adjustments and warehouses.',
                'icon' => 'inventory',
                'permissions' => [
                    [
                        'key' => 'inventory.view',
                        'label_ar' => 'عرض المخزون',
                        'label_en' => 'View inventory',
                    ],
                    [
                        'key' => 'inventory.manage',
                        'label_ar' => 'إدارة المخزون',
                        'label_en' => 'Manage inventory',
                    ],
                    [
                        'key' => 'inventory.overview.view',
                        'label_ar' => 'عرض لوحة المخزون',
                        'label_en' => 'View inventory overview',
                        'legacy' => ['inventory.view'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'inventory.intelligence.view',
                        'label_ar' => 'عرض ذكاء المخزون',
                        'label_en' => 'View inventory intelligence',
                        'legacy' => ['inventory.view'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'inventory.product.view',
                        'label_ar' => 'عرض مخزون المنتج',
                        'label_en' => 'View product stock details',
                        'legacy' => ['inventory.view'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'inventory.product_settings.manage',
                        'label_ar' => 'إدارة إعدادات مخزون المنتج',
                        'label_en' => 'Manage product inventory settings',
                        'legacy' => ['inventory.manage'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'inventory.opening_stock.manage',
                        'label_ar' => 'تسجيل المخزون الافتتاحي',
                        'label_en' => 'Manage opening stock',
                        'legacy' => ['inventory.manage'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'inventory.adjustments.manage',
                        'label_ar' => 'تنفيذ تسويات المخزون',
                        'label_en' => 'Manage stock adjustments',
                        'legacy' => ['inventory.manage'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'inventory.stock_transfer.manage',
                        'label_ar' => 'تحويل المخزون مباشرة',
                        'label_en' => 'Manage direct stock transfers',
                        'legacy' => ['inventory.manage'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'inventory.transfer_requests.view',
                        'label_ar' => 'عرض طلبات التحويل',
                        'label_en' => 'View transfer requests',
                        'legacy' => ['inventory.view'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'inventory.transfer_requests.create',
                        'label_ar' => 'إنشاء طلب تحويل',
                        'label_en' => 'Create transfer requests',
                        'legacy' => ['inventory.manage'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'inventory.transfer_requests.review',
                        'label_ar' => 'اعتماد أو رفض التحويل',
                        'label_en' => 'Review transfer requests',
                        'legacy' => ['inventory.manage'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'inventory.warehouses.view',
                        'label_ar' => 'عرض المستودعات',
                        'label_en' => 'View warehouses',
                        'legacy' => ['inventory.view'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'inventory.warehouses.manage',
                        'label_ar' => 'إضافة وتعديل المستودعات',
                        'label_en' => 'Manage warehouses',
                        'legacy' => ['inventory.manage'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'inventory.warehouses.default.manage',
                        'label_ar' => 'تعيين المستودع الافتراضي',
                        'label_en' => 'Set default warehouse',
                        'legacy' => ['inventory.manage'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'inventory.warehouses.archive',
                        'label_ar' => 'أرشفة واستعادة المستودعات',
                        'label_en' => 'Archive & restore warehouses',
                        'legacy' => ['inventory.manage'],
                        'depends' => ['inventory.view'],
                    ],
                    [
                        'key' => 'inventory.warehouses.delete_permanent',
                        'label_ar' => 'حذف مستودع نهائيًا',
                        'label_en' => 'Permanently delete warehouses',
                        'legacy' => ['inventory.manage'],
                        'depends' => ['inventory.view'],
                        'builtin' => ['owner', 'admin'],
                    ],
                ],
            ],
            'production' => [
                'key' => 'production',
                'title_ar' => 'الإنتاج',
                'title_en' => 'Production',
                'description_ar' => 'الوصفات وتشغيل أو تعديل أو ترحيل أو عكس أو حذف الإنتاج.',
                'description_en' => 'Recipes and production run lifecycle controls.',
                'icon' => 'production',
                'permissions' => [
                    [
                        'key' => 'production.view',
                        'label_ar' => 'عرض الإنتاج',
                        'label_en' => 'View production',
                    ],
                    [
                        'key' => 'production.manage',
                        'label_ar' => 'إدارة الإنتاج',
                        'label_en' => 'Manage production',
                    ],
                    [
                        'key' => 'production.recipes.view',
                        'label_ar' => 'عرض وصفات الإنتاج',
                        'label_en' => 'View production recipes',
                        'legacy' => ['production.view'],
                        'depends' => ['production.view'],
                    ],
                    [
                        'key' => 'production.recipes.manage',
                        'label_ar' => 'إدارة وصفات الإنتاج',
                        'label_en' => 'Manage production recipes',
                        'legacy' => ['production.manage'],
                        'depends' => ['production.view'],
                    ],
                    [
                        'key' => 'production.runs.view',
                        'label_ar' => 'عرض تشغيلات الإنتاج',
                        'label_en' => 'View production runs',
                        'legacy' => ['production.view'],
                        'depends' => ['production.view'],
                    ],
                    [
                        'key' => 'production.runs.create',
                        'label_ar' => 'إنشاء تشغيل إنتاج',
                        'label_en' => 'Create production runs',
                        'legacy' => ['production.manage'],
                        'depends' => ['production.view'],
                    ],
                    [
                        'key' => 'production.runs.update',
                        'label_ar' => 'تعديل تشغيل إنتاج',
                        'label_en' => 'Edit production runs',
                        'legacy' => ['production.manage'],
                        'depends' => ['production.view'],
                    ],
                    [
                        'key' => 'production.runs.delete',
                        'label_ar' => 'حذف مسودة تشغيل إنتاج',
                        'label_en' => 'Delete production drafts',
                        'legacy' => ['production.manage'],
                        'depends' => ['production.view'],
                    ],
                    [
                        'key' => 'production.runs.post',
                        'label_ar' => 'ترحيل تشغيل الإنتاج',
                        'label_en' => 'Post production runs',
                        'legacy' => ['production.manage'],
                        'depends' => ['production.view'],
                    ],
                    [
                        'key' => 'production.runs.reverse',
                        'label_ar' => 'عكس تشغيل أو مخرج إنتاج',
                        'label_en' => 'Reverse production runs/outputs',
                        'legacy' => ['production.manage'],
                        'depends' => ['production.view'],
                    ],
                ],
            ],
        ];
    }
}
