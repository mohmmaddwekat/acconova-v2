<?php

namespace App\Http\Requests\Platform;

use App\Models\User;

/**
 * Banning a user: an admin cannot ban themselves or another platform admin (422).
 */
class BanPlatformUserRequest extends PlatformAdminRequest
{
    public function authorize(): bool
    {
        abort_unless(self::canBeBanned($this->user(), $this->route('user')), 422, 'This account cannot be banned.');

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:300']];
    }

    public static function canBeBanned(?User $actor, User $target): bool
    {
        return $actor !== null && $actor->id !== $target->id && ! $target->isPlatformAdmin();
    }
}
