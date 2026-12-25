<?php

namespace App\Http\Requests\Finance\Archive;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

class FinanceArchiveSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        FinanceAuthorization::authorize($this->user(), 'finance.documents.correct');

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['auto_purge' => ['required', 'boolean']];
    }
}
