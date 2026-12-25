<?php

namespace App\Http\Requests\Finance\Period;

use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Only an owner or an admin may close or reopen the books.
 */
class ManageAccountingPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return self::canManage();
    }

    public static function canManage(): bool
    {
        return in_array(app(TenantContext::class)->role()->value, ['owner', 'admin'], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
