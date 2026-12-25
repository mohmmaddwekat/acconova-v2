<?php

namespace App\Actions\Account;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class UploadProfileFile
{
    /**
     * Store the upload privately and record it; the stored file is removed
     * again if the database insert fails.
     */
    public function execute(User $user, UploadedFile $file, string $category): object
    {
        $path = $file->store('profile-files/'.$user->id, 'local');

        try {
            $id = DB::table('profile_files')->insertGetId([
                'user_id' => $user->id,
                'name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 255),
                'path' => $path,
                'category' => $category,
                'extension' => strtolower($file->extension()),
                'size' => $file->getSize(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return DB::table('profile_files')->find($id);
    }
}
