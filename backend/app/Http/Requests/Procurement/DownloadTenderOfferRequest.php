<?php

namespace App\Http\Requests\Procurement;

use App\Services\Procurement\TenderOfferDocuments;

class DownloadTenderOfferRequest extends TenderPermissionRequest
{
    public function authorize(): bool
    {
        $this->permissions = ['finance.tenders.view', TenderOfferDocuments::VIEW_PERMISSION];

        return parent::authorize();
    }
}
