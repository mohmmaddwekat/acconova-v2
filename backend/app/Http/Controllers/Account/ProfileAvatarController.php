<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\StoreProfileAvatar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UploadProfileAvatarRequest;
use App\Http\Resources\ProfileResource;
use App\Services\Account\ProfileEmployment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class ProfileAvatarController extends Controller
{
    /**
     * Stream the authenticated user's private avatar.
     */
    public function show(Request $request): Response
    {
        $avatarPath = $request->user()->avatar_path;

        abort_unless($avatarPath, 404);

        $disk = Storage::disk('local');

        abort_unless($disk->exists($avatarPath), 404);

        return response()->file($disk->path($avatarPath), [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Replace the authenticated user's profile avatar.
     */
    public function store(UploadProfileAvatarRequest $request, StoreProfileAvatar $action, ProfileEmployment $employment): ProfileResource
    {
        $action->execute($request->user(), $request->file('avatar'));

        return new ProfileResource($employment->profileFor($request));
    }
}
