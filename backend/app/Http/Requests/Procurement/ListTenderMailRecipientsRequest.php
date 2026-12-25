<?php

namespace App\Http\Requests\Procurement;

class ListTenderMailRecipientsRequest extends TenderPermissionRequest
{
    protected array $permissions = ['finance.tenders.view', 'finance.tenders.manage', 'finance.tenders.email'];
}
