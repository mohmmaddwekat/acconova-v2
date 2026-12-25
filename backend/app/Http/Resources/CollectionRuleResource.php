<?php

namespace App\Http\Resources;

use App\Models\CollectionAlertRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CollectionAlertRule
 */
class CollectionRuleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'kind' => $this->kind,
            'enabled' => $this->enabled,
            'threshold_days' => $this->threshold_days,
            'min_amount' => $this->min_amount,
            'repeat_after_days' => $this->repeat_after_days,
            'approved_channels' => $this->approved_channels,
        ];
    }
}
