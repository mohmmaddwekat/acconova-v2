<?php

namespace App\Http\Requests\Finance;

use App\Queries\Finance\FinanceArchiveQuery;
use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Permanently deleting archived records. What may be deleted depends on what
 * was selected, so access is checked once the selection is valid.
 */
class DestroyFinanceArchiveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'documents' => ['array', 'max:500'],
            'documents.*' => ['integer'],
            'movements' => ['array', 'max:500'],
            'movements.*' => ['integer'],
            'adjustments' => ['array', 'max:500'],
            'adjustments.*' => ['integer'],
        ];
    }

    /**
     * @return list<int>
     */
    public function ids(string $key): array
    {
        return array_map('intval', $this->validated($key) ?? []);
    }

    protected function passedValidation(): void
    {
        foreach (app(FinanceArchiveQuery::class)->adjustmentSides($this->ids('adjustments')) as $side) {
            FinanceAuthorization::authorize($this->user(), $side === 'supplier' ? 'finance.purchases.manage' : 'finance.sales.manage');
        }

        if ($this->ids('documents') !== []) {
            FinanceAuthorization::authorize($this->user(), 'finance.documents.correct');
        }

        if ($this->ids('movements') !== []) {
            FinanceAuthorization::authorize($this->user(), 'finance.cash.correct');
        }
    }
}
