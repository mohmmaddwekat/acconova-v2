<?php

namespace App\Queries\Auth;

use App\Models\User;

class MobileOrganizationsQuery
{
    /**
     * Organizations the mobile client may send in the X-Organization-Id header.
     *
     * @return list<array{id: int, name: string, role: string}>
     */
    public function forUser(User $user): array
    {
        return $user->organizations()
            ->orderBy('organizations.id')
            ->get()
            ->map(fn ($organization): array => [
                'id' => (int) $organization->id,
                'name' => (string) $organization->name,
                'role' => (string) $organization->pivot->role,
            ])
            ->values()
            ->all();
    }
}
