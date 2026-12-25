<?php

namespace App\Http\Requests\Finance\Dispatch;

use App\Models\DispatchCertificate;

/**
 * Editing loads the certificate first, so a missing one is a 404 before validation.
 */
class UpdateDispatchCertificateRequest extends DispatchCertificateRequest
{
    public function authorize(): bool
    {
        $this->certificate();

        return true;
    }

    public function certificate(): DispatchCertificate
    {
        return DispatchCertificate::query()->findOrFail((int) $this->route('certificate'));
    }
}
