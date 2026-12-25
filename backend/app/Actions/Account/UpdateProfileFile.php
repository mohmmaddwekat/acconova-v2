<?php

namespace App\Actions\Account;

use Illuminate\Support\Facades\DB;

class UpdateProfileFile
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(object $file, array $data): object
    {
        DB::table('profile_files')->where('id', $file->id)->update([...$data, 'updated_at' => now()]);

        return DB::table('profile_files')->find($file->id);
    }
}
