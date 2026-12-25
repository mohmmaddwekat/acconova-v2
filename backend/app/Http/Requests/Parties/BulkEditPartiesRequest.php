<?php

namespace App\Http\Requests\Parties;

use App\Models\Party;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class BulkEditPartiesRequest extends FormRequest
{
    private const FIELDS = ['city', 'state', 'country_code'];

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
        return [
            'party_ids' => ['required', 'array', 'min:1', 'max:100'],
            'party_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'changes' => ['required', 'array'],
            'changes.city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'changes.state' => ['sometimes', 'nullable', 'string', 'max:100'],
            'changes.country_code' => ['sometimes', 'nullable', 'string', 'size:2'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->changes() === []) {
                $validator->errors()->add('changes', 'Choose at least one field to update.');
            }
        }];
    }

    /**
     * The allowed fields, trimmed, with the country code upper-cased.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        return collect($this->input('changes', []))
            ->only(self::FIELDS)
            ->map(fn ($value, $key) => $key === 'country_code' && $value !== null
                ? strtoupper(trim((string) $value))
                : (is_string($value) ? trim($value) : $value))
            ->all();
    }
}
