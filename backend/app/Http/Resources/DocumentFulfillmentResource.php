<?php

namespace App\Http\Resources;

use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Per-line delivery / receipt progress of an invoice.
 *
 * @mixin FinancialDocument
 */
class DocumentFulfillmentResource extends JsonResource
{
    private const EPSILON = 0.00005;

    /**
     * @param  Collection<int|string, Collection<int, object>>  $eventsByLine
     */
    public function __construct(FinancialDocument $document, private Collection $eventsByLine)
    {
        parent::__construct($document);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'mode' => $this->isSale() ? 'delivery' : 'receipt',
            'lines' => $this->lines
                ->filter(fn (FinancialDocumentLine $line): bool => (bool) $line->affects_inventory)
                ->map(fn (FinancialDocumentLine $line): array => $this->line($line))
                ->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function line(FinancialDocumentLine $line): array
    {
        $events = $this->eventsByLine->get($line->id, collect());
        $fulfilled = (float) $events->sum('quantity');
        $remaining = max((float) $line->quantity - $fulfilled, 0);

        return [
            'line_id' => $line->id,
            'description' => $line->description,
            'sku' => $line->sku_snapshot,
            'unit' => $line->unit_snapshot,
            'quantity' => $line->quantity,
            'fulfilled_quantity' => number_format($fulfilled, 4, '.', ''),
            'remaining_quantity' => number_format($remaining, 4, '.', ''),
            'status' => match (true) {
                $fulfilled <= self::EPSILON => 'pending',
                $remaining <= self::EPSILON => 'complete',
                default => 'partial',
            },
            'events' => $events->map(fn ($event): array => [
                'id' => $event->id,
                'quantity' => (string) $event->quantity,
                'occurred_on' => (string) $event->occurred_on,
                'note' => $event->note,
                'created_by' => $event->created_by,
                'created_at' => (string) $event->created_at,
            ])->values(),
        ];
    }
}
