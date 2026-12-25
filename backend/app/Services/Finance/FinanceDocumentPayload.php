<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Tenancy\TenantContext;

/**
 * Applies the workspace's currency to validated invoice input and
 * authorizes the invoice kind it targets.
 */
class FinanceDocumentPayload
{
    /**
     * @param  array<string, mixed>  $data  validated request input
     * @param  string|null  $forcedKind  the kind of the invoice being edited
     * @return array<string, mixed>
     */
    public function build(User $user, array $data, ?string $forcedKind = null): array
    {
        if ($forcedKind) {
            $data['kind'] = $forcedKind;
        }

        FinanceDocumentAccess::authorizeKind($user, $data['kind'], true);

        $organization = app(TenantContext::class)->organization();
        $data['currency'] = strtoupper((string) ($organization->preferences['currency'] ?? 'ILS'));
        $data['exchange_rate'] = '1';

        return $data;
    }
}
