<?php

namespace App\Http\Requests\Parties;

use App\Models\Party;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Reading a party's special prices. The party is found and checked before anything else.
 */
class PartyPriceRequest extends FormRequest
{
    private ?Party $party = null;

    protected string $ability = 'view';

    public function authorize(): bool
    {
        $this->party = Party::query()->findOrFail($this->route('party'));
        Gate::authorize($this->ability, $this->party);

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
}
