<?php

namespace App\Http\Resources;

use App\Models\CollectionContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CollectionContact
 */
class CollectionContactResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'channel' => $this->channel,
            'outcome' => $this->outcome,
            'note' => $this->note,
            'contacted_at' => $this->contacted_at->toIso8601String(),
            'next_contact_on' => $this->next_contact_on?->toDateString(),
            'by' => $this->user_id,
        ];
    }
}
