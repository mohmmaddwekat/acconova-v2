<?php

namespace App\Http\Requests\Procurement;

class ViewTenderPolicyRequest extends TenderPermissionRequest
{
    protected array $permissions = ['finance.tenders.view', 'finance.tenders.policy'];
}
