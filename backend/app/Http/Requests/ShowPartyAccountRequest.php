<?php

namespace App\Http\Requests;

use App\Models\Party;
use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query for a party account statement. Authorization requires permission to
 * view the party and at least one finance area (sales, purchases or cash).
 */
class ShowPartyAccountRequest extends FormRequest
{
    private ?Party $party = null;

    public function party(): Party
    {
        return $this->party ??= Party::withTrashed()
            ->with('roles')
            ->findOrFail($this->route('party'));
    }

    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user?->can('view', $this->party())) {
            return false;
        }

        return FinanceAuthorization::allows($user, 'finance.sales.view')
            || FinanceAuthorization::allows($user, 'finance.purchases.view')
            || FinanceAuthorization::allows($user, 'finance.cash.view');
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'scope' => ['sometimes', Rule::in(['all', 'customer', 'supplier'])],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }
}
