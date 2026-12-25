<?php

namespace App\Actions\Account;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class StoreProfileAvatar
{
    /**
     * Replace the user's private avatar and delete the previous file.
     */
    public function execute(User $user, UploadedFile $avatar): void
    {
        $old = $user->avatar_path;

        $user->forceFill(['avatar_path' => $avatar->store('profile-avatars', 'local')])->save();

        if ($old) {
            Storage::disk('local')->delete($old);
        }
    }
}
