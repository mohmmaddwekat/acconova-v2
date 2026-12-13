<?php

/*
 * What a workspace backup can contain. Each group lists tables that hold the workspace's own rows (organization_id).
 * A value of ['via' => [parent table, foreign key]] is a child table without organization_id, read through its parent.
 * Billing, API tokens, security events, AI data, marketplace and platform tables are never included.
 */
return [
    'disk_path' => 'backups',

    'max_rows_per_table' => 2_000_000,

    /* Tables a restore never touches: the numbering counters only ever move forward, so restoring cannot repeat a document number. */
    'restore_skip' => ['organization_sequences'],

    'max_restore_upload_kb' => 204800,

    'max_restore_uncompressed_mb' => 1024,

    'groups' => [
        'documents' => [
            'ar' => 'الفواتير والمستندات والدفعات',
            'en' => 'Invoices, documents and payments',
            'tables' => ['financial_documents', 'financial_document_lines', 'financial_line_fulfillments', 'trade_documents', 'trade_document_lines', 'trade_document_conversions', 'payment_records', 'cash_allocations', 'cash_movements', 'return_requests', 'recurring_invoice_profiles', 'payment_plans', 'payment_promises', 'tax_invoice_prints', 'supplier_payment_plans', 'supplier_payment_plan_items', 'purchase_requisitions'],
        ],
        'parties' => [
            'ar' => 'العملاء والموردون',
            'en' => 'Customers and suppliers',
            'tables' => ['parties', 'party_adjustments', 'party_contracts', 'party_opening_balances', 'party_product_prices', 'party_relationship_links', 'party_settlements', 'credit_policies', 'credit_decisions', 'collection_contacts'],
        ],
        'inventory' => [
            'ar' => 'الأصناف والمخزون',
            'en' => 'Items and inventory',
            'tables' => ['products', 'warehouses', 'inventory_balances', 'inventory_batches', 'inventory_serials', 'inventory_transfer_requests', 'stock_movements', 'landed_costs', 'stocktakes', 'stocktake_lines', 'warranty_records', 'warranty_claims'],
        ],
        'accounting' => [
            'ar' => 'القيود والحسابات والمصاريف',
            'en' => 'Ledger, accounts and expenses',
            'tables' => ['accounting_periods', 'ledger_entries', 'ledger_lines' => ['via' => ['ledger_entries', 'entry_id']], 'petty_cash_funds', 'petty_cash_transactions', 'bank_statement_lines', 'exchange_rate_history', 'tax_rules', 'government_obligations', 'expense_claims', 'recurring_expenses', 'finance_partners', 'finance_partner_entries', 'finance_partner_distributions', 'finance_savings_groups', 'finance_savings_entries'],
        ],
        'staff' => [
            'ar' => 'الموظفون والرواتب',
            'en' => 'Staff and payroll',
            'tables' => ['staff_members', 'staff_attendances', 'staff_entries', 'staff_adjustments', 'staff_corrections'],
        ],
        'production' => [
            'ar' => 'الإنتاج والوصفات',
            'en' => 'Production and recipes',
            'tables' => ['production_recipes', 'production_recipe_components', 'production_recipe_options', 'production_recipe_usages', 'production_runs', 'production_run_materials', 'production_run_outputs', 'production_cost_periods', 'service_operations'],
        ],
        'tasks' => [
            'ar' => 'المهام والمشاريع',
            'en' => 'Tasks and projects',
            'tables' => ['tasks', 'task_projects', 'task_subtasks', 'task_assignees', 'task_comments', 'task_attachments', 'task_teams', 'task_team_members', 'task_team_projects', 'task_activity_logs', 'sales_opportunities'],
        ],
        'settings' => [
            'ar' => 'الإعدادات والقوالب والصلاحيات',
            'en' => 'Settings, templates and roles',
            'tables' => ['departments', 'department_budgets', 'department_spending_limits', 'invoice_templates', 'notification_rules', 'workspace_roles', 'organization_sequences', 'approval_rules', 'custom_field_definitions', 'custom_field_values', 'custom_status_definitions', 'custom_status_assignments', 'kpi_targets', 'record_tags', 'record_taggables', 'record_comments', 'record_reminders', 'custom_reports', 'report_boards', 'report_filter_presets'],
            'includes_organization' => true,
        ],
    ],
];
