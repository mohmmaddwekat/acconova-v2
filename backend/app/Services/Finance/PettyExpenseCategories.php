<?php

namespace App\Services\Finance;

/**
 * The cash payment categories that count as petty expenses when no payee is set.
 */
final class PettyExpenseCategories
{
    /** @var list<string> */
    public const ALL = [
        'operating_expense',
        'utilities',
        'maintenance',
        'shipping_customs',
        'rent',
        'asset_purchase',
        'other',
    ];
}
