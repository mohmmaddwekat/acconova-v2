<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProfileCenterResource;
use App\Queries\Account\ProfileFileQuery;
use App\Queries\Account\ProfilePreferenceQuery;
use Illuminate\Http\Request;

class ProfileCenterController extends Controller
{
    public function show(Request $request, ProfilePreferenceQuery $preferences, ProfileFileQuery $files): ProfileCenterResource
    {
        return new ProfileCenterResource([
            'settings' => $preferences->execute($request->user()),
            'files' => $files->all($request->user()),
        ]);
    }
}
