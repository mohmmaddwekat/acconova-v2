<?php

namespace App\Http\Requests\Parties;

use App\Models\Party;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Credit information about one customer: needs party view, sales view and account visibility.
 */
class CreditPartyRequest extends FormRequest
{
    private ?Party $party = null;

    public function authorize(): bool
    {
        $this->party = Party::withTrashed()->findOrFail($this->route('party'));

        return $this->user()?->can('view', $this->party)
            && FinanceAuthorization::allows($this->user(), 'finance.sales.view')
            && WorkspaceFeaturePermissions::allows($this->user(), 'parties.account.view');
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
