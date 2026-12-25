<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps the array built by ProfileEmployment::profileFor().
 */
class ProfileResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'user' => $this->resource['user'],
            'display_job_title' => $this->resource['display_job_title'],
            'avatar_url' => $this->resource['avatar_path']
                ? route('profile.avatar', ['version' => $this->resource['avatar_version']])
                : null,
            'employment' => $this->resource['employment'],
            'sessions' => $this->resource['sessions'],
        ];
    }
}
