<?php

namespace App\Http\Requests\Parties;

use App\Models\Party;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Reading one party, archived ones included. The party is found and checked before anything else.
 */
class ViewPartyRequest extends FormRequest
{
    private ?Party $party = null;

    public function authorize(): bool
    {
        $this->party = Party::withTrashed()->with('roles')->findOrFail($this->route('party'));
        Gate::authorize('view', $this->party);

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
