<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicProfileResource;
use App\Queries\Account\PublicProfileQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read-only profile of a colleague in the viewer's active workspace.
 * E-mail and phone are only exposed when their owner chose to show them.
 */
class PublicProfileController extends Controller
{
    public function show(Request $request, int $user, PublicProfileQuery $query): PublicProfileResource
    {
        return new PublicProfileResource($query->execute($request, $user));
    }

    public function avatar(Request $request, int $user, PublicProfileQuery $query): Response
    {
        $path = $query->avatarPath($request, $user);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
