<?php

namespace App\Services\Finance;

final class LedgerAccounts
{
    public const ALL = [
        '1000' => ['name' => 'النقد والبنوك', 'type' => 'asset'],
        '1100' => ['name' => 'ذمم العملاء', 'type' => 'asset'],
        '1200' => ['name' => 'المخزون', 'type' => 'asset'],
        '1250' => ['name' => 'الحساب الجاري للجمعيات المالية', 'type' => 'asset'],
        '1300' => ['name' => 'ضريبة المدخلات', 'type' => 'asset'],
        '1590' => ['name' => 'مجمع إهلاك الأصول', 'type' => 'asset'],
        '1500' => ['name' => 'الأصول الثابتة', 'type' => 'asset'],
        '2000' => ['name' => 'ذمم الموردين', 'type' => 'liability'],
        '2100' => ['name' => 'ضريبة المخرجات', 'type' => 'liability'],
        '2300' => ['name' => 'الحساب الجاري للشركاء والأرباح المستحقة', 'type' => 'liability'],
        '2200' => ['name' => 'القروض', 'type' => 'liability'],
        '2900' => ['name' => 'حساب التسويات الوسيط', 'type' => 'liability'],
        '3000' => ['name' => 'حقوق الملكية والأرصدة الافتتاحية', 'type' => 'equity'],
        '3010' => ['name' => 'رأس مال الشركاء', 'type' => 'equity'],
        '3100' => ['name' => 'الأرباح الموزعة المعتمدة', 'type' => 'equity'],
        '4000' => ['name' => 'إيرادات المبيعات', 'type' => 'income'],
        '4100' => ['name' => 'إيرادات أخرى', 'type' => 'income'],
        '4200' => ['name' => 'خصومات المبيعات', 'type' => 'income'],
        '5000' => ['name' => 'تكلفة المبيعات', 'type' => 'expense'],
        '5100' => ['name' => 'المصروفات', 'type' => 'expense'],
    ];
}
