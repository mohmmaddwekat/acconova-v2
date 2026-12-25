<?php

namespace App\Http\Requests\Procurement;

class ConvertPurchaseRequisitionRequest extends PurchaseRequisitionRequest
{
    protected bool $managerOnly = true;
}
