<?php

namespace App\Http\Requests\Parties;

use App\Models\Party;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Parties\PartyCollectionsStatement;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The collections statement of one party on one side (customer or supplier).
 * The party must be viewable first, then the side's finance view permission is required.
 */
class PartyCollectionsRequest extends FormRequest
{
    private ?Party $party = null;

    public function authorize(): bool
    {
        $this->party = Party::withTrashed()->findOrFail($this->route('party'));

        return (bool) $this->user()?->can('view', $this->party);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'side' => ['sometimes', Rule::in(PartyCollectionsStatement::SIDES)],
            'as_of' => ['sometimes', 'date_format:Y-m-d'],
        ];
    }

    protected function passedValidation(): void
    {
        abort_unless(FinanceAuthorization::allows($this->user(), $this->side() === 'customer' ? 'finance.sales.view' : 'finance.purchases.view'), 403);
    }

    public function party(): Party
    {
        return $this->party;
    }

    public function side(): string
    {
        return $this->validated('side') ?? 'customer';
    }

    public function asOf(): ?CarbonImmutable
    {
        return $this->validated('as_of') ? CarbonImmutable::parse($this->validated('as_of')) : null;
    }
}
