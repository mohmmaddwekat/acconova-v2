<?php

namespace App\Queries\Account;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProfileFileQuery
{
    /**
     * Return every profile file owned by the user, newest first.
     *
     * @return Collection<int, object>
     */
    public function all(User $user): Collection
    {
        return DB::table('profile_files')->where('user_id', $user->id)->orderByDesc('created_at')->get();
    }

    /**
     * Return one file owned by the user, or abort with 404.
     */
    public function findOwned(User $user, int $id): object
    {
        $record = DB::table('profile_files')->where('user_id', $user->id)->where('id', $id)->first();
        abort_unless($record, 404);

        return $record;
    }
}
