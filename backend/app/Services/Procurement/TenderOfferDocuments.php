<?php

namespace App\Services\Procurement;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TenderOfferDocuments
{
    public const VIEW_PERMISSION = 'finance.tenders.offer_documents.view';

    public static function visible(object $tender): bool
    {
        return in_array($tender->status, ['closed', 'awarded', 'converted'], true)
            && (! $tender->sealed || $tender->deadline < today()->toDateString());
    }

    /**
     * Called only while the organization, tender and invitation are locked,
     * inside the same transaction that records the irrevocable offer.
     */
    public function store(object $tender, object $invitation, UploadedFile $file): void
    {
        $path = $file->getRealPath();
        $bytes = $path ? file_get_contents($path) : false;
        if ($bytes === false || strlen($bytes) > 2097152 || ! str_starts_with($bytes, '%PDF-') || strtolower($file->getClientOriginalExtension()) !== 'pdf') {
            throw ValidationException::withMessages(['attachment' => 'Only PDF attachments up to 2 MiB are supported.']);
        }
        $size = strlen($bytes);
        $organization = (int) $tender->organization_id;
        abort_if(DB::table('procurement_tender_offer_documents')->where('organization_id', $organization)->sum('size') + $size > 104857600, 422, 'Offer attachment storage limit reached.');

        DB::table('procurement_tender_offer_documents')->insert([
            'organization_id' => $organization,
            'tender_id' => $tender->id,
            'invitation_id' => $invitation->id,
            'size' => $size,
            'ciphertext' => Crypt::encryptString($this->prefix($organization, (int) $tender->id, (int) $invitation->id).$bytes),
            'created_at' => now(),
        ]);
    }

    public function bytes(object $document): string
    {
        try {
            $content = Crypt::decryptString($document->ciphertext);
        } catch (DecryptException) {
            abort(409, 'Offer attachment integrity check failed.');
        }
        $prefix = $this->prefix((int) $document->organization_id, (int) $document->tender_id, (int) $document->invitation_id);
        abort_unless(str_starts_with($content, $prefix), 409, 'Offer attachment integrity check failed.');
        $bytes = substr($content, strlen($prefix));
        abort_unless(strlen($bytes) === (int) $document->size && str_starts_with($bytes, '%PDF-'), 409, 'Offer attachment integrity check failed.');

        return $bytes;
    }

    private function prefix(int $organization, int $tender, int $invitation): string
    {
        return 'tender-offer-document:v1:'.$organization.':'.$tender.':'.$invitation."\n";
    }
}
