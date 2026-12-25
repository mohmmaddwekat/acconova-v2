<?php

namespace App\Http\Requests\Procurement;

class ConvertTenderRequest extends TenderPermissionRequest
{
    protected array $permissions = ['finance.tenders.convert'];
}
