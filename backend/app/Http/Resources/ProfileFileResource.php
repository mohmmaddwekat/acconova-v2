<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileFileResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->category,
            'extension' => $this->extension,
            'size' => $this->size,
            'favorite' => (bool) $this->favorite,
            'pinned' => (bool) $this->pinned,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'download_url' => route('profile.files.download', ['file' => $this->id]),
        ];
    }
}
