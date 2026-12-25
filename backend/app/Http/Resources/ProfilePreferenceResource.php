<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfilePreferenceResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @param  array<string, mixed>|null  $resource  The saved settings.
     */
    public function __construct(?array $resource)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['settings' => $this->resource];
    }
}
