<?php

/*
 * Tools marketplace: what a packaged tool may declare and what the package
 * inspector refuses. Everything a tool does at runtime goes through approved
 * Laravel APIs, so raw server-side code is never accepted in a package.
 */
return [
    /* The AccoNova app version tools are checked against (manifest "app_min_version"). */
    'app_version' => '3.8.0',

    /* ClamAV scan of every uploaded package. Skipped when the binary is missing, unless required. */
    'antivirus' => [
        'enabled' => (bool) env('MARKETPLACE_ANTIVIRUS_ENABLED', true),
        'required' => (bool) env('MARKETPLACE_ANTIVIRUS_REQUIRED', false),
        'binary' => env('MARKETPLACE_ANTIVIRUS_BINARY', 'clamscan'),
        'timeout' => 120,
    ],

    'max_package_bytes' => 50 * 1024 * 1024,
    'max_unpacked_bytes' => 200 * 1024 * 1024,
    'max_entries' => 2000,

    'systems' => ['ais', 'erp', 'crm', 'hrm', 'hris', 'scm', 'wms', 'pos', 'cms', 'bi', 'plm', 'mes', 'bpm', 'rpa'],

    'currencies' => ['USD', 'EUR', 'JOD', 'SAR', 'AED'],

    'icons' => ['layers', 'bell', 'chart', 'trend', 'cash', 'cart', 'users', 'barcode'],

    /*
     * Places in the site a tool can appear besides its own page: [name en, name ar, height, page path, where en, where ar].
     * Every /app page supports tools automatically (the shell renders them), so a new place is one line here.
     * "site.*" places have no page: they show on all pages. A tool declares places; an admin switches each one on.
     */
    /* Where on the page a tool can sit: above the content, below it, or behind a button in the page toolbar. */
    /* "inline" is for form places (slots starting with "form."): the tool sits inside the form, next to the field it fills. */
    'positions' => ['top', 'bottom', 'button', 'inline'],

    'placements' => [
        'site.global' => ['Everywhere in the site', 'في كل صفحات الموقع', 140, null, 'Every page of the app, at the bottom', 'كل صفحات النظام، أسفل الصفحة'],
        'dashboard.widget' => ['Dashboard', 'لوحة التحكم', 360, '/app', 'The dashboard, at the bottom', 'لوحة التحكم، أسفل الصفحة'],
        'reports.section' => ['Reports', 'التقارير', 420, '/app/reports', 'The reports page, at the bottom', 'صفحة التقارير، أسفل الصفحة'],
        'settings.section' => ['Settings', 'الإعدادات', 360, '/app/settings', 'The settings page, at the bottom', 'صفحة الإعدادات، أسفل الصفحة'],
        'page.invoices' => ['Invoices', 'الفواتير', 360, '/app/invoices', 'The invoices page, at the bottom', 'صفحة الفواتير، أسفل الصفحة'],
        'page.receipts' => ['Receipts', 'سندات القبض', 360, '/app/receipts', 'The receipts page, at the bottom', 'صفحة سندات القبض، أسفل الصفحة'],
        'page.payments' => ['Payments', 'المدفوعات', 360, '/app/payments', 'The payments page, at the bottom', 'صفحة المدفوعات، أسفل الصفحة'],
        'page.finance' => ['Finance', 'المالية', 360, '/app/finance', 'The finance pages, at the bottom', 'صفحات المالية، أسفل الصفحة'],
        'page.parties' => ['Customers & suppliers', 'العملاء والموردون', 360, '/app/parties', 'The customers and suppliers pages, at the bottom', 'صفحات العملاء والموردين، أسفل الصفحة'],
        'page.products' => ['Products', 'المنتجات', 360, '/app/products', 'The products page, at the bottom', 'صفحة المنتجات، أسفل الصفحة'],
        'page.inventory' => ['Inventory', 'المخزون', 360, '/app/inventory', 'The inventory pages, at the bottom', 'صفحات المخزون، أسفل الصفحة'],
        'page.returns' => ['Returns', 'المرتجعات', 360, '/app/returns', 'The returns page, at the bottom', 'صفحة المرتجعات، أسفل الصفحة'],
        'page.staff' => ['Staff', 'الموظفون', 360, '/app/staff', 'The staff pages, at the bottom', 'صفحات الموظفين، أسفل الصفحة'],
        'page.tasks' => ['Tasks', 'المهام', 360, '/app/task-management', 'The tasks page, at the bottom', 'صفحة المهام، أسفل الصفحة'],
        'page.follow-ups' => ['Follow-ups', 'المتابعات', 360, '/app/follow-ups', 'The follow-ups page, at the bottom', 'صفحة المتابعات، أسفل الصفحة'],
        'form.document.notes' => ['Notes box of invoices, bills and quotes', 'خانة الملاحظات في الفواتير والعروض', 220, '/app/invoices/sales/create', 'Inside the invoice, bill and quote forms, under the notes field', 'داخل نماذج الفواتير وعروض الأسعار، تحت خانة الملاحظات'],
        'page.departments' => ['Departments', 'الأقسام', 360, '/app/departments', 'The departments page, at the bottom', 'صفحة الأقسام، أسفل الصفحة'],
    ],

    /* Permissions a tool can request. The admin approves the declared set before publishing. */
    'permissions' => [
        'read_invoices',
        'manage_reminders',
        'write_invoices',
        'read_inventory',
        'read_costs',
        'read_settings',
        'read_currency_rates',
        'read_sales',
        'read_parties',
    ],

    /* Only these packages may be imported by a tool bundle. */
    'allowed_dependencies' => ['react', 'react-dom', '@acconova/sdk'],

    'forbidden_extensions' => ['php', 'phtml', 'phar', 'exe', 'dll', 'so', 'sh', 'bat', 'cmd', 'ps1', 'jar'],

    /* Source patterns that break the sandbox. Matched against .js/.jsx/.ts/.tsx/.mjs/.html files. */
    'forbidden_patterns' => [
        'eval' => '/\beval\s*\(/',
        'new_function' => '/\bnew\s+Function\s*\(/',
        'document_cookie' => '/document\s*\.\s*cookie/',
        'external_request' => '/\b(?:fetch|importScripts)\s*\(\s*[\'"`]\s*(?:https?:)?\/\//i',
        'external_xhr' => '/\.open\s*\(\s*[\'"`][A-Z]+[\'"`]\s*,\s*[\'"`]\s*(?:https?:)?\/\//',
        'websocket' => '/\bnew\s+WebSocket\s*\(/',
        'top_access' => '/\b(?:window\.)?(?:top|parent)\s*\.\s*(?:document|location)/',
    ],
];
