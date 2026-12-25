<?php

namespace App\Actions\Account;

use App\Models\User;
use App\Notifications\ProfileEmailChangeNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

class RequestProfileEmailChange
{
    /**
     * Store the pending address and mail a one-hour signed confirmation link
     * to it.
     */
    public function execute(User $user, string $email): void
    {
        $user->forceFill(['pending_email' => $email])->save();

        $url = URL::temporarySignedRoute('profile.email.confirm', now()->addHour(), [
            'user' => $user->id,
            'email' => $email,
        ]);

        Notification::route('mail', $email)->notify(new ProfileEmailChangeNotification($url));
    }
}
