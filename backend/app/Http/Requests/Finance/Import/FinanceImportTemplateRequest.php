<?php

namespace App\Http\Requests\Finance\Import;

use App\Services\Finance\Import\FinanceImportAccess;
use Illuminate\Foundation\Http\FormRequest;

class FinanceImportTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(FinanceImportAccess::class)->authorizeType($this->user(), (string) $this->route('type'));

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
