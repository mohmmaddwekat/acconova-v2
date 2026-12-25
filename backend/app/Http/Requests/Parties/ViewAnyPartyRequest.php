<?php

namespace App\Http\Requests\Parties;

use App\Models\Party;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Party-wide reports are open to anyone who may list parties.
 */
class ViewAnyPartyRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('viewAny', Party::class);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
