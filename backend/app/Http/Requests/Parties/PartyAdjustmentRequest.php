<?php

namespace App\Http\Requests\Parties;

use App\Models\Party;
use App\Models\PartyAdjustment;
use App\Services\Parties\PartyAdjustmentGuard;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An action on one party's balance difference entries. The party must be viewable first.
 * For an existing entry, the entry is found and the user must manage its side before the input is checked.
 */
class PartyAdjustmentRequest extends FormRequest
{
    private ?Party $party = null;

    private ?PartyAdjustment $adjustment = null;

    public function authorize(): bool
    {
        $this->party = Party::withTrashed()->with('roles')->findOrFail($this->route('party'));

        if (! $this->user()?->can('view', $this->party)) {
            return false;
        }

        if ($this->route('adjustment') !== null) {
            $this->adjustment = PartyAdjustment::query()->where('party_id', $this->party->id)->findOrFail($this->route('adjustment'));
            app(PartyAdjustmentGuard::class)->authorizeSide($this->user(), $this->adjustment->side);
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

    public function adjustment(): PartyAdjustment
    {
        return $this->adjustment;
    }
}
