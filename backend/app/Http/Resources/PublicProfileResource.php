<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps the array built by PublicProfileQuery::execute(). Decides which
 * contact fields the owner allows colleagues to see.
 */
class PublicProfileResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        ['person' => $person, 'membership' => $membership] = $this->resource;

        $hasPhone = trim((string) $person->phone) !== '';

        return [
            'id' => (int) $person->id,
            'name' => $person->name,
            'job_title' => $person->job_title,
            'bio' => $person->bio,
            'avatar_url' => $person->avatar_path ? route('profile.people.avatar', ['user' => $person->id]) : null,
            'organization' => $this->resource['organization'],
            'role' => $membership?->role->value,
            'member_since' => ($membership?->created_at ?? $person->created_at)?->toDateTimeString(),
            'is_online' => $this->resource['is_online'],
            'email' => $person->show_email ? $person->email : null,
            'email_hidden' => ! $person->show_email,
            'phone' => $person->show_phone && $hasPhone ? $person->phone : null,
            'phone_hidden' => $hasPhone && ! $person->show_phone,
        ];
    }
}
