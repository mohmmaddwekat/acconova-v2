<?php

namespace App\Http\Requests\Procurement;

class ManageTenderRequest extends TenderPermissionRequest
{
    protected array $permissions = ['finance.tenders.manage'];
}
