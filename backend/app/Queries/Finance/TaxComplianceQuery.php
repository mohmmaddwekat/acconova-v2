<?php

namespace App\Queries\Finance;

use App\Models\GovernmentObligation;
use App\Models\TaxRule;
use Illuminate\Database\Eloquent\Collection;

class TaxComplianceQuery
{
    /**
     * Active rules first, then by country, region and name.
     *
     * @return Collection<int, TaxRule>
     */
    public function rules(): Collection
    {
        return TaxRule::query()->orderByDesc('active')->orderBy('country_code')->orderBy('region_code')->orderBy('name')->get();
    }

    /**
     * Open and partly paid obligations first, by due date.
     *
     * @return Collection<int, GovernmentObligation>
     */
    public function obligations(): Collection
    {
        return GovernmentObligation::query()->with('taxRule')
            ->orderByRaw("CASE WHEN status IN ('open','partial') THEN 0 ELSE 1 END")
            ->orderBy('due_date')->get();
    }
}
