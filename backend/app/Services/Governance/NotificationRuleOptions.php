<?php

namespace App\Services\Governance;

/**
 * What a personal notification rule can be about and how it compares.
 */
final class NotificationRuleOptions
{
    public const CATEGORIES = ['stock', 'payments', 'activity', 'messages'];

    public const KINDS = [
        'low_stock', 'out_of_stock', 'inventory_expiry', 'payment_due', 'payment_soon', 'payment_recorded',
        'approval_required', 'contract_expiry', 'document_expiry', 'follow_up_due',
    ];

    public const FIELDS = ['amount', 'stock_quantity', 'invoice_total', 'count'];

    public const OPERATORS = ['gt', 'gte', 'lt', 'lte', 'eq'];
}
