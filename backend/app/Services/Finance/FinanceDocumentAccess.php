<?php

namespace App\Services\Finance;

use App\Models\User;

/**
 * Maps an invoice kind to its sales or purchases finance permission.
 */
class FinanceDocumentAccess
{
    public static function permission(string $kind, bool $manage): string
    {
        return $kind === 'sale_invoice'
            ? ($manage ? 'finance.sales.manage' : 'finance.sales.view')
            : ($manage ? 'finance.purchases.manage' : 'finance.purchases.view');
    }

    public static function authorizeKind(User $user, string $kind, bool $manage): void
    {
        FinanceAuthorization::authorize($user, self::permission($kind, $manage));
    }
}
