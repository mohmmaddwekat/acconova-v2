<?php

namespace App\Actions\Finance;

use App\Models\DispatchCertificate;
use App\Services\Finance\DispatchCertificateLines;

class UpdateDispatchCertificate
{
    public function __construct(private DispatchCertificateLines $certificateLines) {}

    /**
     * Edit a saved certificate; its number and invoice link never change.
     *
     * @param  array<string, mixed>  $data  validated certificate input
     */
    public function execute(DispatchCertificate $certificate, array $data): DispatchCertificate
    {
        $lines = $this->certificateLines->clean($data['lines'] ?? []);
        $customer = trim((string) ($data['customer_name'] ?? ''));

        $this->certificateLines->assertComplete($lines->isEmpty(), $customer);

        $certificate->update([
            ...$this->certificateLines->attributes($data),
            'customer_name' => $customer,
            'issued_on' => $data['issued_on'] ?? $certificate->issued_on->toDateString(),
            'lines' => $lines->values()->all(),
        ]);

        return $certificate->refresh();
    }
}
