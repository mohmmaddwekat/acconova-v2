<?php

namespace App\Http\Requests\Parties;

use App\Models\Party;
use App\Models\PartySettlement;
use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An action on one party's settlements between its customer and supplier sides.
 * The party must be viewable first; the subclass says which finance permissions the action needs.
 */
class PartySettlementRequest extends FormRequest
{
    /** @var list<string> */
    protected array $permissions = ['finance.sales.view', 'finance.purchases.view'];

    private ?Party $party = null;

    private ?PartySettlement $settlement = null;

    public function authorize(): bool
    {
        $this->party = Party::withTrashed()->findOrFail($this->route('party'));

        if (! $this->user()?->can('view', $this->party)) {
            return false;
        }

        foreach ($this->permissions as $permission) {
            if (! FinanceAuthorization::allows($this->user(), $permission)) {
                return false;
            }
        }

        if ($this->route('settlement') !== null) {
            $this->settlement = PartySettlement::query()->where('party_id', $this->party->id)->findOrFail($this->route('settlement'));
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function party(): Party
    {
        return $this->party;
    }

    public function settlement(): PartySettlement
    {
        return $this->settlement;
    }
}
