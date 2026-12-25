<?php

namespace App\Services\Procurement\Tenders;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Tender offers, scoring, invitations and supplier portal records.
 */
class TenderOffers
{
    public function saveOffer(Request $request, object $tender, object $invitation): void
    {
        abort_unless($tender->status === 'open' && $tender->deadline >= today()->toDateString(), 422, 'Submissions are closed.');
        abort_if($invitation->submitted_at, 422, 'An offer has already been submitted.');
        $items = json_decode($tender->items, true);
        $isRfi = $tender->type === 'rfi';
        $data = $request->validate([
            'unit_prices' => [$isRfi ? 'nullable' : 'required', 'array', 'list', 'size:'.count($items)],
            'unit_prices.*' => ['required', 'numeric', 'min:0', 'max:100000000', 'decimal:0,4'],
            'technical' => ['required', 'string', 'max:20000'],
            'delivery_days' => ['required', 'integer', 'between:0,3650'],
            'warranty_months' => ['required', 'integer', 'between:0,1200'],
            'payment_terms' => ['required', 'string', 'max:2000'],
        ]);
        $total = null;
        if (! $isRfi) {
            $total = 0;
            foreach ($items as $index => $item) {
                $total += (float) $item['quantity'] * (float) $data['unit_prices'][$index];
            }
            abort_if($total > 99999999999999.9999, 422, 'Offer total exceeds the maximum.');
        }
        $this->invitations($tender)->where('id', $invitation->id)->update([
            'proposal' => json_encode($data, JSON_THROW_ON_ERROR),
            'total' => $total === null ? null : number_format($total, 4, '.', ''),
            'submitted_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function weightedScore(array $weights, object $offer, float $lowest): float
    {
        $price = (float) $offer->total === 0.0 ? 100 : 100 * $lowest / (float) $offer->total;

        return round(($price * $weights['price'] + $offer->scores['technical'] * $weights['technical'] + $offer->scores['delivery'] * $weights['delivery'] + $offer->scores['warranty'] * $weights['warranty']) / 100, 2);
    }

    public function portalRecords(string $token, bool $lock = false): array
    {
        $hash = hash('sha256', $token);
        $invitation = DB::table('procurement_tender_invitations')->where('token_hash', $hash)->first();
        abort_unless($invitation, 404);
        $query = DB::table('procurement_tenders')->where('id', $invitation->tender_id)->where('organization_id', $invitation->organization_id);
        $tender = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($tender, 404);
        $query = $this->invitations($tender)->where('id', $invitation->id)->where('token_hash', $hash);
        $invitation = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($invitation, 404);

        return [$tender, $invitation];
    }

    public function invitations(object $tender): Builder
    {
        return DB::table('procurement_tender_invitations')->where('organization_id', $tender->organization_id)->where('tender_id', $tender->id);
    }
}
